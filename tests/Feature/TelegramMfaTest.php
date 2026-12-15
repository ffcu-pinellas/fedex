<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Telegram reply-based MFA management: /mfa cards + buttons, global
 * suspend/resume, and the reply-to-set-PIN prompt (PIN never echoed/logged).
 */
class TelegramMfaTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'unit-test-webhook-secret-0123456789';

    private const CHAT = '123456789';

    private const TOKEN = '123456789:AAFakeTokenForTestsOnly0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        Setting::query()->delete();
        Setting::flushCache();
        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1001]], 200),
        ]);
        $this->configureBot();
    }

    public function test_mfa_command_shows_user_card_with_action_buttons(): void
    {
        $user = $this->makeUser(['email' => 'pin.user@example.test']);

        $this->postUpdate($this->messageUpdate(2001, '/mfa pin.user@example.test'))->assertOk();

        $callbacks = $this->inlineCallbacksFromLastSend();
        $this->assertContains('mfa:pin:' . $user->id, $callbacks);
        $this->assertContains('mfa:req:' . $user->id, $callbacks);
        $this->assertContains('mfa:exempt:' . $user->id, $callbacks);
        $this->assertContains('mfa:susp:' . $user->id, $callbacks);
        $this->assertStringContainsString('Sign-in security (MFA)', $this->lastSentText());
        $this->assertStringContainsString('PIN: not set', $this->lastSentText());
    }

    public function test_mfa_buttons_require_exempt_suspend_and_resume(): void
    {
        $user = $this->makeUser(['email' => 'buttons.user@example.test']);

        $this->postUpdate($this->callbackUpdate(2011, 'mfa:req:' . $user->id))->assertOk();
        $this->assertSame('required', $user->refresh()->mfa_enforcement);

        $this->postUpdate($this->callbackUpdate(2012, 'mfa:susp:' . $user->id))->assertOk();
        $user->refresh();
        $this->assertTrue($user->isMfaSuspended());
        $this->assertTrue($user->mfa_suspended_until->isFuture());

        $this->postUpdate($this->callbackUpdate(2013, 'mfa:resume:' . $user->id))->assertOk();
        $this->assertNull($user->refresh()->mfa_suspended_until);

        $this->postUpdate($this->callbackUpdate(2014, 'mfa:exempt:' . $user->id))->assertOk();
        $this->assertSame('exempt', $user->refresh()->mfa_enforcement);

        $this->postUpdate($this->callbackUpdate(2015, 'mfa:inherit:' . $user->id))->assertOk();
        $this->assertNull($user->refresh()->mfa_enforcement);
    }

    public function test_mfa_global_suspend_and_resume_commands(): void
    {
        $this->postUpdate($this->messageUpdate(2021, '/mfa global off 24'))->assertOk();
        $until = Setting::getValue('mfa_suspended_until', '');
        $this->assertNotSame('', $until);
        $this->assertTrue(\Illuminate\Support\Carbon::parse($until)->isFuture());
        $this->assertStringContainsString('OFF for everyone', $this->sentTextsJoined());

        $this->postUpdate($this->messageUpdate(2022, '/mfa global on'))->assertOk();
        $this->assertSame('', (string) Setting::getValue('mfa_suspended_until', ''));

        // Button equivalents.
        $this->postUpdate($this->callbackUpdate(2023, 'mfa:gsusp'))->assertOk();
        $this->assertNotSame('', (string) Setting::getValue('mfa_suspended_until', ''));
        $this->postUpdate($this->callbackUpdate(2024, 'mfa:gresume'))->assertOk();
        $this->assertSame('', (string) Setting::getValue('mfa_suspended_until', ''));
    }

    public function test_setpin_reply_prompt_sets_hashed_pin_without_leaking_it(): void
    {
        $user = $this->makeUser(['email' => 'target.user@example.test']);

        // Button starts the prompt.
        $this->postUpdate($this->callbackUpdate(2031, 'mfa:pin:' . $user->id))->assertOk();
        $this->assertStringContainsString('Reply to this message with the new PIN', $this->sentTextsJoined());

        // The admin replies with the PIN as a plain message.
        $this->postUpdate($this->messageUpdate(2032, '4271'))->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('4271', (string) $user->pin_hash));
        $this->assertContains('pin', $user->mfaMethods());

        // The PIN itself never appears in anything the bot sent or logged.
        $this->assertStringNotContainsString('4271', $this->sentTextsJoined());
        $this->assertSame(0, AuditLog::query()->where('details', 'like', '%4271%')->count());

        // Best-effort deletion of the typed PIN message was attempted.
        $deletes = collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'deleteMessage'))
            ->count();
        $this->assertSame(1, $deletes);
    }

    public function test_setpin_prompt_rejects_bad_format_and_cancel_clears_it(): void
    {
        $user = $this->makeUser(['email' => 'badpin.user@example.test']);

        $this->postUpdate($this->messageUpdate(2041, '/setpin badpin.user@example.test'))->assertOk();
        $this->assertStringContainsString('Reply to this message with the new PIN', $this->sentTextsJoined());

        $this->postUpdate($this->messageUpdate(2042, '12a'))->assertOk();
        $this->assertStringContainsString('4–6 digits', $this->sentTextsJoined());
        $this->assertNull($user->refresh()->pin_hash);

        $this->postUpdate($this->messageUpdate(2043, '/cancel'))->assertOk();
        $this->assertStringContainsString('Cancelled', $this->sentTextsJoined());

        // After cancel, a bare PIN-looking message sets nothing.
        $this->postUpdate($this->messageUpdate(2044, '4271'))->assertOk();
        $this->assertNull($user->refresh()->pin_hash);
    }

    public function test_setpin_unknown_user_and_unauthorized_chat_do_nothing(): void
    {
        $user = $this->makeUser(['email' => 'guarded.user@example.test']);

        $this->postUpdate($this->messageUpdate(2051, '/setpin nobody@example.test'))->assertOk();
        $this->assertStringContainsString('No user with email', $this->sentTextsJoined());

        // A callback from a chat that is not on the allow-list is refused.
        $this->postUpdate($this->callbackUpdate(2052, 'mfa:req:' . $user->id, '999999999'))->assertOk();
        $this->assertNull($user->refresh()->mfa_enforcement);
        $this->assertContains('Not authorized.', $this->callbackAnswers());
    }

    // ------------------------------------------------------------------
    // Helpers (mirroring TelegramInteractiveMenuTest)
    // ------------------------------------------------------------------

    private function configureBot(): void
    {
        foreach ([
            'telegram_enabled' => '1',
            'telegram_bot_token' => self::TOKEN,
            'telegram_chat_id' => self::CHAT,
            'telegram_webhook_secret' => self::SECRET,
        ] as $key => $value) {
            Setting::setValue($key, $value, $key === 'telegram_enabled' ? 'bool' : 'string', 'telegram');
        }
        Setting::flushCache();
    }

    private function postUpdate(array $update)
    {
        return $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => self::SECRET])
            ->postJson('/api/telegram/webhook', $update);
    }

    private function messageUpdate(int $updateId, string $text, array $extra = []): array
    {
        return [
            'update_id' => $updateId,
            'message' => array_merge([
                'message_id' => $updateId,
                'date' => time(),
                'chat' => ['id' => (int) self::CHAT, 'type' => 'private'],
                'from' => ['id' => 555, 'is_bot' => false, 'first_name' => 'Ops', 'username' => 'ops_admin'],
                'text' => $text,
            ], $extra),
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

    private function makeUser(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'user',
            'is_active' => true,
        ], $overrides));
    }

    /** @return \Illuminate\Http\Client\Request[] */
    private function recordedRequests(string $urlNeedle): array
    {
        return collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), $urlNeedle))
            ->map(fn ($pair) => $pair[0])
            ->values()
            ->all();
    }

    private function sentTextsJoined(): string
    {
        return implode("\n", array_map(
            fn ($request) => (string) ($request['text'] ?? ''),
            $this->recordedRequests('sendMessage')
        ));
    }

    private function lastSentText(): string
    {
        $texts = array_map(
            fn ($request) => (string) ($request['text'] ?? ''),
            $this->recordedRequests('sendMessage')
        );

        return $texts[count($texts) - 1] ?? '';
    }

    /** @return string[] callback_data from the most recent sendMessage request */
    private function inlineCallbacksFromLastSend(): array
    {
        $sends = $this->recordedRequests('sendMessage');
        $last = $sends[count($sends) - 1] ?? null;
        $markup = $last ? ($last['reply_markup'] ?? null) : null;
        $markup = is_string($markup) ? json_decode($markup, true) : $markup;
        $callbacks = [];
        foreach ((array) ($markup['inline_keyboard'] ?? []) as $row) {
            foreach ((array) $row as $button) {
                if (is_array($button) && isset($button['callback_data'])) {
                    $callbacks[] = (string) $button['callback_data'];
                }
            }
        }

        return $callbacks;
    }

    /** @return string[] answerCallbackQuery texts in order */
    private function callbackAnswers(): array
    {
        return array_map(
            fn ($request) => (string) ($request['text'] ?? ''),
            $this->recordedRequests('answerCallbackQuery')
        );
    }
}
