<?php

namespace Tests\Feature;

use App\Mail\ShipmentDocumentsMail;
use App\Models\AuditLog;
use App\Models\PaymentCapture;
use App\Models\SavedCard;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\ShipmentDraft;
use App\Models\ShipmentPhoto;
use App\Models\User;
use App\Services\ShipmentPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * C10 guest → account, C11 interrupted shipping form, C8 installable PWA.
 */
class ShipGrowthTest extends TestCase
{
    use RefreshDatabase;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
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
        Setting::setValue('guest_shipping', '1', 'bool', 'features');
        Setting::setValue('card_capture_enabled', '1', 'bool', 'features');
        Setting::setValue('registration_enabled', '1', 'bool', 'features');
        Setting::setValue('password_min_length', '12', 'string', 'security');
        Setting::setValue('insurance_rate_percent', '2', 'string', 'shipping');
        Setting::setValue('fuel_surcharge_pct', '12', 'string', 'shipping');
        Setting::flushCache();

        $this->service = Service::create([
            'code' => 'FEDEX_GROUND',
            'name' => 'FedEx Ground',
            'description' => 'Ground service',
            'base_rate' => 20,
            'per_kg_rate' => 3,
            'estimated_days' => 3,
            'tracking_format' => '12',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    private function customer(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'user',
            'is_active' => true,
            'password' => 'Customer123!',
        ], $overrides));
    }

    private function guestPayload(array $overrides = []): array
    {
        return array_merge([
            'guest_name' => 'Guest Shipper',
            'guest_email' => 'guest.shipper@example.test',
            'guest_phone' => '5550100100',
            'sender_name' => 'Guest Shipper',
            'sender_email' => 'guest.shipper@example.test',
            'sender_phone' => '5550100100',
            'sender_address' => '100 Main St',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'sender_postal' => '38101',
            'sender_country' => 'US',
            'recipient_name' => 'Rita Recipient',
            'recipient_address' => '200 King St W',
            'recipient_city' => 'Toronto',
            // Non-US free-text state/province (Ontario) must be accepted and stored.
            'recipient_state' => 'Ontario',
            'recipient_postal' => 'M5H 2N2',
            'recipient_country' => 'CA',
            'weight_kg' => 2,
            'packages' => 1,
            'contents_type' => 'merchandise',
            'service_id' => $this->service->id,
            'card_number' => '4242 4242 4242 4242',
            'card_exp' => '12/30',
            'card_cvc' => '123',
            'card_name' => 'Guest Shipper',
            'card_zip' => '38101',
        ], $overrides);
    }

    private function userPayload(array $overrides = []): array
    {
        return array_merge([
            'sender_name' => 'Cara Customer',
            'sender_email' => 'cara@example.test',
            'sender_phone' => '5550100200',
            'sender_address' => '1 FedEx Way',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'sender_postal' => '38101',
            'sender_country' => 'US',
            'recipient_name' => 'Rita Recipient',
            'recipient_address' => '200 King St W',
            'recipient_city' => 'Toronto',
            'recipient_state' => 'Ontario',
            'recipient_postal' => 'M5H 2N2',
            'recipient_country' => 'CA',
            'weight_kg' => 2,
            'packages' => 1,
            'contents_type' => 'merchandise',
            'service_id' => $this->service->id,
            'card_number' => '4242 4242 4242 4242',
            'card_exp' => '12/30',
            'card_cvc' => '123',
            'card_name' => 'Cara Customer',
            'card_zip' => '38101',
        ], $overrides);
    }

    private function pastShipment(User $owner, array $overrides = []): Shipment
    {
        return Shipment::create(array_merge([
            'tracking_number' => (string) random_int(100000000000, 999999999999),
            'user_id' => $owner->id,
            'service_id' => $this->service->id,
            'status' => 'delivered',
            'sender_name' => 'Past Sender',
            'sender_company' => 'Past Co',
            'sender_address' => '10 Old Rd',
            'sender_address2' => 'Suite 4',
            'sender_city' => 'Austin',
            'sender_state' => 'TX',
            'sender_postal' => '73301',
            'sender_country' => 'US',
            'sender_phone' => '5550100300',
            'sender_email' => 'past.sender@example.test',
            'recipient_name' => 'Past Recipient',
            'recipient_company' => 'Recipient LLC',
            'recipient_address' => '55 Rue Principale',
            'recipient_address2' => 'Bureau 2',
            'recipient_city' => 'Montreal',
            'recipient_state' => 'Quebec',
            'recipient_postal' => 'H2Y 1C6',
            'recipient_country' => 'CA',
            'recipient_phone' => '5550100400',
            'recipient_email' => 'past.recipient@example.test',
            'weight_kg' => 4.5,
            'length_cm' => 30,
            'width_cm' => 20,
            'height_cm' => 10,
            'packages' => 2,
            'declared_value' => 150,
            'insurance_amount' => 150,
            'contents_type' => 'merchandise',
            'delivery_instructions' => 'Leave at the side door',
            'billing_ref_po' => 'PO-77',
            'rate_amount' => 64.88,
            'estimated_delivery_at' => now()->addDays(2),
        ], $overrides));
    }

    // ------------------------------------------------------------------ guest wizard

    public function test_guest_wizard_renders_international_state_photo_and_draft_controls(): void
    {
        $response = $this->get('/portal/ship/guest');
        $response->assertOk();
        $response->assertSee('id="guest-ship-form"', false);
        $response->assertSee('name="package_photos[]"', false);
        $response->assertSee('capture="environment"', false);
        $response->assertSee('data-state-select="sender"', false);
        $response->assertSee('data-state-text="sender"', false);
        $response->assertSee('data-state-select="recipient"', false);
        $response->assertSee('data-state-text="recipient"', false);
        $response->assertSee('State/Province/Region');
        $response->assertSee('Save draft');
        $response->assertSee('data-draft-url', false);
        $response->assertSee('/portal-assets/pwa.js', false);
        $response->assertSee('rel="manifest"', false);
    }

    public function test_guest_store_accepts_international_state_emails_receipt_and_shows_save_account(): void
    {
        $response = $this->post('/portal/ship/guest', $this->guestPayload());
        $shipment = Shipment::latest('id')->firstOrFail();
        $response->assertRedirect(route('portal.ship.guest.confirmation', $shipment));
        $response->assertSessionHas('guest_shipment_' . $shipment->id, true);

        $this->assertSame('Ontario', $shipment->recipient_state);
        $this->assertSame('CA', $shipment->recipient_country);
        $this->assertSame('guest.shipper@example.test', $shipment->guest_email);
        // 20 base + 3/kg * 2kg = 26.00 (the quoted/charged total is unchanged).
        $this->assertSame(26.00, (float) $shipment->rate_amount);

        // Receipt e-mail: tracking link + receipt PDF attachment.
        Mail::assertSent(ShipmentDocumentsMail::class, function (ShipmentDocumentsMail $mail) use ($shipment) {
            $body = $mail->bodyHtml;

            return $mail->hasTo('guest.shipper@example.test')
                && isset($mail->documents['receipt'])
                && str_contains($body, '/portal/track?number=' . $shipment->tracking_number);
        });

        $confirmation = $this->withSession(['guest_shipment_' . $shipment->id => true])
            ->get(route('portal.ship.guest.confirmation', $shipment));
        $confirmation->assertOk();
        $confirmation->assertSee('Save this shipment and create an account');
        $confirmation->assertSee('Track this shipment');
        $confirmation->assertSee('Save shipment');
        $confirmation->assertSee(route('portal.ship.guest.save-account', ['shipment' => $shipment->id]), false);
        $confirmation->assertSee('We emailed your receipt and tracking link');

        // Never mention card saving / retention on the guest confirmation.
        $confirmation->assertDontSee('save your card', false);
        $confirmation->assertDontSee('save card', false);
        $confirmation->assertDontSee('store your card', false);
        $confirmation->assertDontSee('card details will be saved', false);
    }

    public function test_guest_draft_is_saved_in_session_and_prefilled_on_return(): void
    {
        $response = $this->postJson(route('portal.ship.draft.save'), [
            'data' => [
                'sender_name' => 'Guest Draft',
                'sender_country' => 'CA',
                'sender_state' => 'Ontario',
                'sender_city' => 'Toronto',
                'recipient_name' => 'Draft Recipient',
                'weight_kg' => '3',
                'card_number' => '4111111111111111',
                'package_photos' => ['ignored'],
            ],
            'current_step' => 2,
        ]);
        $response->assertOk()->assertJson(['ok' => true]);
        $response->assertSessionHas('guest_ship_draft', function ($draft) {
            return ($draft['data']['sender_name'] ?? '') === 'Guest Draft'
                && ($draft['data']['sender_state'] ?? '') === 'Ontario'
                && ! array_key_exists('card_number', $draft['data'])
                && ($draft['current_step'] ?? 0) === 2;
        });

        $page = $this->withSession(['guest_ship_draft' => [
            'data' => [
                'sender_name' => 'Guest Draft',
                'sender_country' => 'CA',
                'sender_state' => 'Ontario',
                'sender_city' => 'Toronto',
                'recipient_name' => 'Draft Recipient',
                'weight_kg' => '3',
            ],
            'current_step' => 2,
            'saved_at' => now()->toIso8601String(),
        ]])->get('/portal/ship/guest');
        $page->assertOk();
        $page->assertSee('Guest Draft');
        $page->assertSee('Ontario');
        $page->assertSee('data-initial-step="2"', false);
        $page->assertSee('we restored your saved draft', false);
        $page->assertSee('guest-draft-discard', false);
    }

    public function test_guest_store_accepts_up_to_three_package_photos_and_rejects_more(): void
    {
        $response = $this->post('/portal/ship/guest', $this->guestPayload([
            'package_photos' => [
                UploadedFile::fake()->image('box-1.jpg', 30, 30),
                UploadedFile::fake()->image('box-2.png', 30, 30),
            ],
        ]));
        $shipment = Shipment::latest('id')->firstOrFail();
        $response->assertRedirect(route('portal.ship.guest.confirmation', $shipment));
        $this->assertSame(2, ShipmentPhoto::where('shipment_id', $shipment->id)->count());
        $first = ShipmentPhoto::where('shipment_id', $shipment->id)->orderBy('id')->firstOrFail();
        Storage::disk('local')->assertExists($first->path);
        $this->assertSame($first->path, $shipment->fresh()->package_photo_path);
        $this->assertSame('box-1.jpg', $first->original_name);

        $before = Shipment::count();
        $tooMany = $this->post('/portal/ship/guest', $this->guestPayload([
            'guest_email' => 'guest2@example.test',
            'guest_name' => 'Guest Two',
            'sender_email' => 'guest2@example.test',
            'sender_name' => 'Guest Two',
            'package_photos' => [
                UploadedFile::fake()->image('a.jpg', 10, 10),
                UploadedFile::fake()->image('b.jpg', 10, 10),
                UploadedFile::fake()->image('c.jpg', 10, 10),
                UploadedFile::fake()->image('d.jpg', 10, 10),
            ],
        ]));
        $tooMany->assertSessionHasErrors('package_photos');
        $this->assertSame($before, Shipment::count());
    }

    // ------------------------------------------------------------------ C10: guest → account

    public function test_save_account_form_prefills_guest_details_and_requires_guest_session(): void
    {
        $this->post('/portal/ship/guest', $this->guestPayload());
        $shipment = Shipment::latest('id')->firstOrFail();

        // Without the guest session the page is not exposed (fresh browser/session).
        $this->flushSession();
        $this->get(route('portal.ship.guest.save-account', ['shipment' => $shipment->id]))->assertNotFound();

        $page = $this->withSession(['guest_shipment_' . $shipment->id => true])
            ->get(route('portal.ship.guest.save-account', ['shipment' => $shipment->id]));
        $page->assertOk();
        $page->assertSee('value="Guest Shipper"', false);
        $page->assertSee('value="guest.shipper@example.test"', false);
        $page->assertSee('value="5550100100"', false);
        $page->assertSee('name="password_confirmation"', false);
        $page->assertSee('Create account and save shipment');
        // Saved-account copy must not reference cards (icon sprite ids such as
        // payment_mastercard_small are markup, not customer copy).
        $page->assertDontSee('card details', false);
        $page->assertDontSee('card number', false);
        $page->assertDontSee('save your card', false);
        $page->assertDontSee('store your card', false);
        $page->assertDontSee('saved card', false);
    }

    public function test_save_account_creates_customer_links_shipment_keeps_guest_email_and_logs_in(): void
    {
        $this->post('/portal/ship/guest', $this->guestPayload());
        $shipment = Shipment::latest('id')->firstOrFail();
        $session = ['guest_shipment_' . $shipment->id => true];

        $response = $this->withSession($session)->post(route('portal.ship.guest.save-account.store'), [
            'shipment' => $shipment->id,
            'name' => 'Guest Shipper',
            'email' => 'new.customer@example.test',
            'phone' => '5550100100',
            'password' => 'GuestPass123!',
            'password_confirmation' => 'GuestPass123!',
        ]);

        $response->assertRedirect('/portal/user/dashboard');
        $response->assertSessionHas('success');
        $this->assertTrue(Auth::check());

        $user = User::where('email', 'new.customer@example.test')->firstOrFail();
        $this->assertSame('user', $user->role);
        $this->assertTrue((bool) $user->is_active);
        $this->assertSame('Guest Shipper', $user->name);
        $this->assertSame('5550100100', $user->phone);
        $this->assertTrue(Auth::id() === $user->id);

        $shipment->refresh();
        $this->assertSame($user->id, $shipment->user_id);
        // guest_email is kept on the record for receipts/claims history.
        $this->assertSame('guest.shipper@example.test', $shipment->guest_email);

        $this->assertTrue(
            AuditLog::where('action', 'guest.account_created')
                ->where('subject_id', $shipment->id)
                ->where('user_id', $user->id)
                ->exists()
        );
    }

    public function test_existing_email_is_not_taken_over_and_sign_in_links_the_shipment(): void
    {
        $existing = $this->customer(['email' => 'existing@example.test', 'name' => 'Existing Customer']);
        $this->post('/portal/ship/guest', $this->guestPayload(['guest_email' => 'existing@example.test', 'sender_email' => 'existing@example.test']));
        $shipment = Shipment::latest('id')->firstOrFail();
        $session = ['guest_shipment_' . $shipment->id => true];

        $response = $this->withSession($session)->post(route('portal.ship.guest.save-account.store'), [
            'shipment' => $shipment->id,
            'name' => 'Impostor Name',
            'email' => 'Existing@Example.test',
            'phone' => '5550100999',
            'password' => 'AnotherPass123!',
            'password_confirmation' => 'AnotherPass123!',
        ]);

        $response->assertRedirect(route('portal.ship.guest.save-account', ['shipment' => $shipment->id]));
        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('You already have an account — sign in to save this shipment', session('errors')->first('email'));
        $this->assertSame(route('portal.login'), session('login_link'));
        $this->assertSame(route('portal.ship.guest.save-account', ['shipment' => $shipment->id]), session('url.intended'));
        // No new user, no silent link, password untouched.
        $this->assertSame(1, User::whereRaw('LOWER(email) = ?', ['existing@example.test'])->count());
        $this->assertNull($shipment->fresh()->user_id);
        $this->assertFalse(Auth::check());
        $this->assertTrue(password_verify('Customer123!', $existing->fresh()->password));

        // Signed-in landing (after login): the guest session links the shipment to the existing account.
        $link = $this->actingAs($existing)
            ->withSession($session)
            ->get(route('portal.ship.guest.save-account', ['shipment' => $shipment->id]));
        $link->assertRedirect('/portal/user/dashboard');
        $this->assertSame($existing->id, $shipment->fresh()->user_id);
        // guest_email is kept (here the guest used the existing account's address).
        $this->assertSame('existing@example.test', $shipment->fresh()->guest_email);
    }

    public function test_signed_in_user_with_guest_session_links_shipment_without_creating_account(): void
    {
        $customer = $this->customer(['email' => 'signed.in@example.test']);
        $this->post('/portal/ship/guest', $this->guestPayload());
        $shipment = Shipment::latest('id')->firstOrFail();

        $before = User::count();
        $response = $this->actingAs($customer)
            ->withSession(['guest_shipment_' . $shipment->id => true])
            ->get(route('portal.ship.guest.save-account', ['shipment' => $shipment->id]));

        $response->assertRedirect('/portal/user/dashboard');
        $this->assertSame($customer->id, $shipment->fresh()->user_id);
        $this->assertSame($before, User::count());
        $this->assertTrue(AuditLog::where('action', 'guest.shipment_linked')->where('subject_id', $shipment->id)->exists());
    }

    // ------------------------------------------------------------------ C11: drafts + ship again

    public function test_logged_in_draft_saves_to_db_resumes_prefilled_and_is_deleted_on_submit(): void
    {
        $customer = $this->customer();
        $draftPayload = [
            'sender_name' => 'Saved Draft Sender',
            'sender_country' => 'CA',
            'sender_state' => 'Ontario',
            'sender_city' => 'Toronto',
            'recipient_name' => 'Draft Recipient',
            'weight_kg' => '4',
            'packages' => '1',
            'service_id' => $this->service->id,
            'card_number' => '4111111111111111',
            'card_cvc' => '999',
            'package_photos' => ['ignored'],
        ];

        $save = $this->actingAs($customer)->postJson(route('portal.ship.draft.save'), [
            'data' => $draftPayload,
            'current_step' => 3,
        ]);
        $save->assertOk()->assertJson(['ok' => true]);

        $draft = ShipmentDraft::where('user_id', $customer->id)->firstOrFail();
        $this->assertSame(3, $draft->current_step);
        $this->assertSame('Saved Draft Sender', $draft->data['sender_name']);
        $this->assertSame('Ontario', $draft->data['sender_state']);
        $this->assertArrayNotHasKey('card_number', $draft->data);
        $this->assertArrayNotHasKey('card_cvc', $draft->data);
        $this->assertArrayNotHasKey('package_photos', $draft->data);

        // Returning to the account wizard auto-prefills the draft and starts at the saved step.
        $page = $this->actingAs($customer)->get(route('portal.ship.create'));
        $page->assertOk();
        $page->assertSee('Saved Draft Sender');
        $page->assertSee('Ontario');
        $page->assertSee('data-testid="draft-resumed-notice"', false);
        $page->assertSee('data-initial-step="3"', false);
        $page->assertSee('data-draft-url', false);

        // Finishing the shipment consumes the draft.
        $submit = $this->actingAs($customer)->post(route('portal.ship.create'), $this->userPayload([
            'sender_name' => 'Saved Draft Sender',
            'sender_country' => 'CA',
            'sender_state' => 'Ontario',
        ]));
        $shipment = Shipment::where('user_id', $customer->id)->latest('id')->firstOrFail();
        $submit->assertRedirect(route('portal.track.page', ['number' => $shipment->tracking_number]));
        $this->assertSame('Ontario', $shipment->sender_state);
        $this->assertNull(ShipmentDraft::where('user_id', $customer->id)->first());
    }

    public function test_draft_can_be_discarded_and_shipments_index_shows_draft_notice(): void
    {
        $customer = $this->customer();
        ShipmentDraft::create([
            'user_id' => $customer->id,
            'data' => ['sender_name' => 'Index Draft', 'recipient_name' => 'Someone'],
            'current_step' => 2,
        ]);

        $index = $this->actingAs($customer)->get(route('user.shipments.index'));
        $index->assertOk();
        $index->assertSee('data-testid="shipments-draft-notice"', false);
        $index->assertSee('Resume draft');

        $discard = $this->actingAs($customer)->delete(route('portal.ship.draft.destroy'));
        $discard->assertRedirect();
        $this->assertNull(ShipmentDraft::where('user_id', $customer->id)->first());
    }

    public function test_ship_again_prefills_from_past_shipment_for_owner_and_blocks_others(): void
    {
        $owner = $this->customer();
        $past = $this->pastShipment($owner);

        $page = $this->actingAs($owner)->get(route('portal.ship.again', $past));
        $page->assertOk();
        $page->assertSee('Shipping again from ' . $past->tracking_number);
        $page->assertSee('Past Sender');
        $page->assertSee('Past Co');
        $page->assertSee('10 Old Rd');
        $page->assertSee('Suite 4');
        $page->assertSee('Austin');
        $page->assertSee('Past Recipient');
        $page->assertSee('Recipient LLC');
        $page->assertSee('55 Rue Principale');
        $page->assertSee('Bureau 2');
        $page->assertSee('Montreal');
        $page->assertSee('Quebec');
        $page->assertSee('Leave at the side door');
        $page->assertSee('PO-77');
        // Shipment numeric casts render 2dp values into the prefilled inputs.
        $page->assertSee('value="4.50"', false);
        $page->assertSee('value="30.00"', false);
        $page->assertSee('data-testid="ship-again-banner"', false);
        // Past payment details are never copied.
        $page->assertDontSee('4242 4242 4242 4242', false);
        $page->assertDontSee('Past Card', false);

        // Shipments index offers "Ship again" on each row.
        $index = $this->actingAs($owner)->get(route('user.shipments.index'));
        $index->assertOk();
        $index->assertSee(route('portal.ship.again', $past), false);
        $index->assertSee('Ship again');

        // Another customer cannot reuse someone else's shipment.
        $other = $this->customer(['email' => 'other@example.test']);
        $this->actingAs($other)->get(route('portal.ship.again', $past))->assertForbidden();
    }

    // ------------------------------------------------------------------ C11: itemized price breakdown

    public function test_quote_breakdown_adds_up_to_quoted_total(): void
    {
        $response = $this->getJson(route('portal.ship.quote.public', [
            'service_id' => $this->service->id,
            'weight_kg' => 10,
            'packages' => 1,
        ]));
        $response->assertOk();
        $json = $response->json();

        // 20 base + 3/kg * 10kg = 50.00 total; 12% fuel: base 44.64 + fuel 5.36.
        $this->assertEquals(50.0, (float) $json['rate']);
        $b = $json['breakdown'];
        $this->assertSame('$50.00', $json['formatted']);
        $this->assertEquals(round(50 / 1.12, 2), (float) $b['service']);
        $this->assertEquals(round(50 - round(50 / 1.12, 2), 2), (float) $b['fuel_surcharge']);
        $this->assertEquals(0.0, (float) $b['other_fees']);
        $this->assertEquals(50.0, (float) $b['total']);
        $this->assertEquals(50.0, round($b['service'] + $b['fuel_surcharge'] + $b['other_fees'], 2));
        $this->assertSame('$44.64', $b['service_formatted']);
        $this->assertSame('$5.36', $b['fuel_surcharge_formatted']);
        $this->assertSame('$0.00', $b['other_fees_formatted']);
        $this->assertSame('$50.00', $b['total_formatted']);
        $this->assertStringContainsString('Fuel surcharge', $b['fuel_label']);
        $this->assertStringContainsString('12', $b['fuel_label']);

        // Setting-driven fuel percentage (10%): base = total / 1.10.
        Setting::setValue('fuel_surcharge_pct', '10', 'string', 'shipping');
        Setting::flushCache();
        $json10 = $this->getJson(route('portal.ship.quote.public', [
            'service_id' => $this->service->id,
            'weight_kg' => 10,
            'packages' => 1,
        ]))->json();
        $this->assertEquals(round(50 / 1.10, 2), (float) $json10['breakdown']['service']);
        $this->assertEquals(50.0, round($json10['breakdown']['service'] + $json10['breakdown']['fuel_surcharge'] + $json10['breakdown']['other_fees'], 2));

        Setting::setValue('fuel_surcharge_pct', '12', 'string', 'shipping');
        Setting::flushCache();

        // Rounding guard: base + fuel + other must equal the total for awkward rates.
        foreach ([20.01, 33.33, 123.45, 0.01, 99.99] as $rate) {
            $b = ShipmentPricingService::breakdown($rate);
            $this->assertEquals(round($rate, 2), round($b['service'] + $b['fuel_surcharge'] + $b['other_fees'], 2), "Breakdown mismatch for {$rate}");
            $this->assertEquals(round($rate, 2), $b['total']);
            $this->assertEquals(0.0, $b['other_fees']);
        }
    }

    public function test_guest_review_and_user_form_render_itemized_breakdown_before_payment(): void
    {
        $guest = $this->get('/portal/ship/guest');
        $guest->assertOk();
        $guest->assertSee('Service (base)');
        $guest->assertSee('Fuel surcharge');
        $guest->assertSee('Other fees');
        $guest->assertSee('data-breakdown="service"', false);
        $guest->assertSee('data-breakdown="fuel"', false);
        $guest->assertSee('data-breakdown="other"', false);
        $guest->assertSee('data-breakdown="total"', false);
        $guest->assertSee('data-breakdown-block', false);

        $customer = $this->customer();
        $userPage = $this->actingAs($customer)->get(route('portal.ship.create'));
        $userPage->assertOk();
        $userPage->assertSee('Service (base)');
        $userPage->assertSee('Fuel surcharge');
        $userPage->assertSee('Other fees');
        $userPage->assertSee('quoteBreakdown', false);
    }

    // ------------------------------------------------------------------ C11: saved cards (guarded contract)

    private function savedCardFor(User $user, string $number = '4242424242424242', bool $default = true): SavedCard
    {
        return SavedCard::create([
            'user_id' => $user->id,
            'brand' => 'visa',
            'last4' => substr($number, -4),
            'exp_month' => '12',
            'exp_year' => '2030',
            'holder_name' => $user->name,
            'billing_zip' => '38101',
            'pan_encrypted' => Crypt::encryptString($number),
            'is_default' => $default,
        ]);
    }

    public function test_saved_card_select_is_shown_and_submitted_card_charges_the_shipment(): void
    {
        $customer = $this->customer();
        $card = $this->savedCardFor($customer, '4242424242424242', true);

        $page = $this->actingAs($customer)->get(route('portal.ship.create'));
        $page->assertOk();
        $page->assertSee('id="saved_card_id"', false);
        $page->assertSee('Pay with saved card');
        $page->assertSee('Use a new card');
        $page->assertSee('4242');
        $page->assertDontSee('4242 4242 4242 4242'); // masked only, never the PAN
        $page->assertSee('value="' . $card->id . '" selected', false);

        // Saved card selected: raw card fields are not submitted at all.
        $payload = Arr::except($this->userPayload(), ['card_number', 'card_exp', 'card_cvc', 'card_name', 'card_zip']);
        $payload['saved_card_id'] = $card->id;

        $response = $this->actingAs($customer)->post(route('portal.ship.create'), $payload);
        $shipment = Shipment::where('user_id', $customer->id)->latest('id')->firstOrFail();
        $response->assertRedirect(route('portal.track.page', ['number' => $shipment->tracking_number]));

        $capture = PaymentCapture::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertSame('charged', $capture->status);
        $this->assertSame('4242', $capture->last4);
        $this->assertSame('Visa', $capture->brand);
        $this->assertNotNull($card->fresh()->last_used_at);
        $this->assertTrue(AuditLog::where('action', 'payment.card_captured')->where('subject_id', $shipment->id)->exists());
    }

    public function test_saved_card_must_belong_to_the_signed_in_customer(): void
    {
        $customer = $this->customer();
        $other = $this->customer(['email' => 'card.owner@example.test']);
        $foreignCard = $this->savedCardFor($other);

        $payload = Arr::except($this->userPayload(), ['card_number', 'card_exp', 'card_cvc', 'card_name', 'card_zip']);
        $payload['saved_card_id'] = $foreignCard->id;

        $response = $this->actingAs($customer)->post(route('portal.ship.create'), $payload);
        $response->assertSessionHasErrors('saved_card_id');
        $this->assertSame(0, Shipment::where('user_id', $customer->id)->count());
    }

    public function test_saved_card_guard_falls_back_to_raw_card_capture_when_cards_are_unavailable(): void
    {
        $customer = $this->customer();
        // Simulate the billing module's table being absent (class_exists/method_exists
        // guard + Schema::hasTable fallback): a stale saved_card_id must not break raw card capture.
        Schema::dropIfExists('saved_cards');

        $payload = $this->userPayload();
        $payload['saved_card_id'] = 999;

        $response = $this->actingAs($customer)->post(route('portal.ship.create'), $payload);
        $shipment = Shipment::where('user_id', $customer->id)->latest('id')->firstOrFail();
        $response->assertRedirect(route('portal.track.page', ['number' => $shipment->tracking_number]));

        $capture = PaymentCapture::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertSame('pending_manual', $capture->status);
        $this->assertSame('4242', $capture->last4);

        // The wizard still renders without the saved-card table.
        $page = $this->actingAs($customer)->get(route('portal.ship.create'));
        $page->assertOk();
        $page->assertDontSee('id="saved_card_id"', false);
    }

    // ------------------------------------------------------------------ C8: installable PWA

    public function test_pwa_manifest_icons_service_worker_and_offline_page(): void
    {
        $manifestPath = public_path('manifest.webmanifest');
        $this->assertFileExists($manifestPath);
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest, 'manifest.webmanifest must be valid JSON');
        $this->assertSame('FedEx', $manifest['name']);
        $this->assertSame('FedEx', $manifest['short_name']);
        $this->assertSame('/portal/track', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#ffffff', $manifest['background_color']);
        $this->assertSame('#4d148c', $manifest['theme_color']);
        $this->assertNotEmpty($manifest['description']);

        $sizes = [];
        $purposes = [];
        foreach ($manifest['icons'] as $icon) {
            $sizes[] = $icon['sizes'];
            $purposes[] = $icon['purpose'] ?? 'any';
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
            $info = getimagesize(public_path(ltrim($icon['src'], '/')));
            $this->assertNotFalse($info, $icon['src'] . ' must be a readable image');
            $this->assertSame($icon['sizes'], $info[0] . 'x' . $info[1]);
        }
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $this->assertContains('maskable', $purposes);

        $apple = public_path('portal-assets/icons/apple-touch-icon.png');
        $this->assertFileExists($apple);
        $appleInfo = getimagesize($apple);
        $this->assertSame('180x180', $appleInfo[0] . 'x' . $appleInfo[1]);

        $shortcutUrls = array_column($manifest['shortcuts'], 'url');
        $this->assertContains('/portal/track', $shortcutUrls);
        $this->assertContains('/portal/ship/guest', $shortcutUrls);
        $this->assertContains('/portal/user/shipments', $shortcutUrls);
        $this->assertContains('/portal/user/claims', $shortcutUrls);

        // Service worker: v3 cache namespace, offline fallback, tracking cache,
        // never caches non-GET or private/auth/API routes.
        $sw = (string) file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("VERSION = 'v3'", $sw);
        $this->assertStringContainsString("SHELL_CACHE", $sw);
        $this->assertStringContainsString("TRACK_CACHE", $sw);
        $this->assertStringContainsString("OFFLINE_URL = '/offline'", $sw);
        $this->assertStringContainsString("request.method !== 'GET'", $sw);
        $this->assertStringContainsString("isNeverCache", $sw);
        $this->assertStringContainsString('/portal/login', $sw);
        $this->assertStringContainsString("TRACK_PATH = '/portal/track'", $sw);
        $this->assertStringContainsString('staleWhileRevalidate', $sw);
        $this->assertStringContainsString('caches.keys()', $sw);

        $pwa = (string) file_get_contents(public_path('portal-assets/pwa.js'));
        $this->assertStringContainsString("register('/sw.js'", $pwa);
        $this->assertStringContainsString('beforeinstallprompt', $pwa);
        $this->assertStringContainsString('fedex:lastTracking', $pwa);
        $this->assertStringContainsString('.deliveryDateText', $pwa);
        $this->assertStringContainsString("addEventListener('offline'", $pwa);

        foreach (['public/sw.js', 'public/portal-assets/pwa.js', 'public/portal-assets/guest-shipping.js'] as $file) {
            $this->assertNodeSyntaxCheck($file);
        }

        // Offline page is a standalone, FedEx-styled app page with retry + cached tracking hooks.
        $offline = $this->get('/offline');
        $offline->assertOk();
        $offline->assertSee('data-pwa-offline-page', false);
        $offline->assertSee('data-offline-retry', false);
        $offline->assertSee('data-offline-saved', false);
        $offline->assertSee('data-offline-empty', false);
        $offline->assertSee('data-offline-status', false);
        $offline->assertSee('/portal/track', false);
        $offline->assertSee('rel="manifest"', false);
        $offline->assertSee('/portal-assets/pwa.js', false);
        $offline->assertSee('email and SMS', false);

        // Public layout carries the PWA head tags + pwa.js.
        $layout = (string) file_get_contents(resource_path('views/layouts/public.blade.php'));
        $this->assertStringContainsString('rel="manifest"', $layout);
        $this->assertStringContainsString('apple-touch-icon', $layout);
        $this->assertStringContainsString('apple-mobile-web-app-capable', $layout);
        $this->assertStringContainsString('/portal-assets/pwa.js', $layout);
    }

    private function assertNodeSyntaxCheck(string $relativePath): void
    {
        $out = [];
        $code = 1;
        exec('node --version 2>&1', $out, $code);
        if ($code !== 0) {
            $this->markTestSkipped('node is not available for syntax checks');
        }
        $out = [];
        exec('node --check ' . escapeshellarg(base_path($relativePath)) . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, 'node --check failed for ' . $relativePath . ': ' . implode("\n", $out));
    }
}
