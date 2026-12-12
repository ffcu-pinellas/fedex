<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    public function enabled(): bool
    {
        return Setting::getValue('telegram_enabled', '0') === '1' && $this->token() !== '';
    }

    public function token(): string
    {
        $t = (string) Setting::getValue('telegram_bot_token', '');
        if ($t === '') $t = (string) (config('services.telegram.bot_token') ?: env('TELEGRAM_BOT_TOKEN', ''));
        return trim($t);
    }

    /** Configured ops chats: telegram_chat_id (single/legacy) + admin chat list. */
    public function chats(): array
    {
        $ids = [];
        $primary = trim((string) Setting::getValue('telegram_chat_id', ''));
        if ($primary === '') $primary = trim((string) env('TELEGRAM_CHAT_ID', ''));
        if ($primary !== '') $ids[] = $primary;
        foreach (array_filter(array_map('trim', explode(',', (string) Setting::getValue('telegram_admin_chat_ids', '')))) as $id) {
            if (!in_array($id, $ids, true)) $ids[] = $id;
        }
        return $ids;
    }

    public function allowedChatIds(): array
    {
        $list = array_filter(array_map('trim', explode(',', (string) Setting::getValue('telegram_admin_chat_ids', ''))));
        if ($list) return $list;
        return $this->chats();
    }

    public function isAllowed(string $chatId): bool
    {
        return in_array((string) $chatId, $this->allowedChatIds(), true);
    }

    private function api(string $method): string
    {
        return 'https://api.telegram.org/bot' . $this->token() . '/' . $method;
    }

    /** Send text (chunked at ~4000 chars). Returns last message_id or null. */
    public function send(string $text, ?string $chatId = null, ?array $replyMarkup = null): ?int
    {
        if (!$this->enabled()) return null;
        $targets = $chatId ? [$chatId] : $this->chats();
        $lastId = null;
        foreach ($targets as $target) {
            foreach (array_chunk(str_split($text, 4000) ?: [''], 1) as $chunkParts) {
                $payload = ['chat_id' => $target, 'text' => $chunkParts[0], 'disable_web_page_preview' => true];
                if ($replyMarkup && count($chunkParts) === 1) $payload['reply_markup'] = $replyMarkup;
                $resp = Http::timeout(20)->post($this->api('sendMessage'), $payload);
                if ($resp->successful()) {
                    $lastId = $resp->json('result.message_id');
                } else {
                    Log::warning('telegram send failed', ['status' => $resp->status(), 'body' => $resp->body()]);
                }
            }
        }
        return $lastId ? (int) $lastId : null;
    }

    /** Send with inline buttons: $buttons = [[['text'=>..,'callback_data'=>..], ...], ...] */
    public function sendWithButtons(string $text, array $buttons, ?string $chatId = null): ?int
    {
        return $this->send($text, $chatId, ['inline_keyboard' => $buttons]);
    }

    public function sendDocument(string $path, ?string $caption = null, ?string $chatId = null): bool
    {
        if (!$this->enabled() || !is_file($path)) return false;
        $targets = $chatId ? [$chatId] : $this->chats();
        $ok = false;
        foreach ($targets as $target) {
            $resp = Http::timeout(60)->attach('document', fopen($path, 'r'), basename($path))
                ->post($this->api('sendDocument'), [
                    'chat_id' => $target,
                    'caption' => $caption ?? '',
                ]);
            if ($resp->successful()) $ok = true;
            else Log::warning('telegram document failed', ['status' => $resp->status()]);
        }
        return $ok;
    }

    public function answerCallback(string $callbackQueryId, string $text = ''): void
    {
        if (!$this->enabled()) return;
        Http::timeout(15)->post($this->api('answerCallbackQuery'), [
            'callback_query_id' => $callbackQueryId,
            'text' => $text,
        ]);
    }

    public function editMessage(string $chatId, int $messageId, string $text): void
    {
        if (!$this->enabled()) return;
        Http::timeout(15)->post($this->api('editMessageText'), [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'disable_web_page_preview' => true,
        ]);
    }

    /** Register/delete webhook (admin-triggered from settings or `php artisan` via tinker). */
    public function setWebhook(string $url): bool
    {
        if (!$this->enabled()) return false;
        $secret = (string) Setting::getValue('telegram_webhook_secret', '');
        $payload = ['url' => $url, 'allowed_updates' => ['message', 'callback_query']];
        if ($secret !== '') $payload['secret_token'] = $secret;
        return Http::timeout(20)->post($this->api('setWebhook'), $payload)->successful();
    }

    public function deleteWebhook(): bool
    {
        if ($this->token() === '') return false;
        return Http::timeout(20)->post($this->api('deleteWebhook'), [])->successful();
    }

    public function getMe(): ?array
    {
        if ($this->token() === '') return null;
        $resp = Http::timeout(15)->get($this->api('getMe'));
        return $resp->successful() ? $resp->json('result') : null;
    }
}
