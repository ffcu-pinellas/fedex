<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Thin, defensive wrapper around the Telegram Bot API.
 *
 * Security notes:
 *  - the bot token is never written to logs; every log line goes through redact();
 *  - the API endpoint is always HTTPS (no TLS verification bypass);
 *  - the webhook secret is read fail-closed (empty === reject in the controller);
 *  - chat allow-list normalisation understands supergroup ids (-100…) and
 *    primary groups written without the -100 prefix.
 */
class TelegramService
{
    private const API_BASE = 'https://api.telegram.org';

    private const DEFAULT_TIMEOUT = 15;

    public function enabled(): bool
    {
        return (string) Setting::getValue('telegram_enabled', '0') === '1' && $this->token() !== '';
    }

    /** Token from settings first, then config/env (server-side only). */
    public function token(): string
    {
        $token = trim((string) Setting::getValue('telegram_bot_token', ''));
        if ($token === '') {
            $token = trim((string) (config('services.telegram.bot_token') ?: ''));
        }

        return $token;
    }

    /** Fail-closed webhook secret: settings first, then config/env. Empty = do not accept updates. */
    public function webhookSecret(): string
    {
        $secret = (string) Setting::getValue('telegram_webhook_secret', '');
        if ($secret === '') {
            $secret = (string) (config('services.telegram.webhook_secret') ?: '');
        }

        return trim($secret);
    }

    /** All configured operations chats (primary + admin list + env fallback), normalised. */
    public function chats(): array
    {
        $ids = [];
        $primary = trim((string) Setting::getValue('telegram_chat_id', ''));
        if ($primary === '') {
            $primary = trim((string) (config('services.telegram.chat_id') ?: ''));
        }
        foreach (preg_split('/[\s,;]+/', $primary) ?: [] as $id) {
            $normalized = $this->normalizeChatId($id);
            if ($normalized !== '' && !in_array($normalized, $ids, true)) {
                $ids[] = $normalized;
            }
        }
        $admins = preg_split('/[\s,;]+/', (string) Setting::getValue('telegram_admin_chat_ids', '')) ?: [];
        foreach ($admins as $id) {
            $normalized = $this->normalizeChatId($id);
            if ($normalized !== '' && !in_array($normalized, $ids, true)) {
                $ids[] = $normalized;
            }
        }

        return $ids;
    }

    /** Chat ids allowed to drive the bot (settings chat id + admin list + env fallback). */
    public function allowedChatIds(): array
    {
        return $this->chats();
    }

    public function isAllowed(string $chatId): bool
    {
        $incoming = $this->chatIdVariants($chatId);
        if ($incoming === []) {
            return false;
        }
        foreach ($this->allowedChatIds() as $allowed) {
            if (array_intersect($incoming, $this->chatIdVariants($allowed)) !== []) {
                return true;
            }
        }

        return false;
    }

    /** Normalise a configured/incoming chat id (quotes, t.me/c links, whitespace). */
    public function normalizeChatId(string $chatId): string
    {
        $chatId = trim(trim($chatId), "\"'[]() \t\n\r\0\x0B");
        if ($chatId === '') {
            return '';
        }
        // https://t.me/c/<internal-id>/<message> → supergroup chat id -100<internal-id>
        if (preg_match('#^https?://t\.me/c/(\d+)#i', $chatId, $m)) {
            return '-100' . $m[1];
        }
        if (preg_match('/^@?[A-Za-z][A-Za-z0-9_]{3,}$/', $chatId)) {
            return '@' . ltrim($chatId, '@'); // public channel/group username
        }
        if (preg_match('/^-?\d+$/', $chatId)) {
            return $chatId;
        }

        return '';
    }

