<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Telegram ops alert for every public tracking lookup (guest or signed in).
 *
 * The alert is sent directly through TelegramService (NOT ActivityNotifier):
 *   "🔎 Tracking lookup" / Who / Tracking number(s) / Result / IP + location /
 *   Page URL / When (local + ISO).
 *
 * Covers: found, not found, partial multi-number, reference alias, guest vs
 * signed-in identity, IP + geo location, no alert on a plain landing page,
 * `telegram_notify_tracking` default + off switch, and failure isolation.
 */
class TrackingLookupAlertTest extends TestCase
{
    use RefreshDatabase;

    private const TRACKING = '281397569145';

    private const GEO = ['success' => true, 'city' => 'Dallas', 'region' => 'Texas', 'country' => 'United States'];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
        ]);
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::setValue('public_tracking_enabled', '1', 'bool', 'features');
        Setting::setValue('tracking_subscriptions_enabled', '1', 'bool', 'features');
        // Direct alert only: ActivityNotifier's "every activity" toggle is off,
        // so a delivered alert proves it came from the tracking lookup path.
        Setting::setValue('telegram_activity_notifications', '0', 'bool', 'telegram');
        Setting::setValue('telegram_enabled', '1', 'bool', 'telegram');
        Setting::setValue('telegram_bot_token', '123456:TEST-token', 'secret', 'telegram');
        Setting::setValue('telegram_chat_id', '12345', 'string', 'telegram');
        Setting::flushCache();

        $this->fakeHttp();
    }

    private function fakeHttp(int $telegramStatus = 200): void
    {
        Http::fake([
            'https://ipwho.is/*' => Http::response(self::GEO, 200),
            'api.telegram.org/*' => $telegramStatus === 200
                ? Http::response(['ok' => true, 'result' => ['message_id' => 77]], 200)
                : Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], $telegramStatus),
        ]);
    }

    private function owner(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'user',
            'is_active' => true,
            'name' => 'Olivia Owner',
            'email' => 'olivia@example.test',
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
        ], $overrides));
    }

    /** Return the text bodies of every Telegram sendMessage request. */
    private function telegramTexts(): array
    {
        $texts = [];
        Http::assertSent(function ($request) use (&$texts) {
            if (str_contains($request->url(), 'api.telegram.org')) {
                $texts[] = (string) ($request->data()['text'] ?? '');
            }

            return true;
        });

        return $texts;
    }

    private function telegramRequestCount(): int
    {
        return count($this->telegramTexts());
    }

    // ------------------------------------------------------------------

    public function test_guest_found_lookup_sends_direct_ops_alert_with_ip_location_and_timing(): void
    {
        $this->shipment($this->owner());

        $response = $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8'])
            ->get('/en-us/tracking.html?number=' . self::TRACKING);

        $response->assertOk();
        $response->assertSee('phase3-view__hero', false);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'api.telegram.org')) {
                return false;
            }
            $data = $request->data();
            $text = (string) ($data['text'] ?? '');

            return ($data['chat_id'] ?? null) === '12345'
                && str_contains($text, '🔎 Tracking lookup')
                && str_contains($text, 'Who: Guest')
                && str_contains($text, 'Tracking number(s): ' . self::TRACKING)
                && str_contains($text, 'Result: Found — On Hold')
                && str_contains($text, 'IP + location: 8.8.8.8 — Dallas, Texas, United States')
                && str_contains($text, 'Page URL: http://localhost/en-us/tracking.html?number=' . self::TRACKING)
                && preg_match('/When: \d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} [A-Z]+ \(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})\)/', $text) === 1;
        });

        // One alert for this request; geo lookup used the resolved IP.
        $this->assertSame(1, $this->telegramRequestCount());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'https://ipwho.is/8.8.8.8'));
    }

    public function test_signed_in_lookup_reports_name_email_and_delivered_status(): void
    {
        $owner = $this->owner();
        $this->shipment($owner, ['status' => 'delivered', 'delivered_at' => now()]);

        $response = $this->actingAs($owner)->get('/portal/track?number=' . self::TRACKING);

        $response->assertOk();

        $texts = $this->telegramTexts();
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('Who: Olivia Owner <olivia@example.test>', $texts[0]);
        $this->assertStringContainsString('Result: Found — Delivered', $texts[0]);
        $this->assertStringContainsString('Page URL: http://localhost/portal/track?number=' . self::TRACKING, $texts[0]);
    }

    public function test_not_found_lookup_sends_not_found_alert(): void
    {
        $response = $this->get('/en-us/tracking.html?number=bad');

        $response->assertOk();
        $response->assertSee('data-trk-notfound', false);

        $texts = $this->telegramTexts();
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('Tracking number(s): BAD', $texts[0]);
        $this->assertStringContainsString('Result: Not found', $texts[0]);
    }

    public function test_partial_multi_number_lookup_lists_found_and_not_found_per_number(): void
    {
        $this->shipment($this->owner());

        $response = $this->get('/en-us/tracking.html?number=' . self::TRACKING . ',bad');

        $response->assertOk();

        $texts = $this->telegramTexts();
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('Tracking number(s): ' . self::TRACKING . ', BAD', $texts[0]);
        $this->assertStringContainsString('Result: Found — ' . self::TRACKING . ': On Hold; BAD: Not found', $texts[0]);
    }

    public function test_reference_alias_counts_as_an_attempted_lookup(): void
    {
        $response = $this->get('/en-us/tracking.html?reference=PO-123');

        $response->assertOk();

        $texts = $this->telegramTexts();
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('Tracking number(s): PO123', $texts[0]);
        $this->assertStringContainsString('Result: Not found', $texts[0]);
    }

    public function test_plain_landing_page_sends_no_alert(): void
    {
        $response = $this->get('/en-us/tracking.html');

        $response->assertOk();
        Http::assertNothingSent();
    }

    public function test_alert_setting_is_on_by_default_and_can_be_turned_off(): void
    {
        // Migration/FeaturesSeeder insert the default row as "on".
        $this->assertSame('1', (string) Setting::getValue('telegram_notify_tracking'));

        // Even when the row is missing, the code default keeps alerts on.
        DB::table('settings')->where('key', 'telegram_notify_tracking')->delete();
        Setting::flushCache();
        $this->get('/en-us/tracking.html?number=bad')->assertOk();
        $this->assertSame(1, $this->telegramRequestCount());

        // Admin turns it off: no alert, and no geo lookup either.
        Setting::setValue('telegram_notify_tracking', '0', 'bool', 'telegram');
        Setting::flushCache();
        $this->fakeHttp();
        $this->get('/en-us/tracking.html?number=bad')->assertOk();
        Http::assertNothingSent();
    }

    public function test_telegram_failure_never_breaks_the_tracking_page(): void
    {
        $this->fakeHttp(500);
        $this->shipment($this->owner());

        $response = $this->get('/en-us/tracking.html?number=' . self::TRACKING);

        $response->assertOk();
        $response->assertSee('phase3-view__hero', false);
        $response->assertSee('On Hold');
        // The alert was attempted (and failed) without affecting the page.
        $this->assertSame(1, $this->telegramRequestCount());
    }

    public function test_lookup_alerts_use_telegram_service_not_activity_notifier(): void
    {
        $this->shipment($this->owner());
        Setting::setValue('telegram_notify_tracking', '1', 'bool', 'telegram');
        Setting::flushCache();

        $this->get('/en-us/tracking.html?number=' . self::TRACKING)->assertOk();

        $texts = $this->telegramTexts();
        $this->assertCount(1, $texts);
        // ActivityNotifier envelopes ("Activity", "Action", etc.) never appear.
        $this->assertStringStartsWith('🔎 Tracking lookup', $texts[0]);
        $this->assertStringNotContainsString('Activity:', $texts[0]);
        $this->assertStringNotContainsString('Action:', $texts[0]);
    }
}
