<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\Setting;
use App\Models\SupportTicket;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * C12 — the reusable help panel, the searchable support FAQ, account-aware
 * ticket creation, ticket evidence and the support timeline/admin controls.
 */
class SupportHelpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Storage::fake('local');
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
        ]);
        Setting::query()->delete();
        Setting::flushCache();
        Setting::setValue('telegram_enabled', '0', 'bool', 'telegram');
        Setting::setValue('telegram_activity_notifications', '0', 'bool', 'telegram');
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::setValue('sms_enabled', '0', 'bool', 'features');
        Setting::setValue('claims_enabled', '1', 'bool', 'features');
        Setting::flushCache();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'user', 'is_active' => true]);
    }

    private function claimFor(User $owner, array $overrides = []): Claim
    {
        return Claim::create(array_merge([
            'user_id' => $owner->id,
            'tracking_number' => '123456789012',
            'type' => 'damage',
            'subject' => 'Box arrived crushed',
            'description' => 'The box was crushed when it arrived.',
            'status' => 'open',
        ], $overrides));
    }

    private function helpHtml(array $data): string
    {
        return view('partials.support-help', $data)->render();
    }

    public function test_help_panel_renders_answers_promise_and_contact_button_for_every_context(): void
    {
        Setting::setValue('claims_response_hours', '36', 'integer', 'claims');
        Setting::setValue('support_response_hours', '12', 'integer', 'support');
        $user = $this->customer();
        $claim = $this->claimFor($user);

        // Tracking (no shipment data at all — must stay robust).
        $tracking = $this->helpHtml(['context' => 'tracking', 'shipment' => null]);
        $this->assertStringContainsString('data-support-help', $tracking);
        $this->assertStringContainsString('data-context="tracking"', $tracking);
        $this->assertStringContainsString('Quick answers', $tracking);
        $this->assertStringContainsString('Where is my package?', $tracking);
        $this->assertStringContainsString('My package says delivered, but it is not here.', $tracking);
        $this->assertStringContainsString('within 12 hours', $tracking);
        $this->assertStringContainsString('Contact support', $tracking);
        $this->assertStringContainsString('help-contact', $tracking);
        $this->assertStringContainsString('<details', $tracking);
        $this->assertStringContainsString('/portal-assets/claims.css', $tracking);
        $this->assertStringContainsString('/portal/track', $tracking);
        $this->assertStringContainsString('/portal/claims', $tracking);

        // Checkout.
        $checkout = $this->helpHtml(['context' => 'checkout']);
        $this->assertStringContainsString('How do I pay for my shipment?', $checkout);
        $this->assertStringContainsString('My package was lost or damaged. What now?', $checkout);
        $this->assertStringContainsString('within 12 hours', $checkout);

        // Claims: claim promise + payment note + appeal answer + claim reference.
        $claims = $this->helpHtml(['context' => 'claims', 'claim' => $claim]);
        $this->assertStringContainsString('How long will my claim take?', $claims);
        $this->assertStringContainsString('What if my claim is not approved?', $claims);
        $this->assertStringContainsString('How will I get paid?', $claims);
        $this->assertStringContainsString('within 36 hours', $claims);
        $this->assertStringContainsString('5 to 7 business days', $claims);
        $this->assertStringContainsString('claim=CL-' . $claim->id, $claims);
        $this->assertStringContainsString('/portal/support?', $claims);

        // Address book.
        $addresses = $this->helpHtml(['context' => 'address_book']);
        $this->assertStringContainsString('data-context="address_book"', $addresses);
        $this->assertStringContainsString('How do I add an address?', $addresses);
        $this->assertStringContainsString('What does Default mean?', $addresses);
        $this->assertStringContainsString('Who can see my address book?', $addresses);
    }

    public function test_help_panel_contact_link_is_account_aware_and_includes_tracking_and_claim_references(): void
    {
        $user = $this->customer();
        $claim = $this->claimFor($user, ['tracking_number' => '123456789012']);

        // Guest → support page, with the claim + tracking prefill preserved.
        $guestTracking = $this->helpHtml(['context' => 'tracking', 'shipment' => ['tracking_number' => '777788889999']]);
        $this->assertStringContainsString('/portal/support?', $guestTracking);
        $this->assertStringContainsString('tracking=777788889999', $guestTracking);
        $this->assertStringNotContainsString('/portal/user/tickets/new', $guestTracking);

        $guestClaim = $this->helpHtml(['context' => 'claims', 'claim' => $claim]);
        $this->assertStringContainsString('/portal/support?', $guestClaim);
        $this->assertStringContainsString('claim=CL-' . $claim->id, $guestClaim);
        $this->assertStringContainsString('tracking=123456789012', $guestClaim);

        // Signed in → account ticket create, prefilled with tracking + claim + subject.
        $this->actingAs($user);
        $authTracking = $this->helpHtml(['context' => 'tracking', 'shipment' => ['tracking_number' => '777788889999']]);
        $this->assertStringContainsString('/portal/user/tickets/new?', $authTracking);
        $this->assertStringContainsString('tracking=777788889999', $authTracking);
        $this->assertStringContainsString('subject=', $authTracking);

        $authClaim = $this->helpHtml(['context' => 'claims', 'claim' => $claim]);
        $this->assertStringContainsString('/portal/user/tickets/new?', $authClaim);
        $this->assertStringContainsString('claim=CL-' . $claim->id, $authClaim);
        $this->assertStringContainsString('tracking=123456789012', $authClaim);
        $this->assertStringContainsString('subject=', $authClaim);

        // Optional $ticket variable also feeds the prefill.
        $authTicket = $this->helpHtml(['context' => 'tracking', 'ticket' => ['id' => 42, 'tracking_number' => '111122223333']]);
        $this->assertStringContainsString('/portal/user/tickets/new?', $authTicket);
        $this->assertStringContainsString('tracking=111122223333', $authTicket);
        $this->assertStringContainsString('subject=', $authTicket);
    }

    public function test_support_page_has_searchable_faq_prefill_and_account_aware_ticket_entry(): void
    {
        Setting::setValue('support_response_hours', '20', 'integer', 'support');
        Setting::setValue('claims_response_hours', '48', 'integer', 'claims');

        $guest = $this->get('/portal/support?tracking=123456789012&subject=Need%20help');
        $guest->assertOk()
            ->assertSee('Answers to common questions')
            ->assertSee('Where is my package?')
            ->assertSee('How do I change delivery?')
            ->assertSee('How do I file a claim?')
            ->assertSee('How long do refunds take?')
            ->assertSee('How do I contact support?')
            ->assertSee('support-faq-search', false)
            ->assertSee('support-faq-list', false)
            ->assertSee('We reply within 20 hours')
            ->assertSee('We reply within 48 hours')
            ->assertSee('5 to 7 business days')
            ->assertSee('Send us a message')
            ->assertSee('name="tracking_number" value="123456789012"', false)
            ->assertSee('name="subject" value="Need help"', false)
            ->assertSee('/portal/track', false)
            ->assertSee('/portal/claims', false)
            ->assertSee('/portal/user/tickets', false)
            ->assertSee('/portal/login', false);

        // Signed in: the ticket area becomes an account-aware CTA to ticket create.
        $user = $this->customer();
        $signedIn = $this->actingAs($user)->get('/portal/support?tracking=123456789012&claim=CL-9&subject=Help%20me');
        $signedIn->assertOk()
            ->assertSee('Start a support request')
            ->assertSee('You are signed in as')
            ->assertSee('Open a support ticket')
            ->assertSee('/portal/user/tickets/new?', false)
            ->assertSee('tracking=123456789012', false)
            ->assertSee('claim=CL-9', false)
            ->assertSee('subject=Help', false)
            ->assertDontSee('name="website"', false);
    }

    public function test_address_book_page_includes_the_address_book_help_panel(): void
    {
        $user = $this->customer();

        $page = $this->actingAs($user)->get('/portal/user/addresses');
        $page->assertOk()
            ->assertSee('Address Book')
            ->assertSee('Quick answers')
            ->assertSee('How do I add an address?')
            ->assertSee('What does Default mean?')
            ->assertSee('Can I import or export my addresses?')
            ->assertSee('Contact support')
            ->assertSee('data-context="address_book"', false)
            ->assertSee('/portal/user/tickets/new?', false);
    }

    public function test_ticket_create_prefills_and_stores_attachments_and_access_is_owner_or_staff(): void
    {
        $user = $this->customer();
        $admin = $this->admin();

        $form = $this->actingAs($user)->get('/portal/user/tickets/new?tracking=123456789012&subject=Box%20damaged&claim=CL-7');
        $form->assertOk()
            ->assertSee('New support ticket')
            ->assertSee('Signed in as')
            ->assertSee('123456789012')
            ->assertSee('Box damaged')
            ->assertSee('value="CL-7"', false)
            ->assertSee('We reply within 24 hours')
            ->assertSee('capture="environment"', false);

        $photo = UploadedFile::fake()->image('damage.jpg', 150, 150);
        $pdf = UploadedFile::fake()->create('receipt.pdf', 40, 'application/pdf');
        $response = $this->actingAs($user)->post(route('user.tickets.store'), [
            'subject' => 'Box damaged',
            'message' => 'The box arrived crushed.',
            'tracking_number' => '123456789012',
            'priority' => 'high',
            'claim_reference' => 'CL-7',
            'photos' => [$photo],
            'documents' => [$pdf],
        ]);

        $ticket = SupportTicket::firstOrFail();
        $response->assertRedirect(route('user.tickets.show', $ticket));
        $this->assertSame($user->id, $ticket->user_id);
        $this->assertSame('123456789012', $ticket->tracking_number);
        $this->assertSame('CL-7', $ticket->claim_reference);
        $this->assertStringContainsString('[Tracking: 123456789012]', $ticket->subject);
        $this->assertSame(2, $ticket->attachments()->count());
        $this->assertSame(1, $ticket->messages()->count());
        $this->assertDatabaseHas('ticket_attachments', ['ticket_id' => $ticket->id, 'original_name' => 'damage.jpg', 'user_id' => $user->id]);
        $this->assertDatabaseHas('ticket_attachments', ['ticket_id' => $ticket->id, 'original_name' => 'receipt.pdf', 'user_id' => $user->id]);
        foreach ($ticket->attachments as $attachment) {
            $this->assertStringStartsWith('tickets/' . $ticket->id . '/', $attachment->path);
            Storage::disk('local')->assertExists($attachment->path);
        }

        $firstAttachment = $ticket->attachments()->first();
        $page = $this->actingAs($user)->get(route('user.tickets.show', $ticket));
        $page->assertOk()
            ->assertSee('We received your request')
            ->assertSee('Our team is looking into it')
            ->assertSee('We reply within 24 hours')
            ->assertSee('damage.jpg')
            ->assertSee('receipt.pdf')
            ->assertSee('Add a reply')
            ->assertSee('Contact support about this shipment')
            ->assertSee('Quick answers')
            ->assertSee(route('tickets.attachments.show', ['ticket' => $ticket, 'attachment' => $firstAttachment]), false);

        $attachmentUrl = route('tickets.attachments.show', ['ticket' => $ticket, 'attachment' => $firstAttachment]);
        $other = $this->customer();
        $this->actingAs($other)->get($attachmentUrl)->assertForbidden();
        $this->actingAs($user)->get($attachmentUrl)->assertOk();
        $this->actingAs($user)->get($attachmentUrl . '?download=1')->assertOk()->assertDownload('damage.jpg');
        $this->actingAs($admin)->get($attachmentUrl)->assertOk();

        // Reply with a photo, then an attachment-only reply, then reject an empty reply.
        $this->actingAs($user)->post(route('user.tickets.reply', $ticket), [
            'body' => 'One more photo of the corner.',
            'photos' => [UploadedFile::fake()->image('extra.jpg', 100, 100)],
        ])->assertRedirect();
        $this->assertSame(2, $ticket->messages()->count());
        $this->assertSame(3, $ticket->attachments()->count());

        $this->actingAs($user)->post(route('user.tickets.reply', $ticket), [
            'photos' => [UploadedFile::fake()->image('only-photo.jpg', 80, 80)],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('ticket_messages', ['ticket_id' => $ticket->id, 'body' => 'Sent an attachment.']);
        $this->assertSame(4, $ticket->attachments()->count());

        $this->actingAs($user)->post(route('user.tickets.reply', $ticket), ['body' => ''])->assertSessionHasErrors('body');
    }

    public function test_admin_ticket_view_shows_timeline_attachments_reply_and_reply_promise_setting(): void
    {
        $user = $this->customer();
        $admin = $this->admin();
        $ticket = SupportTicket::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'subject' => 'Where is my parcel?',
            'message' => 'Please help, it has not moved in three days.',
            'status' => 'open',
            'priority' => 'normal',
        ]);
        $first = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'sender_id' => $user->id,
            'sender_role' => 'user',
            'body' => 'Please help, it has not moved in three days.',
        ]);
        $path = 'tickets/' . $ticket->id . '/label.pdf';
        Storage::disk('local')->put($path, 'fake-pdf-bytes');
        $attachment = TicketAttachment::create([
            'ticket_id' => $ticket->id,
            'ticket_message_id' => $first->id,
            'user_id' => $user->id,
            'path' => $path,
            'original_name' => 'label.pdf',
            'mime' => 'application/pdf',
            'size' => 2048,
        ]);

        $adminView = $this->actingAs($admin)->get(route('admin.tickets.show', $ticket));
        $adminView->assertOk()
            ->assertSee('We received your request')
            ->assertSee('Our team is looking into it')
            ->assertSee('We reply within 24 hours')
            ->assertSee('label.pdf')
            ->assertSee('Optional: attach photos')
            ->assertSee('Support settings')
            ->assertSee(route('tickets.attachments.show', ['ticket' => $ticket, 'attachment' => $attachment]), false);

        // Reply with text + photo, move to in progress and assign priority.
        $this->actingAs($admin)->put(route('admin.tickets.update', $ticket), [
            'status' => 'in_progress',
            'priority' => 'high',
            'assigned_to' => '',
            'admin_reply' => 'We are checking with the courier now.',
            'photos' => [UploadedFile::fake()->image('courier.jpg', 120, 120)],
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertSame('in_progress', $ticket->status);
        $this->assertSame('high', $ticket->priority);
        $this->assertNotNull($ticket->first_response_at);
        $this->assertSame(2, $ticket->messages()->count());
        $this->assertSame(2, $ticket->attachments()->count());
        $this->assertDatabaseHas('ticket_attachments', ['ticket_id' => $ticket->id, 'original_name' => 'courier.jpg', 'user_id' => $admin->id]);

        $customerView = $this->actingAs($user)->get(route('user.tickets.show', $ticket));
        $customerView->assertOk()
            ->assertSee('We are checking with the courier now.')
            ->assertSee('Our team replied')
            ->assertSee('courier.jpg')
            ->assertSee('label.pdf')
            ->assertSee('We reply within 24 hours');

        // Admin settings card + reply promise updates across ticket, support page and help panel.
        $this->actingAs($admin)->get(route('admin.tickets.index'))
            ->assertOk()
            ->assertSee('Support reply promise')
            ->assertSee('name="support_response_hours"', false)
            ->assertSee('Save support promise');

        $this->actingAs($admin)->post(route('admin.tickets.settings.update'), ['support_response_hours' => 12])->assertRedirect();
        $this->assertSame('12', (string) Setting::getValue('support_response_hours'));
        $this->actingAs($user)->get(route('user.tickets.show', $ticket))->assertSee('We reply within 12 hours');
        $this->actingAs($user)->get('/portal/support')->assertSee('We reply within 12 hours');

        // Resolve, then a customer reply reopens the request.
        $this->actingAs($admin)->put(route('admin.tickets.update', $ticket), ['status' => 'resolved'])->assertRedirect();
        $ticket->refresh();
        $this->assertSame('resolved', $ticket->status);
        $this->assertNotNull($ticket->resolved_at);
        $this->actingAs($user)->get(route('user.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('We marked this request as resolved');

        $this->actingAs($user)->post(route('user.tickets.reply', $ticket), ['body' => 'It still has not arrived.'])->assertRedirect();
        $ticket->refresh();
        $this->assertSame('open', $ticket->status);
        $this->assertNull($ticket->resolved_at);
    }

    public function test_ticket_create_prefills_claim_reference_and_tracking_and_admin_can_open_the_claim(): void
    {
        $user = $this->customer();
        $admin = $this->admin();
        $claim = $this->claimFor($user, [
            'tracking_number' => '555566667777',
            'status' => 'rejected',
            'decided_at' => now(),
        ]);

        $form = $this->actingAs($user)->get('/portal/user/tickets/new?claim=' . $claim->id);
        $form->assertOk()
            ->assertSee('Question about claim CL-' . $claim->id)
            ->assertSee('555566667777')
            ->assertSee('value="CL-' . $claim->id . '"', false);

        $this->actingAs($user)->post(route('user.tickets.store'), [
            'subject' => 'Question about claim CL-' . $claim->id,
            'message' => 'Can you explain the decision?',
            'tracking_number' => '555566667777',
            'claim_reference' => 'CL-' . $claim->id,
        ])->assertRedirect();

        $ticket = SupportTicket::firstOrFail();
        $this->assertSame('CL-' . $claim->id, $ticket->claim_reference);
        $this->assertSame('555566667777', $ticket->tracking_number);

        $this->actingAs($admin)->get(route('admin.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('View claim CL-' . $claim->id)
            ->assertSee(route('admin.claims.show', $claim), false);
    }
}