    /**
     * Equivalent spellings for a chat id: supergroups are -100<id> but admins
     * often paste the bare id (or vice versa). Accept both forms in the allow-list.
     *
     * @return string[]
     */
    public function chatIdVariants(string $chatId): array
    {
        $id = $this->normalizeChatId($chatId);
        if ($id === '') {
            return [];
        }
        $variants = [$id];
        if (preg_match('/^-100(\d+)$/', $id, $m)) {
            $variants[] = $m[1];          // stored without -100 prefix
            $variants[] = '-' . $m[1];    // legacy basic group id
        } elseif (preg_match('/^\d+$/', $id)) {
            $variants[] = '-100' . $id;   // stored as supergroup id
            $variants[] = '-' . $id;      // legacy basic group id
        }

        return array_values(array_unique($variants));
    }

    /** @return array{enabled:bool,token_set:bool,secret_set:bool,chats:int,activity_on:bool} */
    public function configurationSummary(): array
    {
        return [
            'enabled' => $this->enabled(),
            'token_set' => $this->token() !== '',
            'secret_set' => $this->webhookSecret() !== '',
            'chats' => count($this->chats()),
            'activity_on' => (string) Setting::getValue('telegram_activity_notifications', '1') === '1',
        ];
    }

    /** Remove the bot token / webhook secret from anything that may be logged. */
    public function redact(string $message): string
    {
        $token = $this->token();
        if ($token !== '') {
            $message = str_replace($token, '<redacted-token>', $message);
        }
        $message = preg_replace('/\b\d{6,}:[A-Za-z0-9_-]{20,}\b/', '<redacted-token>', $message) ?? $message;
        $secret = $this->webhookSecret();
        if ($secret !== '') {
            $message = str_replace($secret, '<redacted-secret>', $message);
        }

        return Str::limit($message, 400);
    }

    private function api(string $method): string
    {
        $base = rtrim((string) config('services.telegram.api_base', self::API_BASE), '/');
        if (!str_starts_with($base, 'https://')) {
            // Never fall back to plain HTTP for a URL that carries the bot token.
            $base = self::API_BASE;
        }

        return $base . '/bot' . $this->token() . '/' . $method;
    }

    /**
     * Perform an API call. Never throws; logs a redacted warning on failure.
     *
     * @return array{ok:bool,status:int,description:string,result:mixed}|null
     */
    private function request(string $method, array $payload, int $timeout = self::DEFAULT_TIMEOUT): ?array
    {
        if ($this->token() === '') {
            return null;
        }
        try {
            $http = Http::asJson();
            if ($ca = config('services.telegram.ca_bundle')) {
                $http = $http->withOptions(['verify' => $ca]);
            }
            $response = $http
                ->timeout($timeout)
                ->connectTimeout(5)
                ->post($this->api($method), $payload);
        } catch (\Throwable $e) {
            Log::warning('telegram api request failed', [
                'method' => $method,
                'error' => $this->redact($e->getMessage()),
            ]);

            return null;
        }

        if (!$response->successful()) {
            $description = (string) ($response->json('description') ?? $response->body());
            Log::warning('telegram api rejected', [
                'method' => $method,
                'status' => $response->status(),
                'description' => Str::limit($this->redact($description), 160),
            ]);

            return [
                'ok' => false,
                'status' => $response->status(),
                'description' => $description,
                'result' => null,
            ];
        }

        return [
            'ok' => true,
            'status' => $response->status(),
            'description' => '',
            'result' => $response->json('result'),
        ];
    }

    /** Send plain text (chunked at ~4000 chars). Returns last message_id or null. */
    public function send(string $text, ?string $chatId = null, ?array $replyMarkup = null): ?int
    {
        if (!$this->enabled()) {
            return null;
        }
        $targets = $chatId !== null && $chatId !== ''
            ? [$this->normalizeChatId($chatId)]
            : $this->chats();
        $targets = array_values(array_filter($targets));
        if ($targets === []) {
            return null;
        }

        $chunks = str_split($text, 4000) ?: [''];
        $lastId = null;
        foreach ($targets as $target) {
            foreach ($chunks as $index => $chunk) {
                $payload = [
                    'chat_id' => $target,
                    'text' => $chunk,
                    'disable_web_page_preview' => true,
                ];
                if ($replyMarkup !== null && $index === count($chunks) - 1) {
                    $payload['reply_markup'] = $replyMarkup;
                }
                $response = $this->request('sendMessage', $payload);
                if ($response !== null && $response['ok']) {
                    $lastId = (int) ($response['result']['message_id'] ?? 0) ?: $lastId;
                }
            }
        }

        return $lastId ? (int) $lastId : null;
    }

