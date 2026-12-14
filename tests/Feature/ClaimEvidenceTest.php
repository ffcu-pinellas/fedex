<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * C7 — claims with evidence, a plain timeline, question/appeal flow and the
 * admin payment + settings controls.
 */
class ClaimEvidenceTest extends TestCase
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

    private function attachmentFor(Claim $claim, ?User $uploader, string $kind = 'photo', string $name = 'photo.jpg'): ClaimAttachment
    {
        $ext = $kind === 'photo' ? 'jpg' : 'pdf';
        $path = 'claims/' . $claim->id . '/' . uniqid('', true) . '.' . $ext;
        Storage::disk('local')->put($path, 'fake-evidence-bytes');

        return ClaimAttachment::create([
            'claim_id' => $claim->id,
            'user_id' => $uploader?->id,
            'path' => $path,
            'original_name' => $name,
            'mime' => $kind === 'photo' ? 'image/jpeg' : 'application/pdf',
            'size' => 1234,
            'kind' => $kind,
        ]);
    }

    public function test_customer_files_a_claim_with_photo_and_pdf_then_sees_timeline_promise_and_evidence(): void
    {
        $user = $this->customer();
        $photo = UploadedFile::fake()->image('damage.jpg', 140, 140);
        $pdf = UploadedFile::fake()->create('receipt.pdf', 80, 'application/pdf');

        $response = $this->actingAs($user)->post('/portal/claims', [
            'name' => $user->name,
            'email' => $user->email,
            'tracking_number' => '123456789012',
            'type' => 'damage',
            'subject' => 'Box arrived crushed',
            'description' => 'The box was crushed when it arrived.',
            'photos' => [$photo],
            'documents' => [$pdf],
            'document_kind' => 'receipt',
        ]);

        $claim = Claim::firstOrFail();
        $response->assertRedirect(route('user.claims.show', $claim));
        $this->assertSame('open', $claim->status);
        $this->assertSame(2, $claim->attachments()->count());
        $this->assertDatabaseHas('claim_attachments', ['claim_id' => $claim->id, 'user_id' => $user->id, 'kind' => 'photo', 'original_name' => 'damage.jpg']);
        $this->assertDatabaseHas('claim_attachments', ['claim_id' => $claim->id, 'user_id' => $user->id, 'kind' => 'receipt', 'original_name' => 'receipt.pdf']);

        foreach ($claim->attachments as $attachment) {
            $this->assertStringStartsWith('claims/' . $claim->id . '/', $attachment->path);
            Storage::disk('local')->assertExists($attachment->path);
        }

        $first = $claim->attachments()->first();
        $page = $this->actingAs($user)->get(route('user.claims.show', $claim));
        $page->assertOk()
            ->assertSee('We received it')
            ->assertSee('Under review')
            ->assertSee('We reply within 48 hours')
            ->assertSee('How payment works')
            ->assertSee('5 to 7 business days')
            ->assertSee('damage.jpg')
            ->assertSee('receipt.pdf')
            ->assertSee(route('claims.attachments.show', ['claim' => $claim, 'attachment' => $first]), false)
            ->assertSee('download=1', false)
            ->assertSee('Add photos or documents')
            ->assertSee('Ask a question or appeal a decision')
            ->assertSee('Contact us about this claim')
            ->assertSee('Quick answers');
        $this->assertStringContainsString('capture="environment"', $page->getContent());
        // Customer-facing page uses the private claim evidence route, never a public storage URL.
        $this->assertStringNotContainsString('/storage/claims/', $page->getContent());
    }

    public function test_evidence_download_is_limited_to_the_owner_and_staff(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $admin = $this->admin();
        $claim = $this->claimFor($owner);
        $attachment = $this->attachmentFor($claim, $owner);
        $url = route('claims.attachments.show', ['claim' => $claim, 'attachment' => $attachment]);

        // Guest without the claim receipt session.
        $this->get($url)->assertForbidden();
        // Another customer.
        $this->actingAs($other)->get($url)->assertForbidden();
        // The owner can view and download.
        $this->actingAs($owner)->get($url)->assertOk();
        $this->actingAs($owner)->get($url . '?download=1')->assertOk()->assertDownload('photo.jpg');
        // Admin and officer can view/download.
        $this->actingAs($admin)->get($url)->assertOk();
        $officer = User::factory()->create(['role' => 'officer', 'is_active' => true]);
        $this->actingAs($officer)->get($url)->assertOk();
    }

    public function test_customer_can_add_and_remove_evidence_while_open_but_not_after_a_decision(): void
    {
        $user = $this->customer();
        $claim = $this->claimFor($user);

        $this->actingAs($user)->post(route('user.claims.attachments.store', $claim), [
            'photos' => [UploadedFile::fake()->image('extra.jpg', 100, 100)],
            'documents' => [UploadedFile::fake()->create('invoice.pdf', 30, 'application/pdf')],
            'document_kind' => 'invoice',
        ])->assertRedirect();

        $this->assertSame(2, $claim->attachments()->count());
        $photo = $claim->attachments()->where('kind', 'photo')->firstOrFail();
        $this->assertDatabaseHas('claim_attachments', ['claim_id' => $claim->id, 'kind' => 'invoice', 'original_name' => 'invoice.pdf']);
        Storage::disk('local')->assertExists($photo->path);

        $this->actingAs($user)->delete(route('user.claims.attachments.destroy', ['claim' => $claim, 'attachment' => $photo]))
            ->assertRedirect();
        $this->assertDatabaseMissing('claim_attachments', ['id' => $photo->id]);
        Storage::disk('local')->assertMissing($photo->path);
        $this->assertSame(1, $claim->attachments()->count());

        // Once decided, the customer can no longer add or remove evidence directly.
        $claim->update(['status' => 'rejected', 'decided_at' => now()]);
        $this->actingAs($user)->post(route('user.claims.attachments.store', $claim), [
            'photos' => [UploadedFile::fake()->image('late.jpg', 80, 80)],
        ])->assertForbidden();
        $remaining = $claim->attachments()->firstOrFail();
        $this->actingAs($user)->delete(route('user.claims.attachments.destroy', ['claim' => $claim, 'attachment' => $remaining]))
            ->assertForbidden();
        $this->assertSame(1, $claim->attachments()->count());
    }

    public function test_evidence_validation_rejects_wrong_types_and_oversize_files(): void
    {
        $user = $this->customer();
        $claim = $this->claimFor($user);

        $this->actingAs($user)->post(route('user.claims.attachments.store', $claim), [
            'photos' => [UploadedFile::fake()->create('notes.txt', 5, 'text/plain')],
        ])->assertSessionHasErrors('photos.0');

        $this->actingAs($user)->post(route('user.claims.attachments.store', $claim), [
            'documents' => [UploadedFile::fake()->create('huge.pdf', 11000, 'application/pdf')],
        ])->assertSessionHasErrors('documents.0');

        $this->assertSame(0, $claim->attachments()->count());
    }

    public function test_question_and_appeal_flow_moves_the_claim_and_shows_appeal_steps(): void
    {
        $user = $this->customer();
        $claim = $this->claimFor($user, [
            'status' => 'rejected',
            'decided_at' => now()->subDay(),
            'resolution' => 'The photos did not show the damage.',
        ]);

        // Plain question keeps the status and records a message.
        $this->actingAs($user)->post(route('user.claims.ask', $claim), [
            'intent' => 'question',
            'body' => 'Can you explain why the photos were not enough?',
        ])->assertRedirect();
        $this->assertSame('rejected', $claim->fresh()->status);
        $this->assertDatabaseHas('claim_messages', ['claim_id' => $claim->id, 'sender_role' => 'customer', 'body' => 'Can you explain why the photos were not enough?']);

        // Appeal with optional new evidence.
        $this->actingAs($user)->post(route('user.claims.ask', $claim), [
            'intent' => 'appeal',
            'body' => 'I disagree. Here is a clearer photo of the crushed corner.',
            'photos' => [UploadedFile::fake()->image('appeal-photo.jpg', 120, 120)],
        ])->assertRedirect();

        $claim->refresh();
        $this->assertSame('appealed', $claim->status);
        $this->assertSame('rejected', $claim->appealed_from_status);
        $this->assertNotNull($claim->appealed_at);
        $this->assertNull($claim->appeal_resolved_at);
        $this->assertDatabaseHas('claim_attachments', ['claim_id' => $claim->id, 'original_name' => 'appeal-photo.jpg', 'kind' => 'photo']);

        $page = $this->actingAs($user)->get(route('user.claims.show', $claim));
        $page->assertOk()
            ->assertSee('Appeal received')
            ->assertSee('Not approved')
            ->assertSee('We received your appeal');
        $this->assertStringContainsString('aria-current="step"', $page->getContent());

        // Admin marks the appeal reviewed; the claim moves back to review.
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.claims.appeal.resolve', $claim))->assertRedirect();
        $claim->refresh();
        $this->assertSame('in_review', $claim->status);
        $this->assertNotNull($claim->appeal_resolved_at);

        $this->actingAs($user)->get(route('user.claims.show', $claim))
            ->assertOk()
            ->assertSee('Appeal reviewed')
            ->assertSee('Under review');
    }

    public function test_appeal_is_refused_before_a_decision_exists(): void
    {
        $user = $this->customer();
        $claim = $this->claimFor($user, ['status' => 'open']);

        $this->actingAs($user)->post(route('user.claims.ask', $claim), [
            'intent' => 'appeal',
            'body' => 'I want to appeal already.',
        ])->assertSessionHas('error');

        $this->assertSame('open', $claim->fresh()->status);
        $this->assertNull($claim->fresh()->appealed_at);
    }

    public function test_admin_changes_status_records_payment_and_edits_the_customer_copy(): void
    {
        $user = $this->customer();
        $admin = $this->admin();
        $claim = $this->claimFor($user, ['status' => 'in_review', 'review_started_at' => now()->subDay()]);
        $evidence = $this->attachmentFor($claim, $user, 'photo', 'customer-photo.jpg');

        // Editable copy + response promise.
        $this->actingAs($admin)->post(route('admin.claims.settings.update'), [
            'claims_response_hours' => 72,
            'claims_payment_note' => 'We send payment by bank transfer within 3 business days.',
            'claims_status_message' => 'A reviewer is checking your photos now.',
        ])->assertRedirect();
        $this->assertSame('72', (string) Setting::getValue('claims_response_hours'));
        $this->assertSame('We send payment by bank transfer within 3 business days.', Setting::getValue('claims_payment_note'));

        $this->actingAs($user)->get(route('user.claims.show', $claim))
            ->assertOk()
            ->assertSee('We reply within 72 hours')
            ->assertSee('We send payment by bank transfer within 3 business days.')
            ->assertSee('A reviewer is checking your photos now.');

        // Admin view shows the evidence and the timeline.
        $this->actingAs($admin)->get(route('admin.claims.show', $claim))
            ->assertOk()
            ->assertSee('customer-photo.jpg')
            ->assertSee('Claim progress')
            ->assertSee('Add internal note')
            ->assertSee('Payment sent date');

        // Approve with a payment date + reference.
        $this->actingAs($admin)->put(route('admin.claims.update', $claim), [
            'status' => 'approved',
            'amount' => '250.00',
            'resolution' => 'Approved for the damage shown in your photo.',
            'paid_at' => '2026-12-10T10:30',
            'payment_reference' => 'CHK-9001',
        ])->assertRedirect();

        $claim->refresh();
        $this->assertSame('approved', $claim->status);
        $this->assertSame('250.00', (string) $claim->amount);
        $this->assertNotNull($claim->decided_at);
        $this->assertNotNull($claim->paid_at);
        $this->assertSame('CHK-9001', $claim->payment_reference);

        $this->actingAs($user)->get(route('user.claims.show', $claim))
            ->assertOk()
            ->assertSee('Approved — payment sent')
            ->assertSee('CHK-9001')
            ->assertSee('Approved for the damage shown in your photo.')
            ->assertSee('We send payment by bank transfer within 3 business days.');

        // Quick action "Mark paid" must not wipe the amount/notes and sets paid_at.
        $this->actingAs($admin)->put(route('admin.claims.update', $claim), ['status' => 'paid'])->assertRedirect();
        $claim->refresh();
        $this->assertSame('paid', $claim->status);
        $this->assertSame('250.00', (string) $claim->amount);
        $this->assertNotNull($claim->paid_at);
        $this->assertSame('CHK-9001', $claim->payment_reference);
    }

    public function test_admin_can_add_internal_note_reply_with_evidence_and_see_counts_and_settings(): void
    {
        $user = $this->customer();
        $admin = $this->admin();
        $claim = $this->claimFor($user);
        $this->attachmentFor($claim, $user, 'photo', 'damage.jpg');

        $this->actingAs($admin)->post(route('admin.claims.notes.store', $claim), [
            'note' => 'Called the customer; photos match the report.',
        ])->assertRedirect();
        $this->assertStringContainsString('Called the customer; photos match the report.', (string) $claim->fresh()->admin_notes);

        $this->actingAs($admin)->post(route('admin.claims.reply', $claim), [
            'body' => 'We have reviewed your photos and started the claim.',
            'photos' => [UploadedFile::fake()->image('agent-photo.jpg', 100, 100)],
        ])->assertRedirect();
        $this->assertSame(2, $claim->fresh()->attachments()->count());
        $this->assertDatabaseHas('claim_attachments', ['claim_id' => $claim->id, 'original_name' => 'agent-photo.jpg']);

        $this->actingAs($admin)->get(route('admin.claims.index'))
            ->assertOk()
            ->assertSee('Claim page wording')
            ->assertSee('Save claim settings')
            ->assertSee('Appeal received')
            ->assertSee('Claims');
        $this->actingAs($admin)->get(route('admin.claims.show', $claim))
            ->assertOk()
            ->assertSee('Claim settings');

        // Customer sees the staff reply and the staff-uploaded evidence in the same claim thread.
        $this->actingAs($user)->get(route('user.claims.show', $claim))
            ->assertOk()
            ->assertSee('We have reviewed your photos and started the claim.')
            ->assertSee('agent-photo.jpg')
            ->assertSee('FedEx Support');
    }

    public function test_claim_create_prefills_tracking_and_issue_type_from_the_tracking_page_links(): void
    {
        $user = $this->customer();
        $tracking = '123456789012';

        $existing = $this->get('/portal/claims?tracking=' . $tracking . '&reason=not_delivered');
        $existing->assertOk()
            ->assertSee($tracking)
            ->assertSee('value="not_delivered" selected', false)
            ->assertSee('We reply within 48 hours')
            ->assertSee('Not delivered / missing package');

        $alias = $this->get('/portal/claims/create?tracking=' . $tracking . '&reason=not_delivered');
        $alias->assertOk()
            ->assertSee('File a claim')
            ->assertSee($tracking)
            ->assertSee('value="not_delivered" selected', false);

        $userAlias = $this->actingAs($user)->get('/portal/user/claims/create?tracking=' . $tracking . '&reason=damaged');
        $userAlias->assertOk()
            ->assertSee($tracking)
            ->assertSee('value="damage" selected', false)
            ->assertSee($user->email);

        // Without a reason the form still renders with the tracking number and no forced type.
        $plain = $this->get('/portal/claims?tracking=' . $tracking);
        $plain->assertOk()->assertSee($tracking);
        $this->assertStringNotContainsString('value="not_delivered" selected', $plain->getContent());
    }

    public function test_guest_receipt_shows_timeline_evidence_and_contact_link_without_login(): void
    {
        $photo = UploadedFile::fake()->image('guest-photo.jpg', 100, 100);

        $response = $this->post('/portal/claims', [
            'name' => 'Guest Person',
            'email' => 'guest@example.com',
            'tracking_number' => '',
            'type' => 'not_delivered',
            'subject' => 'Package never arrived',
            'description' => 'Tracking says delivered but nothing came.',
            'photos' => [$photo],
        ]);

        $claim = Claim::firstOrFail();
        $response->assertRedirect('/portal/claims/' . $claim->id . '?filed=1');
        $this->assertSame(1, $claim->attachments()->count());

        $page = $this->get('/portal/claims/' . $claim->id . '?filed=1');
        $page->assertOk()
            ->assertSee('We received it')
            ->assertSee('We reply within 48 hours')
            ->assertSee('guest-photo.jpg')
            ->assertSee('Contact support')
            ->assertSee('claim=CL-' . $claim->id, false);

        $attachment = $claim->attachments()->firstOrFail();
        $this->get(route('claims.attachments.show', ['claim' => $claim, 'attachment' => $attachment]))->assertOk();

        // A different browser session cannot open the receipt or its evidence.
        $this->flushSession();
        $this->get('/portal/claims/' . $claim->id)->assertForbidden();
        $this->get(route('claims.attachments.show', ['claim' => $claim, 'attachment' => $attachment]))->assertForbidden();
    }
}
