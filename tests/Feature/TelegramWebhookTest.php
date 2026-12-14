<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PaymentCapture;
use App\Models\PendingAction;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Fixture-driven webhook tests: no real bot token/chat id is required, the
 * Telegram API is faked and the local DB (sqlite :memory:) is migrated.
 */
class TelegramWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'unit-test-webhook-secret-0123456789';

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
    }

    // ------------------------------------------------------------------
    // 1. Fail-closed webhook security
    // ------------------------------------------------------------------

    public function test_empty_webhook_secret_rejects_every_request_with_403(): void
    {
        $this->configureBot(['telegram_webhook_secret' => '']);

        $this->postJson('/api/telegram/webhook', $this->messageUpdate(1, '/status'))
            ->assertStatus(403)
            ->assertJson(['ok' => false]);

        $this->postUpdate($this->messageUpdate(2, '/status'), self::SECRET)
            ->assertStatus(403)
            ->assertJson(['ok' => false]);

        $this->assertDatabaseCount('telegram_updates', 0);
        Http::assertNothingSent();
    }

    public function test_wrong_secret_returns_403_and_does_not_process_the_update(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(11, '/status'), 'definitely-wrong')
            ->assertStatus(403)
            ->assertJson(['ok' => false]);

        $this->assertDatabaseCount('telegram_updates', 0);
        Http::assertNothingSent();
    }

    public function test_missing_update_id_returns_422(): void
    {
        $this->configureBot();

        $this->postUpdate(['message' => ['message_id' => 1, 'chat' => ['id' => (int) self::CHAT], 'text' => '/status']])
            ->assertStatus(422)
            ->assertJson(['ok' => false]);
    }

    public function test_unauthorized_chat_is_ignored_with_http_200_and_never_gets_a_reply(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(21, '/status', '999999999'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        Http::assertNothingSent();
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 21, 'handler' => 'ignored:unauthorized_chat']);
        $this->assertNotNull(DB::table('telegram_updates')->where('update_id', 21)->value('processed_at'));
    }

    public function test_authorized_chat_status_command_replies_via_telegram_api(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(31, '/status'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) ($request['text'] ?? ''), 'FedEx ops status'));

        $this->assertDatabaseHas('telegram_updates', ['update_id' => 31, 'handler' => 'command:status']);
    }

    public function test_unknown_command_gets_a_help_pointer(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(41, '/nonsense'))->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) ($request['text'] ?? ''), 'Unknown command'));
    }

    public function test_required_commands_are_all_routed_through_the_registry(): void
    {
        $this->configureBot();
        $commands = [
            '/start' => 'start',
            '/help' => 'help',
            '/status' => 'status',
            '/health' => 'health',
            '/pending' => 'pending',
            '/approve 999' => 'approve',
            '/reject 999 test reason' => 'reject',
            '/locations' => 'locations',
            '/claims' => 'claims',
            '/staff' => 'staff',
            '/reply 1 hello' => 'reply',
            '/broadcast ops notice' => 'broadcast',
            '/test' => 'test',
        ];

        $updateId = 1000;
        foreach ($commands as $text => $handler) {
            $this->postUpdate($this->messageUpdate($updateId, $text))->assertOk()->assertJson(['ok' => true]);
            $this->assertDatabaseHas('telegram_updates', [
                'update_id' => $updateId,
                'handler' => 'command:' . $handler,
            ]);
            $updateId++;
        }
    }

    // ------------------------------------------------------------------
    // 2. Idempotency (update_id dedupe)
    // ------------------------------------------------------------------

    public function test_duplicate_update_id_is_processed_only_once(): void
    {
        $this->configureBot();
        $update = $this->messageUpdate(51, '/status');

        $this->postUpdate($update)->assertOk();
        $this->postUpdate($update)->assertOk()->assertJson(['duplicate' => true]);

        $sends = collect(Http::recorded())->filter(
            fn ($pair) => str_contains($pair[0]->url(), 'sendMessage')
        );
        $this->assertCount(1, $sends, 'duplicate webhook delivery must not send a second reply');
        $this->assertDatabaseCount('telegram_updates', 1);
        $this->assertNotNull(DB::table('telegram_updates')->where('update_id', 51)->value('processed_at'));
    }

    // ------------------------------------------------------------------
    // 3. Pending approvals: exactly-once execution
    // ------------------------------------------------------------------

    public function test_pending_action_callback_executes_exactly_once(): void
    {
        $this->configureBot();
        $pending = PendingAction::create([
            'chat_id' => self::CHAT,
            'action' => 'feature_toggle',
            'subject_type' => Setting::class,
            'subject_id' => null,
            'payload' => ['key' => 'sms_enabled', 'value' => true],
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        $this->postUpdate($this->callbackUpdate(61, 'pa:approve:' . $pending->id))->assertOk();

        $pending->refresh();
        $this->assertSame('done', $pending->status);
        $this->assertNotNull($pending->executed_at);
        $this->assertSame('@ops_admin', $pending->executed_by);
        $this->assertSame('1', Setting::getValue('sms_enabled'));
        $executedAt = $pending->executed_at;

        // A new delivery (new update_id) for the same action must not execute again.
        $this->postUpdate($this->callbackUpdate(62, 'pa:approve:' . $pending->id))->assertOk();

        $pending->refresh();
        $this->assertSame('done', $pending->status);
        $this->assertEquals($executedAt, $pending->executed_at);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'answerCallbackQuery')
            && str_contains((string) ($request['text'] ?? ''), 'no longer pending'));
        $this->assertDatabaseCount('pending_actions', 1);
    }

    public function test_payment_capture_approval_marks_payment_charged_exactly_once(): void
    {
        $this->configureBot();
        $payment = PaymentCapture::create([
            'amount' => '42.50',
            'currency' => 'USD',
            'brand' => 'Visa',
            'last4' => '4242',
            'status' => 'pending_manual',
        ]);
        $pending = PendingAction::create([
            'chat_id' => self::CHAT,
            'action' => 'payment_capture_approve',
            'subject_type' => PaymentCapture::class,
            'subject_id' => $payment->id,
            'payload' => ['payment_id' => $payment->id],
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        $this->postUpdate($this->callbackUpdate(71, 'pa:approve:' . $pending->id))->assertOk();

        $payment->refresh();
        $this->assertSame('charged', $payment->status);
        $this->assertNotNull($payment->processed_at);
        $this->assertSame('done', $pending->fresh()->status);

        // Replay with a fresh update_id: refused, no second state transition.
        $this->postUpdate($this->callbackUpdate(72, 'pa:approve:' . $pending->id))->assertOk();
        $this->assertSame('charged', $payment->fresh()->status);
        $this->assertSame('done', $pending->fresh()->status);
        $this->assertDatabaseCount('pending_actions', 1);
    }

    public function test_callback_from_unauthorized_chat_is_ignored_and_not_executed(): void
    {
        $this->configureBot();
        $pending = PendingAction::create([
            'chat_id' => self::CHAT,
            'action' => 'feature_toggle',
            'payload' => ['key' => 'guest_shipping', 'value' => true],
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        $update = $this->callbackUpdate(81, 'pa:approve:' . $pending->id, '999999999');

        $this->postUpdate($update)->assertOk()->assertJson(['ok' => true]);

        $this->assertSame('pending', $pending->fresh()->status);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'answerCallbackQuery')
            && str_contains((string) ($request['text'] ?? ''), 'Not authorized'));
    }

    public function test_approve_command_executes_pending_action(): void
    {
        $this->configureBot();
        $pending = PendingAction::create([
            'chat_id' => self::CHAT,
            'action' => 'feature_toggle',
            'payload' => ['key' => 'maintenance_mode', 'value' => true],
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        $this->postUpdate($this->messageUpdate(91, '/approve ' . $pending->id))->assertOk();

        $this->assertSame('done', $pending->fresh()->status);
        $this->assertSame('1', Setting::getValue('maintenance_mode'));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function configureBot(array $overrides = []): void
    {
        $values = array_merge([
            'telegram_enabled' => '1',
            'telegram_bot_token' => self::TOKEN,
            'telegram_chat_id' => self::CHAT,
            'telegram_webhook_secret' => self::SECRET,
            'telegram_activity_notifications' => '0',
        ], $overrides);
        foreach ($values as $key => $value) {
            Setting::setValue($key, (string) $value, $key === 'telegram_enabled' ? 'bool' : 'string', 'telegram');
        }
        Setting::flushCache();
    }

    private function postUpdate(array $update, ?string $secret = self::SECRET)
    {
        $headers = ['X-Telegram-Bot-Api-Secret-Token' => (string) $secret];

        return $this->withHeaders($headers)->postJson('/api/telegram/webhook', $update);
    }

    private function messageUpdate(int $updateId, string $text, string $chatId = self::CHAT): array
    {
        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => $updateId,
                'date' => time(),
                'chat' => ['id' => (int) $chatId, 'type' => 'private'],
                'from' => ['id' => 555, 'is_bot' => false, 'first_name' => 'Ops', 'username' => 'ops_admin'],
                'text' => $text,
            ],
        ];
    }

    private function callbackUpdate(int $updateId, string $data, string $chatId = self::CHAT): array
    {
        return [
            'update_id' => $updateId,
            'callback_query' => [
                'id' => 'cb-' . $updateId,
                'from' => ['id' => 555, 'is_bot' => false, 'first_name' => 'Ops', 'username' => 'ops_admin'],
                'data' => $data,
                'message' => [
                    'message_id' => 500 + $updateId,
                    'chat' => ['id' => (int) $chatId, 'type' => 'private'],
                ],
            ],
        ];
    }
}
