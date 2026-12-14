<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\ActivityNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Activity notification pipeline: envelope contents, settings gates, sensitive
 * data filtering, HTML→plain-text fallback, test helper. Telegram + GeoIP HTTP
 * are faked, so no real token/chat id is needed.
 */
class TelegramActivityNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const CHAT = '123456789';

    private const TOKEN = '123456789:AAFakeTokenForTestsOnly0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
            'services.geoip.url' => 'https://ipwho.is/',
        ]);
        Setting::query()->delete();
        Setting::flushCache();

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1001]], 200),
            'ipwho.is/*' => Http::response([
                'success' => true,
                'city' => 'Austin',
                'region' => 'Texas',
                'country' => 'United States',
            ], 200),
        ]);

        // Bind a request so AuditLog::record() sees an IP/URL/user-agent.
        $request = Request::create('http://localhost/portal/shipments', 'POST');
        $request->server->set('REMOTE_ADDR', '8.8.8.8');
        $request->headers->set('User-Agent', 'FedexTestAgent/1.0');
        $this->app->instance('request', $request);
    }

    public function test_notification_is_a_no_op_when_token_or_chat_is_not_configured(): void
    {
        AuditLog::record('portal.probe_action', null, ['note' => 'unconfigured']);

        Http::assertNothingSent();
        $log = AuditLog::where('action', 'portal.probe_action')->first();
        $this->assertNotNull($log, 'audit row should still be written');
        $this->assertSame(['note' => 'unconfigured'], $log->detailsArray());
        $this->assertIsString($log->details, 'details column stays JSON text for the admin audit view');
    }

    public function test_activity_toggle_off_suppresses_notifications(): void
    {
        $this->configureBot(['telegram_activity_notifications' => '0']);

        AuditLog::record('portal.probe_action', null, ['note' => 'toggle off']);

        Http::assertNothingSent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'portal.probe_action']);
    }

    public function test_envelope_contains_actor_ip_geo_url_and_no_secrets(): void
    {
        $this->configureBot(['telegram_activity_notifications' => '1']);

        AuditLog::record('shipment.created_by_user', null, [
            'tracking_number' => 'FDX123456789',
            'password' => 'super-secret',
            'api_token' => self::TOKEN,
            'amount' => '42.50',
        ]);

        Http::assertSent(function ($request) {
            $text = (string) ($request['text'] ?? '');
            if (!str_contains($request->url(), 'sendMessage') || !str_contains($text, 'New activity')) {
                return false;
            }
            $this->assertStringContainsString('New activity', $text);
            $this->assertStringContainsString('What happened:</b>', $text);
            $this->assertStringContainsString('Shipment created by a customer', $text);
            $this->assertStringNotContainsString('shipment.created_by_user', $text, 'action codes must be humanized');
            $this->assertStringContainsString('Who:</b>', $text);
            $this->assertStringContainsString('Where:</b> 8.8.8.8', $text);
            $this->assertStringContainsString('Austin, Texas, United States', $text);
            $this->assertStringContainsString('Page:</b> http://localhost/portal/shipments', $text);
            $this->assertStringContainsString('Device:</b> FedexTestAgent/1.0', $text);
            $this->assertStringContainsString('When:</b>', $text);
            $this->assertStringContainsString('Tracking number: FDX123456789', $text);
            $this->assertStringContainsString('Amount: 42.50', $text);
            $this->assertStringNotContainsString('tracking_number:', $text, 'detail keys must be humanized');
            $this->assertStringNotContainsString('super-secret', $text);
            $this->assertStringNotContainsString('api_token', $text);
            $this->assertSame('HTML', $request['parse_mode'] ?? null);

            return true;
        });
    }

    public function test_telegram_markup_rejection_is_retried_as_plain_text(): void
    {
        $this->configureBot(['telegram_activity_notifications' => '1']);
        // Fresh HTTP factory so the first fake (successful HTML) does not win.
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake([
            'ipwho.is/*' => Http::response([
                'success' => true,
                'city' => 'Austin',
                'region' => 'Texas',
                'country' => 'United States',
            ], 200),
            'api.telegram.org/*' => Http::sequence()
                ->push(['ok' => false, 'description' => "Bad Request: can't parse entities: Unexpected end tag"], 400)
                ->push(['ok' => true, 'result' => ['message_id' => 9001]], 200),
        ]);

        AuditLog::record('portal.probe_action', null, ['note' => 'retry me']);

        $requests = collect(Http::recorded())
            ->map(fn ($pair) => $pair[0])
            ->filter(fn ($request) => str_contains($request->url(), 'sendMessage'))
            ->values();
        $this->assertCount(2, $requests, 'expected HTML attempt + plain-text retry');
        $this->assertSame('HTML', $requests[0]['parse_mode'] ?? null);
        $this->assertArrayNotHasKey('parse_mode', $requests[1]->data());
        $plain = (string) $requests[1]['text'];
        $this->assertStringNotContainsString('<b>', $plain);
        $this->assertStringContainsString('New activity', $plain);
        $this->assertStringContainsString('What happened: Portal probe action', $plain);
        $this->assertStringNotContainsString('portal.probe_action', $plain);
        $this->assertStringContainsString('Where: 8.8.8.8', $plain);
        $this->assertStringContainsString('Austin, Texas, United States', $plain);
    }

    public function test_send_test_helper_posts_an_envelope(): void
    {
        $this->configureBot(['telegram_activity_notifications' => '0']);

        $ok = app(ActivityNotifier::class)->sendTest(self::CHAT);

        $this->assertTrue($ok);
        Http::assertSent(function ($request) {
            $text = (string) ($request['text'] ?? '');
            if (!str_contains($request->url(), 'sendMessage')) {
                return false;
            }
            $this->assertStringContainsString('New activity', $text);
            $this->assertStringContainsString('Admin test alert', $text);
            $this->assertStringContainsString('Source: Admin settings test message', $text);

            return true;
        });
    }

    public function test_build_envelope_exposes_structured_fields(): void
    {
        $this->configureBot(['telegram_activity_notifications' => '1']);

        $envelope = app(ActivityNotifier::class)->buildEnvelope(
            'portal.probe_action',
            ['name' => 'Jane Ops', 'email' => 'jane@example.test', 'role' => 'admin'],
            ['tracking_number' => 'FDX1', 'card_number' => '4242424242424242'],
            null,
            '8.8.8.8'
        );

        $this->assertSame('portal.probe_action', $envelope['action']);
        $this->assertSame('8.8.8.8', $envelope['ip']);
        $this->assertSame('Austin, Texas, United States', $envelope['geo']);
        $this->assertSame('Jane Ops', $envelope['actor']['name']);
        $this->assertSame('FDX1', $envelope['details']['tracking_number']);
        $this->assertArrayNotHasKey('card_number', $envelope['details']);
        $this->assertArrayHasKey('timestamp', $envelope);
        $this->assertArrayHasKey('url', $envelope);
    }

    private function configureBot(array $overrides = []): void
    {
        $values = array_merge([
            'telegram_enabled' => '1',
            'telegram_bot_token' => self::TOKEN,
            'telegram_chat_id' => self::CHAT,
            'telegram_webhook_secret' => 'activity-test-secret',
            'telegram_activity_notifications' => '1',
        ], $overrides);
        foreach ($values as $key => $value) {
            Setting::setValue($key, (string) $value, $key === 'telegram_enabled' ? 'bool' : 'string', 'telegram');
        }
        Setting::flushCache();
    }
}