    /**
     * Send an HTML-formatted message. If Telegram rejects the markup it retries
     * the same message as plain text (P1 requirement from the overhaul plan).
     */
    public function sendHtml(string $html, ?string $chatId = null): ?int
    {
        if (!$this->enabled()) {
            return null;
        }
        $targets = $chatId !== null && $chatId !== ''
            ? [$this->normalizeChatId($chatId)]
            : $this->chats();
        $targets = array_values(array_filter($targets));
        if ($targets === []) {
            return null;
        }

        $lastId = null;
        foreach ($targets as $target) {
            $payload = [
                'chat_id' => $target,
                'text' => $html,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ];
            $response = $this->request('sendMessage', $payload);

            if ($response !== null && !$response['ok'] && $this->looksLikeHtmlRejection($response)) {
                Log::warning('telegram rejected HTML markup, retrying as plain text', [
                    'method' => 'sendMessage',
                    'description' => Str::limit($this->redact($response['description']), 120),
                ]);
                $response = $this->request('sendMessage', [
                    'chat_id' => $target,
                    'text' => $this->plainText($html),
                    'disable_web_page_preview' => true,
                ]);
            }

            if ($response !== null && $response['ok']) {
                $lastId = (int) ($response['result']['message_id'] ?? 0) ?: $lastId;
            }
        }

        return $lastId ? (int) $lastId : null;
    }

    /** Send with inline buttons: $buttons = [[['text'=>..,'callback_data'=>..], ...], ...] */
    public function sendWithButtons(string $text, array $buttons, ?string $chatId = null): ?int
    {
        return $this->send($text, $chatId, ['inline_keyboard' => $buttons]);
    }

    /**
     * Build a Telegram ReplyKeyboardMarkup from rows of plain button labels.
     * Resizable + persistent by default, so the menu stays under the chat.
     *
     * @param array<int,array<int,string>> $rows
     * @return array{keyboard:array<int,array<int,array{text:string}>>,resize_keyboard:bool,is_persistent:bool}
     */
    public function replyKeyboard(array $rows, bool $resizable = true, bool $persistent = true): array
    {
        $keyboard = [];
        foreach ($rows as $row) {
            $buttons = [];
            foreach ((array) $row as $label) {
                $label = trim((string) $label);
                if ($label !== '') {
                    $buttons[] = ['text' => $label];
                }
            }
            if ($buttons !== []) {
                $keyboard[] = $buttons;
            }
        }

        return [
            'keyboard' => $keyboard,
            'resize_keyboard' => $resizable,
            'is_persistent' => $persistent,
        ];
    }

    /**
     * Send plain text with a reply keyboard underneath the chat. Tapping a
     * button sends its label back as a normal message.
     *
     * @param array<int,array<int,string>> $rows
     */
    public function sendWithReplyKeyboard(string $text, array $rows, ?string $chatId = null): ?int
    {
        return $this->send($text, $chatId, $this->replyKeyboard($rows));
    }

    /** Send a test message (used by the admin settings/Telegram setup page). */
    public function sendTestMessage(?string $chatId = null, ?string $text = null): ?int
    {
        $text ??= '✅ ' . (string) config('app.name', 'FedEx') . ' ops bot test — connection OK at ' . now()->toDateTimeString();

        return $this->send($text, $chatId);
    }

