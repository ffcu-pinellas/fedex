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

    public function test_unknown_command_gets_a_friendly_suggestion_and_tip(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(41, '/nonsense'))->assertOk();

        $reply = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString("I don't know /nonsense", $reply);
        $this->assertStringContainsString('/help', $reply);
        $this->assertStringContainsString('/status', $reply);
        $this->assertStringContainsString('/pending', $reply);
        $this->assertStringContainsString('/shipment 281397569145', $reply);
        $this->assertStringContainsString('Tip:', $reply);
        $this->assertStringNotContainsString('Unknown command', $reply);
        $this->assertLessThan(4096, mb_strlen($reply));
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 41, 'handler' => 'message:unknown_command']);
    }

    public function test_mistyped_command_suggests_the_closest_command(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(42, '/shipmnet'))->assertOk();

        $reply = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('Did you mean /shipment', $reply);
        $this->assertStringContainsString('/help', $reply);
        $this->assertStringContainsString('Tip:', $reply);
    }

    public function test_malformed_slash_text_gets_a_friendly_hint(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(43, '/shipment!'))->assertOk();

        $reply = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString("That doesn't look like a command I know", $reply);
        $this->assertStringContainsString('Did you mean /shipment', $reply);
        $this->assertStringContainsString('Tip:', $reply);
    }

    // ------------------------------------------------------------------
    // 1b. Usability: /help, /start, tips and usage lines
    // ------------------------------------------------------------------

    public function test_help_lists_every_group_with_examples_and_fits_one_message(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(44, '/help'))->assertOk();

        $texts = $this->sentTexts();
        $this->assertCount(1, $texts, '/help must fit in a single Telegram message');
        $help = $texts[0];

        foreach (['Quick checks', 'Approvals', 'Claims', 'Shipments', 'People', 'Payments & staff', 'Locations', 'Ops', 'Tips'] as $group) {
            $this->assertStringContainsString($group, $help, "missing help group: {$group}");
        }
        foreach ([
            '/status', '/health', '/stats', '/pool',
            '/pending', '/approve', '/reject',
            '/claims', '/claim CL-', '/approveclaim', '/rejectclaim',
            '/newshipment', '/shipments', '/shipment', '/track', '/search', '/cancel',
            '/users', '/suspend', '/activate', '/deleteuser',
            '/payments', '/staff',
            '/locations', '/addlocation', '/modellocation', '/dellocation',
            '/backup', '/broadcast', '/reply', '/toggle', '/setup', '/test',
            '/menu', '/ops', '/delivery',
        ] as $command) {
            $this->assertStringContainsString($command, $help, "missing help command: {$command}");
        }
        foreach ([
            'Example: /status',
            'Example: /pending',
            'Example: /claims',
            'Example: /shipment 281397569145',
            'Example: /users name@example.com',
            'Example: /staff',
            'Example: /locations',
            'Example: /setup',
            'Example: /menu',
            'Example: /delivery',
            'Tap ✅ Approve or ❌ Reject on the card',
            'reply "approve" / "reject"',
            'Tip: send /cancel at any time to stop',
            'send "approve 12"',
        ] as $needle) {
            $this->assertStringContainsString($needle, $help, "missing help guidance: {$needle}");
        }
        foreach (['COMMANDS', 'PendingAction', 'pending_actions', 'registry', 'endpoint', 'cmdHelp', 'cmdStart', 'callback_data'] as $internal) {
            $this->assertStringNotContainsString($internal, $help, "help leaks internals: {$internal}");
        }
        $this->assertLessThan(3800, mb_strlen($help));
        $this->assertLessThan(4096, mb_strlen($help));
    }

    public function test_start_welcome_lists_useful_commands_and_points_to_help(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(45, '/start'))->assertOk();

        $texts = $this->sentTexts();
        $this->assertCount(1, $texts, '/start should be one concise message, not the whole help');
        $welcome = $texts[0];

        $this->assertStringContainsString('👋', $welcome);
        $this->assertStringContainsString('welcome to the FedEx operations bot', $welcome);
        foreach (['/pending', '/status', '/newshipment', '/shipment', '/help'] as $needle) {
            $this->assertStringContainsString($needle, $welcome);
        }
        $this->assertStringContainsString('/help anytime', $welcome);
        $this->assertStringNotContainsString('Quick checks', $welcome);
        foreach (['COMMANDS', 'PendingAction', 'pending_actions', 'registry', 'endpoint', 'cmdStart', 'cmdHelp'] as $internal) {
            $this->assertStringNotContainsString($internal, $welcome, "welcome leaks internals: {$internal}");
        }
        $this->assertLessThan(4096, mb_strlen($welcome));
    }

    public function test_status_reply_includes_the_help_tip(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(46, '/status'))->assertOk();

        $reply = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('FedEx ops status', $reply);
        $this->assertStringContainsString('Tip: send /help to see everything I can do.', $reply);
        $this->assertLessThan(4096, mb_strlen($reply));
    }

    public function test_pending_reply_includes_the_approve_reject_tip_and_cards(): void
    {
        $this->configureBot();
        PendingAction::create([
            'chat_id' => self::CHAT,
            'action' => 'feature_toggle',
            'subject_type' => Setting::class,
            'subject_id' => null,
            'payload' => ['key' => 'guest_shipping', 'value' => true, 'requested_by' => '@ops_admin'],
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        $this->postUpdate($this->messageUpdate(47, '/pending'))->assertOk();

        $texts = $this->sentTexts();
        $summary = $texts[0] ?? '';
        $this->assertStringContainsString('Pending approvals:', $summary);
        $this->assertStringContainsString('Turn a feature on or off', $summary);
        $this->assertStringContainsString("Tip: Tap ✅ Approve or ❌ Reject on a card, or reply 'approve <id>'.", $summary);
        // The approval card is human-readable and carries the buttons.
        $this->assertStringContainsString('Approval #', $texts[1] ?? '');
        $this->assertStringContainsString('Feature: guest shipping', $texts[1] ?? '');
        $this->assertStringNotContainsString('feature_toggle', $summary . ($texts[1] ?? ''));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains(json_encode($request['reply_markup'] ?? []), 'pa:approve:'));
    }

    public function test_missing_argument_commands_show_usage_with_an_example(): void
    {
        $this->configureBot();

        $expected = [
            '/shipment' => 'Usage: /shipment 281397569145',
            '/track' => 'Usage: /track 281397569145',
            '/search' => 'Usage: /search Memphis',
            '/approve' => 'Usage: /approve 12',
            '/reject' => 'Usage: /reject 12',
            '/users' => 'Usage: /users name@example.com',
            '/suspend' => 'Usage: /suspend name@example.com',
            '/activate' => 'Usage: /activate name@example.com',
            '/deleteuser' => 'Usage: /deleteuser name@example.com',
            '/claim' => 'Usage: /claim CL-12',
            '/approveclaim' => 'Usage: /approveclaim CL-12',
            '/rejectclaim' => 'Usage: /rejectclaim CL-12',
            '/reply' => 'Usage: /reply 42',
            '/broadcast' => 'Usage: /broadcast Office closes at 5pm today.',
            '/addlocation' => 'Usage: /addlocation MEM | Memphis Hub | 1 FedEx Pkwy | Memphis | TN | 38120',
            '/modellocation' => 'Usage: /modellocation MEM | Memphis Hub | 1 FedEx Pkwy | Memphis | TN | 38120',
            '/dellocation' => 'Usage: /dellocation MEM',
            '/toggle' => 'Usage: /toggle guest_shipping on',
        ];

        $updateId = 200;
        $seen = 0;
        foreach ($expected as $command => $usage) {
            $this->postUpdate($this->messageUpdate($updateId, $command))->assertOk();
            $texts = $this->sentTexts();
            $reply = $texts[$seen] ?? '';
            $seen = count($texts);
            $this->assertStringContainsString($usage, $reply, "missing usage for {$command}");
            $this->assertLessThan(4096, mb_strlen($reply), "usage reply for {$command} is too long");
            $updateId++;
        }
    }

    public function test_newshipment_start_includes_the_cancel_tip(): void
    {
        $this->configureBot();
        $staff = \App\Models\User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->assertTrue($staff->is_active);

        $this->postUpdate($this->messageUpdate(300, '/newshipment'))->assertOk();

        $reply = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('step 1/7', $reply);
        $this->assertStringContainsString('Tip: send /cancel at any time to stop.', $reply);
    }

    public function test_toggle_prompt_uses_plain_language_and_a_button_tip(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(301, '/toggle guest_shipping on'))->assertOk();

        $pending = PendingAction::first();
        $this->assertNotNull($pending, 'toggle should queue an approval');
        $this->assertSame('feature_toggle', $pending->action);

        $prompt = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('Turn guest shipping ON?', $prompt);
        $this->assertStringContainsString('Tap ✅ Approve or ❌ Reject below', $prompt);
        $this->assertStringNotContainsString('guest_shipping =', $prompt);
        $this->assertStringContainsString("Approval requested (#{$pending->id})", $this->sentTexts()[1] ?? '');
    }

    public function test_plain_approve_and_reject_messages_execute_actions(): void
    {
        $this->configureBot();
        $first = PendingAction::create([
            'chat_id' => self::CHAT,
            'action' => 'feature_toggle',
            'payload' => ['key' => 'sms_enabled', 'value' => true],
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);
        $second = PendingAction::create([
            'chat_id' => self::CHAT,
            'action' => 'feature_toggle',
            'payload' => ['key' => 'pod_enabled', 'value' => true],
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        $this->postUpdate($this->messageUpdate(302, 'approve ' . $first->id))->assertOk();
        $this->assertSame('done', $first->fresh()->status);
        $this->assertSame('1', Setting::getValue('sms_enabled'));
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 302, 'handler' => 'message:plain_approval']);

        $this->postUpdate($this->messageUpdate(303, 'reject ' . $second->id . ' not needed today'))->assertOk();
        $second->refresh();
        $this->assertSame('rejected', $second->status);
        $this->assertSame('not needed today', $second->rejection_reason);
        $this->assertNotSame('1', Setting::getValue('pod_enabled'));

        $this->assertStringContainsString('is now ON', $this->sentTexts()[0] ?? '');
        $this->assertStringNotContainsString('sms_enabled', $this->sentTexts()[0] ?? '');
    }

    public function test_bare_approve_word_gets_a_hint_instead_of_silence(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(304, 'approve'))->assertOk();

        $reply = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('/pending', $reply);
        $this->assertStringContainsString('/approve 12', $reply);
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

    /** @return string[] every sendMessage text recorded by the fake Telegram API, in order */
    private function sentTexts(): array
    {
        return collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'sendMessage'))
            ->map(fn ($pair) => (string) ($pair[0]['text'] ?? ''))
            ->values()
            ->all();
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
