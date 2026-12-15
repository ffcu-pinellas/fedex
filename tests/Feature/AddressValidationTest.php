<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Location;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Real Census address validation (verified | unverified | unavailable),
 * address autocomplete (signed-in + guest), and the complete guest
 * shipment Admin/Telegram notifications.
 */
class AddressValidationTest extends TestCase
{
    use RefreshDatabase;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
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
        Setting::setValue('telegram_events', 'guest_created,shipment_created', 'string', 'telegram');
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::setValue('sms_enabled', '0', 'bool', 'features');
        Setting::setValue('guest_shipping', '1', 'bool', 'features');
        Setting::setValue('card_capture_enabled', '1', 'bool', 'features');
        Setting::setValue('address_validation_enabled', '1', 'bool', 'features');
        Setting::setValue('insurance_rate_percent', '2', 'string', 'shipping');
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

    private function censusVerified(): void
    {
        Http::fake([
            '*geocoding.geo.census.gov*' => Http::response([
                'result' => [
                    'addressMatches' => [
                        ['matchedAddress' => '100 MAIN ST, MEMPHIS, TN, 38101'],
                    ],
                ],
            ], 200),
            '*nominatim.openstreetmap.org*' => Http::response([], 200),
            '*api.telegram.org*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
            '*' => Http::response([], 200),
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

    private function memphisParty(array $overrides = []): array
    {
        return array_merge([
            'address' => '100 Main St',
            'address2' => '',
            'city' => 'Memphis',
            'state' => 'TN',
            'postal' => '38101',
            'country' => 'US',
        ], $overrides);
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
            'recipient_address' => '200 King St',
            'recipient_city' => 'Memphis',
            'recipient_state' => 'TN',
            'recipient_postal' => '38101',
            'recipient_country' => 'US',
            'weight_kg' => 2,
            'length_cm' => 40,
            'width_cm' => 30,
            'height_cm' => 20,
            'packages' => 1,
            'declared_value' => 500,
            'insurance_amount' => 500,
            'contents_type' => 'merchandise',
            'service_id' => $this->service->id,
            'card_number' => '4242 4242 4242 4242',
            'card_exp' => '12/30',
            'card_cvc' => '123',
            'card_name' => 'Guest Shipper',
            'card_zip' => '38101',
        ], $overrides);
    }

    // ------------------------------------------------------------------ check endpoint

    public function test_auth_address_check_verified_against_census(): void
    {
        $this->censusVerified();

        $this->actingAs($this->customer())
            ->postJson(route('portal.addresses.check'), $this->memphisParty())
            ->assertOk()
            ->assertJsonPath('status', 'verified')
            ->assertJsonPath('matched_address', '100 MAIN ST, MEMPHIS, TN, 38101')
            ->assertJsonPath('standardized.city', 'MEMPHIS')
            ->assertJsonPath('standardized.state', 'TN')
            ->assertJsonPath('standardized.postal', '38101')
            ->assertJsonPath('standardized.address', '100 MAIN ST');
    }

    public function test_address_check_unverified_when_census_has_no_match(): void
    {
        Http::fake([
            '*geocoding.geo.census.gov*' => Http::response(['result' => ['addressMatches' => []]], 200),
            '*' => Http::response([], 200),
        ]);

        $this->actingAs($this->customer())
            ->postJson(route('portal.addresses.check'), $this->memphisParty(['address' => '999 Nowhere Ln']))
            ->assertOk()
            ->assertJsonPath('status', 'unverified')
            ->assertJsonPath('standardized', null);
    }

    public function test_address_check_unavailable_when_census_is_down(): void
    {
        Http::fake([
            '*geocoding.geo.census.gov*' => Http::response('boom', 500),
            '*' => Http::response([], 200),
        ]);

        $this->actingAs($this->customer())
            ->postJson(route('portal.addresses.check'), $this->memphisParty())
            ->assertOk()
            ->assertJsonPath('status', 'unavailable')
            ->assertJsonPath('standardized', null);
    }

    public function test_address_check_missing_fields_unverified_without_calling_census(): void
    {
        // Even a "verified" Census stub must not verify an incomplete address.
        $this->censusVerified();

        $this->actingAs($this->customer())
            ->postJson(route('portal.addresses.check'), $this->memphisParty(['city' => '']))
            ->assertOk()
            ->assertJsonPath('status', 'unverified');
    }

    public function test_guest_address_check_is_public_and_non_us_is_unavailable(): void
    {
        $this->censusVerified();

        $this->postJson(route('portal.ship.guest.address-check'), $this->memphisParty())
            ->assertOk()
            ->assertJsonPath('status', 'verified');

        $this->postJson(route('portal.ship.guest.address-check'), $this->memphisParty(['country' => 'CA', 'state' => 'Ontario', 'postal' => 'M5H 2N2']))
            ->assertOk()
            ->assertJsonPath('status', 'unavailable');
    }

    public function test_address_check_never_claims_verified_when_validation_disabled(): void
    {
        Setting::setValue('address_validation_enabled', '0', 'bool', 'features');
        Setting::flushCache();
        $this->censusVerified();

        $this->actingAs($this->customer())
            ->postJson(route('portal.addresses.check'), $this->memphisParty())
            ->assertOk()
            ->assertJsonPath('status', 'unavailable');
    }

    // ------------------------------------------------------------------ autocomplete

    public function test_suggest_authenticated_uses_address_book_and_past_shipments(): void
    {
        $this->censusVerified();
        $user = $this->customer();
        Address::create([
            'user_id' => $user->id,
            'label' => 'Home',
            'kind' => 'both',
            'contact_name' => 'Cara Customer',
            'address_line1' => '742 Evergreen Terrace',
            'city' => 'Springfield',
            'state' => 'IL',
            'postal' => '62704',
            'country' => 'US',
        ]);
        Shipment::create([
            'tracking_number' => '123456789012',
            'user_id' => $user->id,
            'service_id' => $this->service->id,
            'status' => 'delivered',
            'sender_name' => 'Past Sender',
            'sender_address' => '10 Old Rd',
            'sender_city' => 'Austin',
            'sender_state' => 'TX',
            'sender_postal' => '73301',
            'sender_country' => 'US',
            'recipient_name' => 'Past Recipient',
            'recipient_address' => '55 Other St',
            'recipient_city' => 'Dallas',
            'recipient_state' => 'TX',
            'recipient_postal' => '75001',
            'recipient_country' => 'US',
            'weight_kg' => 1,
            'packages' => 1,
        ]);

        $this->actingAs($user)
            ->getJson(route('portal.addresses.suggest', ['q' => 'Evergreen', 'field' => 'address']))
            ->assertOk()
            ->assertJsonPath('suggestions.0.address', '742 Evergreen Terrace')
            ->assertJsonPath('suggestions.0.city', 'Springfield')
            ->assertJsonPath('suggestions.0.source', 'address_book');

        $this->actingAs($user)
            ->getJson(route('portal.addresses.suggest', ['q' => 'Austin', 'field' => 'city']))
            ->assertOk()
            ->assertJsonFragment(['city' => 'Austin', 'source' => 'past_shipment']);
    }

    public function test_guest_suggest_uses_locations_and_never_leaks_user_addresses(): void
    {
        $this->censusVerified();
        $user = $this->customer();
        Address::create([
            'user_id' => $user->id,
            'label' => 'Secret',
            'kind' => 'both',
            'contact_name' => 'Cara Customer',
            'address_line1' => '742 Evergreen Terrace',
            'city' => 'Springfield',
            'state' => 'IL',
            'postal' => '62704',
            'country' => 'US',
        ]);
        Location::create([
            'code' => 'MEM',
            'name' => 'Memphis Hub',
            'type' => 'hub',
            'address' => '1 FedEx Pkwy',
            'city' => 'Memphis',
            'state' => 'TN',
            'postal_code' => '38118',
            'country' => 'US',
            'is_active' => true,
        ]);

        $this->getJson(route('portal.ship.guest.address-suggest', ['q' => 'Evergreen', 'field' => 'address']))
            ->assertOk()
            ->assertJsonPath('suggestions', []);

        $this->getJson(route('portal.ship.guest.address-suggest', ['q' => 'Memphis', 'field' => 'city']))
            ->assertOk()
            ->assertJsonFragment(['city' => 'Memphis', 'source' => 'location']);
    }

    // ------------------------------------------------------------------ guest store + notifications

    public function test_guest_shipment_stores_validation_statuses_and_notifies_admins(): void
    {
        $this->censusVerified();
        $admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
            'password' => 'Admin12345!',
        ]);