    /**
     * Send in-memory bytes as a Telegram document (e.g. an encrypted backup
     * archive stored in the database-backed disk, which has no real file).
     */
    public function sendDocumentContents(string $contents, string $filename, ?string $caption = null, ?string $chatId = null, ?array $replyMarkup = null): bool
    {
        if (!$this->enabled() || $contents === '' || $this->token() === '') {
            return false;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'fdxdoc');
        if ($tmp === false || file_put_contents($tmp, $contents) === false) {
            return false;
        }
        try {
            // sendDocument() uses basename($path) as the upload name; stage the
            // bytes under a temp file named like the real document is not
            // possible, so upload via the shared helper below instead.
            return $this->sendDocumentFile($tmp, $filename, $caption, $chatId, $replyMarkup);
        } finally {
            @unlink($tmp);
        }
    }

    private function sendDocumentFile(string $path, string $filename, ?string $caption = null, ?string $chatId = null, ?array $replyMarkup = null): bool
    {
        if (!$this->enabled() || !is_file($path) || $this->token() === '') {
            return false;
        }
        $targets = $chatId !== null && $chatId !== ''
            ? [$this->normalizeChatId($chatId)]
            : $this->chats();
        $ok = false;
        foreach (array_filter($targets) as $target) {
            try {
                $handle = fopen($path, 'r');
                if ($handle === false) {
                    continue;
                }
                $http = Http::timeout(60);
                if ($ca = config('services.telegram.ca_bundle')) {
                    $http = $http->withOptions(['verify' => $ca]);
                }
                $fields = [
                    'chat_id' => $target,
                    'caption' => $caption ?? '',
                ];
                if ($replyMarkup !== null) {
                    // Multipart uploads take reply_markup as a JSON string.
                    $fields['reply_markup'] = json_encode($replyMarkup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
                $response = $http
                    ->connectTimeout(5)
                    ->attach('document', $handle, $filename !== '' ? basename($filename) : basename($path))
                    ->post($this->api('sendDocument'), $fields);
                if ($response->successful()) {
                    $ok = true;
                    // Ops observability: keep the accepted message id so a live
                    // delivery can be confirmed from the application log.
                    Log::info('telegram document sent', [
                        'chat_id' => $target,
                        'message_id' => (int) ($response->json('result.message_id') ?? 0),
                        'file' => $filename !== '' ? basename($filename) : basename($path),
                    ]);
                } else {
                    Log::warning('telegram document failed', [
                        'status' => $response->status(),
                        'description' => Str::limit($this->redact((string) ($response->json('description') ?? '')), 120),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('telegram document request failed', ['error' => $this->redact($e->getMessage())]);
            }
        }

        return $ok;
    }

    public function sendDocument(string $path, ?string $caption = null, ?string $chatId = null, ?array $replyMarkup = null): bool
    {
        return $this->sendDocumentFile($path, basename($path), $caption, $chatId, $replyMarkup);
    }

    public function answerCallback(string $callbackQueryId, string $text = '', bool $showAlert = false): void
    {
        if (!$this->enabled() || $callbackQueryId === '') {
            return;
        }
        $this->request('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text' => Str::limit($text, 190),
            'show_alert' => $showAlert,
        ]);
    }

    /** Best-effort delete (bots often cannot delete user messages; failures are ignored). */
    public function deleteMessage(string $chatId, int $messageId): void
    {
        if ($this->token() === '' || $chatId === '' || $messageId <= 0) {
            return;
        }
        try {
            $this->request('deleteMessage', [
                'chat_id' => $this->normalizeChatId($chatId),
                'message_id' => $messageId,
            ]);
        } catch (\Throwable) {
            // Deletion is best-effort only.
        }
    }

    public function editMessage(string $chatId, int $messageId, string $text, ?array $replyMarkup = null): void
    {
        if (!$this->enabled() || $chatId === '' || $messageId <= 0) {
            return;
        }
        $payload = [
            'chat_id' => $this->normalizeChatId($chatId),
            'message_id' => $messageId,
            'text' => Str::limit($text, 4000),
            'disable_web_page_preview' => true,
        ];
        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
        }
        $this->request('editMessageText', $payload);
    }

    /** Register webhook (admin-triggered). Fail-closed: never registers without a secret. */
    public function setWebhook(string $url): bool
    {
        if (!$this->enabled()) {
            return false;
        }
        $secret = $this->webhookSecret();
        if ($secret === '') {
            Log::warning('telegram setWebhook refused: telegram_webhook_secret is empty (fail-closed)');

            return false;
        }
        $response = $this->request('setWebhook', [
            'url' => $url,
            'allowed_updates' => ['message', 'callback_query'],
            'secret_token' => $secret,
        ]);

        return $response !== null && $response['ok'];
    }

    public function deleteWebhook(): bool
    {
        if ($this->token() === '') {
            return false;
        }
        $response = $this->request('deleteWebhook', []);

        return $response !== null && $response['ok'];
    }

    /**
     * Download the largest size of a Telegram photo message.
     *
     * Resolves the file via getFile, then fetches the binary from the file
     * endpoint. Returns ['contents' => bytes, 'ext' => 'jpg|png|webp'] or
     * null when the photo is missing, oversized (> $maxBytes) or the API
     * fails. The default cap is 20 MB — the Telegram Bot API file-download
     * limit, and enough for full-size phone photos (PNGs especially).
     * The bot token never reaches logs (all errors redacted).
     */
    public function downloadPhoto(array $photoSizes, int $maxBytes = 20 * 1024 * 1024): ?array
    {
        $token = $this->token();
        if ($token === '' || $photoSizes === []) {
            return null;
        }

        $chosen = null;
        foreach ($photoSizes as $size) {
            if (is_array($size) && !empty($size['file_id'])) {
                $chosen = $size; // Telegram orders sizes small → large; keep the largest usable.
            }
        }
        if ($chosen === null) {
            return null;
        }
        if (isset($chosen['file_size']) && (int) $chosen['file_size'] > $maxBytes) {
            return null;
        }

        $resolved = $this->request('getFile', ['file_id' => (string) $chosen['file_id']], 15);
        $filePath = is_array($resolved) ? ($resolved['result']['file_path'] ?? null) : null;
        if (!is_string($filePath) || $filePath === '' || str_contains($filePath, '..')) {
            return null;
        }

        try {
            $http = Http::timeout(30)->connectTimeout(5);
            if ($ca = config('services.telegram.ca_bundle')) {
                $http = $http->withOptions(['verify' => $ca]);
            }
            $response = $http->get(self::API_BASE . '/file/bot' . $token . '/' . ltrim($filePath, '/'));
        } catch (\Throwable $e) {
            Log::warning('telegram photo download failed', [
                'error' => $this->redact($e->getMessage()),
            ]);

            return null;
        }

        if (!$response->successful()) {
            Log::warning('telegram photo download rejected', ['status' => $response->status()]);

            return null;
        }

        $contents = $response->body();
        if ($contents === '' || strlen($contents) > $maxBytes) {
            return null;
        }

        $ext = strtolower((string) pathinfo($filePath, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        return ['contents' => $contents, 'ext' => $ext === 'jpeg' ? 'jpg' : $ext];
    }

    public function getMe(): ?array
    {
        if ($this->token() === '') {
            return null;
        }
        $response = $this->request('getMe', [], 10);

        return $response !== null && $response['ok'] && is_array($response['result']) ? $response['result'] : null;
    }

    private function looksLikeHtmlRejection(array $response): bool
    {
        if ((int) ($response['status'] ?? 0) !== 400) {
            return false;
        }
        $description = (string) ($response['description'] ?? '');
        if ($description === '') {
            return true; // 400 without a description: retry once as plain text, it is harmless
        }

        return (bool) preg_match('/parse (entities|mode)|unsupported start tag|can.t find end|unexpected end|entity/i', $description);
    }

    private function plainText(string $html): string
    {
        $text = str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }
}
