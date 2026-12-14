<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
        ]);
        Setting::query()->delete();
        Setting::flushCache();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    public function test_webhook_secret_prefers_settings_then_config_and_is_empty_by_default(): void
    {
        $service = app(TelegramService::class);

        $this->assertSame('', $service->webhookSecret());

        config(['services.telegram.webhook_secret' => 'env-fallback-secret']);
        $this->assertSame('env-fallback-secret', $service->webhookSecret());

        Setting::setValue('telegram_webhook_secret', 'setting-secret', 'secret', 'telegram');
        $this->assertSame('setting-secret', $service->webhookSecret());
    }

    public function test_set_webhook_is_refused_when_the_secret_is_missing(): void
    {
        Setting::setValue('telegram_enabled', '1', 'bool', 'telegram');
        Setting::setValue('telegram_bot_token', '123456:test-token', 'secret', 'telegram');
        Setting::setValue('telegram_webhook_secret', '', 'secret', 'telegram');
        Setting::flushCache();

        $this->assertFalse(app(TelegramService::class)->setWebhook('https://example.test/api/telegram/webhook'));
        Http::assertNothingSent();
    }

    public function test_set_webhook_sends_the_secret_token(): void
    {
        Setting::setValue('telegram_enabled', '1', 'bool', 'telegram');
        Setting::setValue('telegram_bot_token', '123456:test-token', 'secret', 'telegram');
        Setting::setValue('telegram_webhook_secret', 'super-secret-value', 'secret', 'telegram');
        Setting::flushCache();

        $this->assertTrue(app(TelegramService::class)->setWebhook('https://example.test/api/telegram/webhook'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'setWebhook')
            && ($request['secret_token'] ?? null) === 'super-secret-value'
            && ($request['allowed_updates'] ?? null) === ['message', 'callback_query']);
    }

    public function test_chat_allow_list_normalizes_supergroup_ids(): void
    {
        Setting::setValue('telegram_chat_id', '-1001234567890', 'string', 'telegram');
        Setting::flushCache();
        $service = app(TelegramService::class);

        // Configured as a supergroup id; the same group can arrive without the -100 prefix.
        $this->assertTrue($service->isAllowed('-1001234567890'));
        $this->assertTrue($service->isAllowed('1234567890'));
        $this->assertTrue($service->isAllowed('-1234567890'));
        $this->assertFalse($service->isAllowed('987654321'));

        $this->assertSame('-1001234567890', $service->normalizeChatId('https://t.me/c/1234567890/42'));
    }

    public function test_chats_parses_comma_and_space_separated_ids_and_env_fallback(): void
    {
        Setting::setValue('telegram_chat_id', '111, -1002223334445   @ops_channel', 'string', 'telegram');
        Setting::setValue('telegram_admin_chat_ids', '999,-1005556667778', 'string', 'telegram');
        Setting::flushCache();
        $service = app(TelegramService::class);

        $this->assertSame(['111', '-1002223334445', '@ops_channel', '999', '-1005556667778'], $service->chats());
        $this->assertTrue($service->isAllowed('111'));
        $this->assertTrue($service->isAllowed('2223334445')); // same supergroup, no -100 prefix
        $this->assertTrue($service->isAllowed('@ops_channel'));

        // Empty settings fall back to the configured env chat id.
        Setting::query()->delete();
        Setting::flushCache();
        config(['services.telegram.chat_id' => '-1007778889990']);
        $this->assertSame(['-1007778889990'], app(TelegramService::class)->chats());
    }

    public function test_redact_removes_bot_token_and_webhook_secret(): void
    {
        Setting::setValue('telegram_bot_token', '123456789:AAFakeTokenForTestsOnly0123456789', 'secret', 'telegram');
        Setting::setValue('telegram_webhook_secret', 'my-webhook-secret', 'secret', 'telegram');
        Setting::flushCache();

        $service = app(TelegramService::class);
        $message = $service->redact('POST https://api.telegram.org/bot123456789:AAFakeTokenForTestsOnly0123456789/sendMessage secret=my-webhook-secret');

        $this->assertStringNotContainsString('AAFakeTokenForTestsOnly', $message);
        $this->assertStringNotContainsString('my-webhook-secret', $message);
        $this->assertStringContainsString('<redacted-token>', $message);
        $this->assertStringContainsString('<redacted-secret>', $message);
    }

    public function test_send_methods_are_no_ops_while_disabled(): void
    {
        $service = app(TelegramService::class);

        $this->assertFalse($service->enabled());
        $this->assertNull($service->send('hello'));
        $this->assertNull($service->sendHtml('<b>hello</b>'));
        $this->assertNull($service->sendTestMessage());
        $this->assertFalse($service->sendDocument(__FILE__));
        Http::assertNothingSent();
    }

    public function test_reply_keyboard_markup_is_resizable_and_persistent(): void
    {
        Setting::setValue('telegram_enabled', '1', 'bool', 'telegram');
        Setting::setValue('telegram_bot_token', '123456:test-token', 'secret', 'telegram');
        Setting::setValue('telegram_chat_id', '123456789', 'string', 'telegram');
        Setting::flushCache();

        $service = app(TelegramService::class);
        $markup = $service->replyKeyboard([
            ['📦 Shipments', '🔍 Track a package', '⏳ Pending approvals'],
            ['❓ Help'],
        ]);

        $this->assertTrue($markup['resize_keyboard']);
        $this->assertTrue($markup['is_persistent']);
        $this->assertSame('📦 Shipments', $markup['keyboard'][0][0]['text']);
        $this->assertSame('❓ Help', $markup['keyboard'][1][0]['text']);

        $messageId = $service->sendWithReplyKeyboard('Menu', [['📦 Shipments', '❓ Help']]);
        $this->assertNotNull($messageId);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && ($request['reply_markup']['keyboard'][0][1]['text'] ?? null) === '❓ Help'
            && ($request['reply_markup']['resize_keyboard'] ?? false) === true
            && ($request['reply_markup']['is_persistent'] ?? false) === true);
    }

    public function test_configuration_summary_reports_flags_without_leaking_the_token(): void
    {
        Setting::setValue('telegram_enabled', '1', 'bool', 'telegram');
        Setting::setValue('telegram_bot_token', '123456789:AAFakeTokenForTestsOnly0123456789', 'secret', 'telegram');
        Setting::setValue('telegram_chat_id', '-1001234567890', 'string', 'telegram');
        Setting::setValue('telegram_webhook_secret', 'secret-value', 'secret', 'telegram');
        Setting::setValue('telegram_activity_notifications', '1', 'bool', 'telegram');
        Setting::flushCache();

        $summary = app(TelegramService::class)->configurationSummary();

        $this->assertSame([
            'enabled' => true,
            'token_set' => true,
            'secret_set' => true,
            'chats' => 1,
            'activity_on' => true,
        ], $summary);
        $this->assertStringNotContainsString('AAFakeTokenForTestsOnly', json_encode($summary));
    }
}