        $this->post(route('portal.ship.guest.store'), $this->guestPayload())
            ->assertRedirect();

        $shipment = Shipment::latest('id')->first();
        $this->assertNotNull($shipment, 'guest submission must create a Shipment record');
        $this->assertNull($shipment->user_id);
        $this->assertSame('verified', $shipment->sender_address_status);
        $this->assertSame('verified', $shipment->recipient_address_status);
        $this->assertNotNull($shipment->address_validation);
        $this->assertNotNull($shipment->address_validated_at);

        // Every admin gets an in-app notification with the full arranged detail.
        $note = UserNotification::where('user_id', $admin->id)
            ->where('type', 'guest_created')
            ->latest('id')
            ->first();
        $this->assertNotNull($note, 'admin must be notified of the guest shipment');
        $this->assertStringContainsString((string) $shipment->tracking_number, (string) $note->body);
        $this->assertStringContainsString('Rita Recipient', (string) $note->body);
        $this->assertStringContainsString('200 King St', (string) $note->body);
        $this->assertStringContainsString('guest.shipper@example.test', (string) $note->body);
        $this->assertStringContainsString('Guest Shipper', (string) $note->body);

        // Visible in the Admin shipments list.
        $this->actingAs($admin)
            ->get(route('admin.shipments.index'))
            ->assertOk()
            ->assertSee((string) $shipment->tracking_number)
            ->assertSee('guest.shipper@example.test');
    }

    public function test_guest_shipment_telegram_message_contains_all_details_without_full_card(): void
    {
        Setting::setValue('telegram_enabled', '1', 'bool', 'telegram');
        Setting::setValue('telegram_bot_token', 'test-token', 'secret', 'telegram');
        Setting::setValue('telegram_chat_id', '12345', 'string', 'telegram');
        Setting::flushCache();
        $this->censusVerified();

        $this->post(route('portal.ship.guest.store'), $this->guestPayload())
            ->assertRedirect();

        $shipment = Shipment::latest('id')->first();
        $this->assertNotNull($shipment);

        Http::assertSent(function (HttpRequest $request) use ($shipment) {
            if (! str_contains($request->url(), 'api.telegram.org') || ! str_contains($request->url(), 'sendMessage')) {
                return false;
            }
            $text = (string) ($request->data()['text'] ?? '');
            $checks = [
                'New guest shipment',
                (string) $shipment->tracking_number,
                'FedEx Ground',
                // sender block
                'Guest Shipper',
                '100 Main St',
                'Memphis',
                'guest.shipper@example.test',
                '5550100100',
                // recipient block
                'Rita Recipient',
                '200 King St',
                // package + values
                '2.00 kg',
                '40×30×20',
                'Declared value: $500.00',
                'Insurance: $500.00',
                // payment summary: brand + last4 only
                '•• 4242',
                // address check + links
                'Address check: Sender Verified',
                'Recipient Verified',
                '/portal/admin/shipments/',
                '/portal/track?number=' . $shipment->tracking_number,
                'Guest contact:',
            ];
            foreach ($checks as $needle) {
                if (! str_contains($text, $needle)) {
                    return false;
                }
            }

            return ! str_contains($text, '4242 4242')
                && ! str_contains($text, '4242424242424242');
        });
    }

    // ------------------------------------------------------------------ wiring regression

    public function test_confirmation_translation_keys_all_resolve(): void
    {
        // Regression: ship.confirmation.save_account_cta was missing from both
        // lang files, so the confirmation CTA rendered the raw key
        // "SHIP.CONFIRMATION.SAVE_ACCOUNT_CTA" to the user.
        $keys = [
            'receipt_sent', 'receipt_failed', 'track_cta', 'save_shipment_cta',
            'save_heading', 'save_copy', 'save_account_cta',
            'already_have_account', 'sign_in', 'sign_in_note',
        ];
        foreach (['en', 'es'] as $locale) {
            foreach ($keys as $key) {
                $full = 'ship.confirmation.' . $key;
                $value = __('ship.confirmation.' . $key, [], $locale);
                // receipt_sent carries :email but must still resolve (not echo the key).
                $this->assertNotSame($full, $value, "{$locale} is missing {$full}");
                $this->assertNotSame('', trim((string) $value));
            }
        }
    }

    public function test_guest_store_not_rate_limited_after_repeated_submissions(): void
    {
        // Regression: the old throttle:6,1 on the guest store returned a raw
        // "429 Too Many Requests" page while testing the form repeatedly.
        $this->censusVerified();

        for ($i = 0; $i < 8; $i++) {
            $this->post(route('portal.ship.guest.store'), $this->guestPayload())
                ->assertRedirect();
        }
        $this->assertSame(8, Shipment::whereNull('user_id')->count());
    }

    public function test_autocomplete_is_google_style_dropdown_and_apply_button_is_styled(): void
    {
        $js = file_get_contents(public_path('portal-assets/address-autocomplete.js'));
        $this->assertStringContainsString('addr-ac-dropdown', $js);
        $this->assertStringContainsString('ArrowDown', $js);
        $this->assertStringContainsString('ArrowUp', $js);
        $this->assertStringContainsString('AbortController', $js);
        $this->assertStringContainsString('aria-activedescendant', $js);
        $this->assertStringNotContainsString('ensureDatalist', $js);
        $this->assertStringNotContainsString("createElement('datalist')", $js);

        $guestCss = file_get_contents(public_path('portal-assets/guest-shipping.css'));
        $this->assertStringContainsString('.guest-address-check__apply', $guestCss);
        $this->assertStringContainsString('.guest-address-check__apply:hover', $guestCss);

        $portalCss = file_get_contents(public_path('portal-assets/portal.css'));
        $this->assertStringContainsString('.addr-check-apply', $portalCss);
    }

    public function test_support_chat_lives_in_assistant_not_page_card(): void
    {
        $this->censusVerified();

        // Support page: no in-page chat card anymore; chat opens in the
        // FedEx Assistant panel via the open-chat buttons.
        $support = $this->get(route('portal.support.page'))->assertOk()->getContent();
        $this->assertStringNotContainsString('support-chat-card', $support);
        $this->assertStringContainsString('data-support-chat-open', $support);

        // Tracking is the scraped mirror shell: it carries only the bridge,
        // which lazy-loads the assistant chat assets on demand (no inline
        // support-chat config). Guest shipping is a Blade page and carries
        // the inline config + chat assets.
        $track = $this->get(route('portal.track.page'))->assertOk()->getContent();
        $this->assertStringContainsString('fedex-bridge.js?v=20261217a', $track);
        $this->assertStringNotContainsString('support-chat-config', $track);

        $guest = $this->get(route('portal.ship.guest.create'))->assertOk()->getContent();
        $this->assertStringContainsString('support-chat-config', $guest);
        $this->assertStringContainsString('fedex-bridge.js', $guest);
        $this->assertStringContainsString('support-chat.js', $guest);

        // Static mirror pages (bridge only) lazy-load the chat assets on demand.
        $bridge = file_get_contents(public_path('portal-assets/fedex-bridge.js'));
        $this->assertStringContainsString('/portal/support/chat/config', $bridge);
        $this->assertStringContainsString('loadSupportChatAssets', $bridge);

        // Picking a suggestion auto-runs that party's address check.
        $ac = file_get_contents(public_path('portal-assets/address-autocomplete.js'));
        $this->assertStringContainsString('[data-address-check="', $ac);
        $this->assertStringContainsString('checkBtn.click()', $ac);
    }

    public function test_guest_and_user_forms_wire_real_check_and_autocomplete(): void
    {
        $this->censusVerified();

        $guest = $this->get(route('portal.ship.guest.create'))->assertOk()->getContent();
        $this->assertStringContainsString('data-check-url', $guest);
        $this->assertStringContainsString('/ship/guest/address-check', $guest);
        $this->assertStringContainsString('data-address-suggest', $guest);
        $this->assertStringContainsString('address-autocomplete.js', $guest);

        $shipForm = file_get_contents(resource_path('views/user/ship-form.blade.php'));
        $this->assertStringContainsString("route('portal.addresses.check')", $shipForm);
        $this->assertStringContainsString("res.status === 'verified'", $shipForm);
        $this->assertStringNotContainsString("panelValid(parseInt(step, 10))", $shipForm);

        $guestJs = file_get_contents(public_path('portal-assets/guest-shipping.js'));
        $this->assertStringContainsString("button.getAttribute('data-check-url')", $guestJs);
        $this->assertStringContainsString("res.status === 'verified'", $guestJs);
        $this->assertStringNotContainsString("var valid = validatePanel(step);", $guestJs);
    }
}
