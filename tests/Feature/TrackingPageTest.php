<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Shipment;
use App\Models\TrackingNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Public tracking page: the landing, results and not-found states must all be
 * served inside the localized scraped FedEx tracking shell (not the built Blade
 * layout), with our functional widgets mounted into the FedEx content area.
 *
 * Covers: scraped header/footer/marketing markers, landing 4-tab hero, 30-number
 * batch + multi-number results, query-param aliases, not-found exact copy,
 * FedEx detailed-tracking result (title navbar, grouped travel history,
 * visible shipment facts), owner/guest gating, public POD + claim CTA, ES landing,
 * invalidation (tracking number status + shipments.invalidated_at), and the
 * scraped Advanced Shipment Tracking page.
 */
class TrackingPageTest extends TestCase
{
    use RefreshDatabase;

    private const TRACKING = '281397569145';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Z4xkAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
        ]);
        Setting::query()->delete();
        Setting::flushCache();
        Setting::setValue('public_tracking_enabled', '1', 'bool', 'features');
        Setting::setValue('tracking_subscriptions_enabled', '1', 'bool', 'features');
        Setting::setValue('pdf_labels_enabled', '1', 'bool', 'features');
        Setting::setValue('telegram_enabled', '0', 'bool', 'telegram');
        Setting::setValue('telegram_activity_notifications', '0', 'bool', 'telegram');
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::flushCache();
        app()->setLocale('en');
    }

    private function owner(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'user',
            'is_active' => true,
            'name' => 'Jane Owner',
            'email' => 'jane.owner@example.test',
        ], $overrides));
    }

    private function shipment(User $owner, array $overrides = []): Shipment
    {
        return Shipment::create(array_merge([
            'tracking_number' => self::TRACKING,
            'user_id' => $owner->id,
            'status' => 'on_hold',
            'sender_name' => 'Acme Corp',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'recipient_name' => 'Joseph Mounts',
            'recipient_city' => 'Harrington',
            'recipient_state' => 'DE',
            'hold_reason' => 'Awaiting customs paperwork',
        ], $overrides));
    }

    // ------------------------------------------------------------------
    // Landing
    // ------------------------------------------------------------------

    public function test_landing_is_the_scraped_shell_with_our_hero_and_marketing(): void
    {
        $response = $this->get('/en-us/tracking.html');

        $response->assertOk();
        $html = $response->getContent();

        // Scraped FedEx page chrome + marketing section, not the built layout.
        $response->assertSee('<title>Tracking Your Shipment or Packages | FedEx</title>', false);
        $response->assertSee('fxg-header', false);
        $response->assertSee('fxg-footer', false);
        $response->assertSee('fxg-breadcrumbs', false);
        $response->assertSee('Take control of your deliveries');
        $response->assertSee('trk-shell trk-state-landing', false);
        $response->assertDontSee('fdx-simplified-header-footer', false);
        $response->assertDontSee('trk-LandingModule-div', false);

        // Our rebuilt 4-tab hero is mounted at the FedEx landing-module spot.
        $response->assertSee('trackingLandingContainer_v1 trk-landing-container', false);
        $response->assertSee('trk-landing__tabs', false);
        $response->assertSee('data-trk-tab="number"', false);
        $response->assertSee('data-trk-tab="reference"', false);
        $response->assertSee('data-trk-tab="tcn"', false);
        $response->assertSee('data-trk-tab="pod"', false);
        $response->assertSee('data-trk-panel="pod"', false);
        $response->assertSee('data-trk-numbers', false);
        $response->assertSee('action="/portal/track"', false);
        $response->assertSee('name="reference"', false);
        $response->assertSee('name="tcn"', false);
        $response->assertSee('action="/portal/track"', false);

        // PWA + our CSS/JS loaded last (after the scraped AEM assets).
        $response->assertSee('manifest.webmanifest', false);
        $response->assertSee('theme-color', false);
        $response->assertSee('apple-touch-icon', false);
        $response->assertSee('/portal-assets/tracking.css?v=20261221', false);
        $response->assertSee('/portal-assets/tracking-landing.css?v=20261216', false);
        $response->assertSee('/portal-assets/tracking.js?v=20261221', false);
        $response->assertSee('/portal-assets/tracking-landing.js?v=20261217', false);
        $this->assertGreaterThan(
            strpos($html, '/etc.clientlibs/fedex-core/clientlibs/clientlib-base.min.'),
            strpos($html, '/portal-assets/tracking.css?v=20261221'),
            'Our tracking CSS must load after the AEM clientlib CSS.'
        );
        $this->assertGreaterThan(
            strpos($html, 'fedex-bridge.js'),
            strpos($html, '/portal-assets/tracking-landing.js?v=20261217'),
            'Our tracking JS must load after the mirror scripts.'
        );

        // Landing extras + shared help panel still render above the footer;
        // the "Get tracking updates" sign-up section was removed.
        $response->assertDontSee('data-trk-notify-form', false);
        $response->assertDontSee('Get tracking updates');
        $response->assertSee('data-support-help', false);
        $response->assertSee('trk-landing-extras', false);

        // Zero external asset fetches.
        $this->assertDoesNotMatchRegularExpression(
            '/<(?:script|link)\b[^>]*(?:src|href)="https?:\/\//i',
            $html,
            'The tracking page must not fetch external scripts/stylesheets.'
        );
    }

    public function test_portal_track_route_serves_the_same_scraped_landing(): void
    {
        $response = $this->get('/portal/track');

        $response->assertOk();
        $response->assertSee('fxg-header', false);
        $response->assertSee('fxg-footer', false);
        $response->assertSee('Take control of your deliveries');
        $response->assertSee('trk-shell trk-state-landing', false);
        $response->assertSee('trk-landing__tabs', false);
        $response->assertSee('/portal-assets/tracking.css?v=20261221', false);
    }

    public function test_spanish_landing_keeps_scraped_spanish_shell_and_spanish_hero(): void
    {
        $response = $this->get('/en-us/tracking.html?lang=es');

        $response->assertOk();
        $response->assertSee('Toma el control de tus entregas');
        $response->assertSee('trk-shell trk-state-landing', false);
        $response->assertSee('trk-landing__tabs', false);
        $response->assertSee('Rastrear por referencia');
        $response->assertSee('RASTREAR');
        $response->assertSee('name="lang" value="es"', false);
        $response->assertSee('fxg-footer', false);
        $response->assertDontSee('Take control of your deliveries');
    }

    // ------------------------------------------------------------------
    // Not found
    // ------------------------------------------------------------------

    public function test_not_found_is_served_in_the_scraped_shell_with_exact_copy(): void
    {
        foreach (['/en-us/tracking.html?number=bad', '/portal/track?number=bad'] as $url) {
            $response = $this->get($url);

            $response->assertOk();
            $response->assertSee('<title>Tracking | FedEx</title>', false);

            // Scraped chrome, not the built layout.
            $response->assertSee('fxg-header', false);
            $response->assertSee('fxg-footer', false);
            $response->assertDontSee('fdx-simplified-header-footer', false);
            $response->assertSee('trk-shell trk-state-notfound', false);

            // FedEx Tracking bar + warning card.
            $response->assertSee('FedEx<sup>®</sup> Tracking', false);
            $response->assertSee('Track Another Shipment');
            $response->assertSee('Local Scan Time');
            $response->assertSee('>Help</a>', false);
            $response->assertSee('data-trk-notfound', false);
            $response->assertSee("We can't find that tracking number. Please check with the shipper to make sure it's the correct one.", false);

            // No landing hero/form, no marketing section, no breadcrumb, no mount.
            $response->assertDontSee('Take control of your deliveries');
            $response->assertDontSee('trk-landing__tabs', false);
            $response->assertDontSee('trk-LandingModule-div', false);
            $response->assertDontSee('trackingLandingContainer_v1', false);
            $response->assertDontSee('fxg-breadcrumbs', false);

            // Still our assets last.
            $response->assertSee('/portal-assets/tracking.css?v=20261221', false);
            $response->assertSee('/portal-assets/tracking.js?v=20261221', false);
        }
    }

    // ------------------------------------------------------------------
    // Results
    // ------------------------------------------------------------------

    public function test_valid_lookup_renders_results_inside_the_scraped_shell(): void
    {
        $owner = $this->owner();
        $this->shipment($owner);

        $response = $this->get('/en-us/tracking.html?number=' . self::TRACKING);

        $response->assertOk();
        $response->assertSee('<title>Detailed Tracking</title>', false);

        // Scraped shell (header/footer), marketing and breadcrumb removed.
        $response->assertSee('fxg-header', false);
        $response->assertSee('fxg-footer', false);
        $response->assertDontSee('fxg-breadcrumbs', false);
        $response->assertSee('trk-shell trk-state-results', false);
        $response->assertDontSee('fdx-simplified-header-footer', false);
        $response->assertDontSee('Take control of your deliveries');
        $response->assertDontSee('trk-LandingModule-div', false);
        $response->assertDontSee('trackingLandingContainer_v1', false);

        // FedEx simplified detailed-tracking page: purple status hero above
        // the title navbar (this shipment is on hold, i.e. not delivered),
        // status alert, From/To, grouped travel history, visible shipment
        // facts. No hidden overview, no help panel, no updates sign-up.
        $response->assertSee('phase3-view__hero phase3-view__hero--compact', false);
        $response->assertSee('trk-detail-navbar', false);
        $response->assertSee('Tracking ID:');
        $response->assertSee('detail-view-sections-desktop', false);
        $response->assertSee('detail-view-sections-mobile', false);
        $response->assertSee('On Hold');
        $response->assertSee('deliveryDateText', false);
        $response->assertDontSee('<details class="trk-overview">', false);
        $response->assertSee('Shipment facts');
        $response->assertSee('TRACKING NUMBER');
        $response->assertDontSee('trk-notify', false);
        $response->assertDontSee('Get tracking updates');
        $response->assertDontSee('data-support-help', false);
        $response->assertSee('data-trk-copy="' . self::TRACKING . '"', false);
        $response->assertSee('data-trk-share="' . self::TRACKING . '"', false);

        // Component CSS needed by the results fragments loads before ours.
        $response->assertSee('/portal-assets/fedex-login/styles.css?v=20261216', false);
        $response->assertSee('/wtrk/track/styles-U2SS66QN.css', false);
        $response->assertSee('/portal-assets/tracking.css?v=20261221', false);
        $response->assertSee('/portal-assets/tracking-landing.css?v=20261216', false);
        $response->assertSee('/portal-assets/tracking.js?v=20261221', false);
        $response->assertSee('/portal-assets/tracking-landing.js?v=20261217', false);

        // Detail-page CSS hooks ship in our tracking stylesheet.
        $css = (string) file_get_contents(public_path('portal-assets/tracking.css'));
        $this->assertStringContainsString('.trk-detail-navbar', $css);
        $this->assertStringContainsString('.trk-kebab__menu', $css);
        $this->assertStringContainsString('[data-trk-accordion-panel][hidden]', $css);
    }

    public function test_portal_track_route_serves_the_same_results_shell(): void
    {
        $this->shipment($this->owner());

        $response = $this->get('/portal/track?number=' . self::TRACKING);

        $response->assertOk();
        $response->assertSee('fxg-header', false);
        $response->assertSee('fxg-footer', false);
        $response->assertSee('trk-shell trk-state-results', false);
        $response->assertSee('trk-detail-navbar', false);
        $response->assertSee('On Hold');
        $response->assertDontSee('Take control of your deliveries');
    }

    public function test_all_number_query_aliases_resolve_the_shipment(): void
    {
        $this->shipment($this->owner());

        foreach (['number', 'trknbr', 'tracknumbers', 'trackingNumber', 'reference', 'tcn'] as $key) {
            $response = $this->get('/en-us/tracking.html?' . $key . '=' . self::TRACKING);

            $response->assertOk();
            $response->assertSee('trk-detail-navbar', false);
            $response->assertSee('On Hold');
            $response->assertDontSee('data-trk-notfound', false);
        }
    }

    public function test_delivered_result_shows_public_pod_and_claim_cta_to_guests(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('pods/test/photo.png', base64_decode(self::PNG));
        Storage::disk('local')->put('pods/test/signature.png', base64_decode(self::PNG));

        $owner = $this->owner(['name' => 'Olivia Owner', 'email' => 'olivia@example.test']);
        $shipment = $this->shipment($owner, [
            'status' => 'delivered',
            'delivered_at' => now(),
            'pod_at' => now(),
            'pod_photo_path' => 'pods/test/photo.png',
            'pod_signature_path' => 'pods/test/signature.png',
            'pod_by' => 'Jane Doe',
            'pod_location' => 'Front door',
        ]);

        $response = $this->get('/en-us/tracking.html?number=' . self::TRACKING);

        $response->assertOk();
        $response->assertSee('Proof of delivery');
        $response->assertSee('/portal/track/pod/' . self::TRACKING . '/photo', false);
        $response->assertSee('/portal/track/pod/' . self::TRACKING . '/signature', false);
        $response->assertSee("This wasn't delivered to me", false);
        $response->assertSee('/portal/claims/create?tracking=' . self::TRACKING . '&amp;reason=not_delivered', false);
        // Delivered + POD media: the phase3 delivered card is the initial
        // view and the full simplified detail starts hidden behind
        // "View more details".
        $response->assertSee('phase3-view__card phase3-view__card--delivered phase3-view__card--has-ppod', false);
        $response->assertSee('View more details');
        $response->assertSee('data-trk-view-details="details"', false);
        $response->assertSee('data-trk-details-panel="details"', false);
        $response->assertSee('data-trk-card-for="details"', false);
        $response->assertSee('View less details');
        $response->assertDontSee('trk-pod__caption-links', false);
        $response->assertDontSee('?download=1', false);
        $response->assertSee('id="trk-full-details" class="trk-full-details" data-trk-details-panel="details" hidden', false);
        $response->assertSee('phase3-view__delivered-info-image', false);
        $response->assertSee('Signed by');
        $response->assertSee('Jane Doe');

        // Guest gating: no private manage links and no sign-in note on the
        // FedEx-exact public detail page.
        $response->assertDontSee(route('portal.shipments.label', $shipment), false);
        $response->assertDontSee(route('portal.shipments.receipt', $shipment), false);
        $response->assertDontSee('Sign in with the e-mail address used for this shipment');

        // Public POD endpoint serves the file without auth.
        $pod = $this->get('/portal/track/pod/' . self::TRACKING . '/photo');
        $pod->assertOk();
        $this->assertSame('image/png', $pod->headers->get('Content-Type'));
    }

    public function test_owner_sees_manage_actions_on_the_result(): void
    {
        $owner = $this->owner();
        $shipment = $this->shipment($owner, ['status' => 'delivered', 'delivered_at' => now()]);
        TrackingNumber::create([
            'number' => self::TRACKING,
            'format' => '12',
            'status' => 'used',
            'shipment_id' => $shipment->id,
        ]);

        $response = $this->actingAs($owner)->get('/en-us/tracking.html?number=' . self::TRACKING);

        $response->assertOk();
        $response->assertSee('Report a missing package');
        $response->assertSee(route('portal.claims.create', ['tracking' => self::TRACKING]), false);
        $response->assertSee(route('portal.shipments.label', $shipment), false);
        $response->assertSee(route('portal.shipments.receipt', $shipment), false);
        $response->assertDontSee('Sign in with the e-mail address used for this shipment');
    }

    public function test_multi_number_search_renders_each_found_result_and_not_found_notices(): void
    {
        $owner = $this->owner();
        $this->shipment($owner);
        $second = '900000000002';
        $this->shipment($owner, ['tracking_number' => $second, 'status' => 'in_transit']);

        // Mixed: one found + one missing.
        $mixed = $this->get('/en-us/tracking.html?number=' . self::TRACKING . ',bad');
        $mixed->assertOk();
        $mixed->assertSee('trk-shell trk-state-results', false);
        $mixed->assertSee('On Hold');
        $mixed->assertSee('BAD');
        $mixed->assertSee('trk-result--empty', false);
        $mixed->assertDontSee('data-trk-notfound', false);

        // Both found.
        $both = $this->get('/en-us/tracking.html?number=' . self::TRACKING . ',' . $second);
        $both->assertOk();
        $this->assertSame(2, substr_count($both->getContent(), 'class="trk-result trk-result--'));
        $both->assertSee(self::TRACKING);
        $both->assertSee($second);
        $both->assertSee('trk-result-divider', false);
        $both->assertDontSee('trk-result--empty', false);
    }

    public function test_thirty_number_batch_is_capped_and_all_results_render(): void
    {
        $owner = $this->owner();
        $numbers = [];
        for ($i = 0; $i < 31; $i++) {
            $numbers[] = '90000000' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
        }
        foreach ($numbers as $number) {
            $this->shipment($owner, ['tracking_number' => $number, 'status' => 'in_transit']);
        }

        $response = $this->get('/en-us/tracking.html?number=' . implode(',', $numbers));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertSame(30, substr_count($html, 'class="trk-result trk-result--'));
        $this->assertSame(29, substr_count($html, 'trk-result-divider'));
        foreach (array_slice($numbers, 0, 30) as $number) {
            $this->assertStringContainsString($number, $html);
        }
        $this->assertStringNotContainsString($numbers[30], $html, 'The 31st number must be capped off.');
    }

    // ------------------------------------------------------------------
    // Invalidation compatibility
    // ------------------------------------------------------------------

    public function test_invalid_tracking_number_status_shows_not_found(): void
    {
        $owner = $this->owner();
        $shipment = $this->shipment($owner);
        TrackingNumber::create([
            'number' => self::TRACKING,
            'format' => '12',
            'status' => 'invalid',
            'shipment_id' => $shipment->id,
            'invalid_reason' => 'test invalidation',
            'invalidated_at' => now(),
        ]);

        $this->get('/en-us/tracking.html?number=' . self::TRACKING)
            ->assertOk()
            ->assertSee('<title>Tracking | FedEx</title>', false)
            ->assertSee('data-trk-notfound', false)
            ->assertSee("We can't find that tracking number. Please check with the shipper to make sure it's the correct one.", false)
            ->assertDontSee('phase3-view__hero', false);

        // POD endpoint treats it as not found too.
        $this->get('/portal/track/pod/' . self::TRACKING . '/photo')->assertNotFound();
    }

    public function test_invalidated_shipment_column_shows_not_found_and_blocks_pod(): void
    {
        if (! Schema::hasColumn('shipments', 'invalidated_at')) {
            $this->markTestSkipped('shipments.invalidated_at is added by the shipment-invalidation feature.');
        }

        Storage::fake('local');
        Storage::disk('local')->put('pods/test/photo.png', base64_decode(self::PNG));

        $owner = $this->owner();
        $shipment = $this->shipment($owner, [
            'status' => 'delivered',
            'delivered_at' => now(),
            'pod_photo_path' => 'pods/test/photo.png',
        ]);

        // Sanity: visible before invalidation.
        $this->get('/en-us/tracking.html?number=' . self::TRACKING)->assertOk()->assertSee('trk-detail-navbar', false);

        DB::table('shipments')->where('id', $shipment->id)->update([
            'invalidated_at' => now(),
            'invalidated_reason' => 'test invalidation',
        ]);

        $this->get('/en-us/tracking.html?number=' . self::TRACKING)
            ->assertOk()
            ->assertSee('<title>Tracking | FedEx</title>', false)
            ->assertSee('data-trk-notfound', false)
            ->assertSee("We can't find that tracking number. Please check with the shipper to make sure it's the correct one.", false)
            ->assertDontSee('phase3-view__hero', false);

        $this->get('/portal/track/pod/' . self::TRACKING . '/photo')->assertNotFound();
    }

    public function test_unparseable_lookup_gets_not_found_instead_of_landing(): void
    {
        $this->get('/en-us/tracking.html?number=---')
            ->assertOk()
            ->assertSee('<title>Tracking | FedEx</title>', false)
            ->assertSee('data-trk-notfound', false)
            ->assertDontSee('trk-landing__tabs', false);
    }

    public function test_landing_without_query_does_not_hit_not_found_or_lookup(): void
    {
        $response = $this->get('/en-us/tracking.html');

        $response->assertOk();
        $response->assertDontSee('data-trk-notfound', false);
        $response->assertSee('trk-landing__tabs', false);
    }

    // ------------------------------------------------------------------
    // Advanced Shipment Tracking mirror
    // ------------------------------------------------------------------

    public function test_advanced_tracking_page_is_the_scraped_fedex_page(): void
    {
        $response = $this->get('/en-us/tracking/advanced.html');

        $response->assertOk();
        $html = $response->getContent();
        $response->assertSee('<title>Advanced Shipment Tracking | FedEx</title>', false);
        $response->assertSee('Advanced Shipment Tracking');
        $response->assertDontSee('trk-shell', false);
        $response->assertDontSee('trk-landing__tabs', false);
        $response->assertDontSee('phase3-view__hero', false);

        // Localized assets: no external script/link fetches.
        $this->assertDoesNotMatchRegularExpression(
            '/<(?:script|link)\b[^>]*(?:src|href)="https?:\/\//i',
            $html,
            'The scraped advanced tracking page must not fetch external scripts/stylesheets.'
        );
    }
}
