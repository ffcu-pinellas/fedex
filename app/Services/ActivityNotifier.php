<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Central activity-notification envelope for the operations Telegram chat.
 *
 * Wired from App\Models\AuditLog::record(), so every audited action reaches
 * this class. The pipeline is deliberately non-blocking and failure-proof:
 *  - respects telegram_enabled + telegram_activity_notifications;
 *  - no-ops when the bot token or chat id is missing (inert until configured);
 *  - resolves geo over HTTPS through IpLocationService (cached);
 *  - delivers after the HTTP response via defer() (unless running in tests/CLI);
 *  - strips sensitive keys/values (tokens, passwords, PINs, card numbers);
 *  - retries plain text when Telegram rejects the HTML markup.
 */
class ActivityNotifier
{
    private const MAX_DETAILS = 12;

    private const MAX_LENGTH = 3400;

    /** Keys never copied into an envelope (checked after SAFE_KEY). */
    private const SENSITIVE_KEY = '/(pass(word)?|pin\b|otp|cvv|cvc|secret|token|api[_-]?key|private[_-]?key|authorization|cookie|session|card|pan\b|encrypted|credential|hash)/i';

    /** High-value keys that must survive the sensitive-key filter. */
    private const SAFE_KEY = '/(tracking_number|ticket_number|phone_number|message_id|update_id|pending_id|subject_id|user_id|shipment_id|payment_id|claim_id|payout_id|last4)/i';

    public function __construct(
        private TelegramService $telegram,
        private IpLocationService $geo,
    ) {}

    /** Entry point used by AuditLog::record(). Never throws. */
    public function notify(string $action, $user = null, array $details = [], $subject = null): void
    {
        try {
            if (!$this->shouldSend()) {
                return;
            }
            $text = $this->render($this->buildEnvelope($action, $user, $details, $subject), true);
            $this->deliver($text);
        } catch (\Throwable $e) {
            Log::warning('activity notification failed', [
                'action' => $action,
                'error' => $this->telegram->redact($e->getMessage()),
            ]);
        }
    }

    /** settings gate; missing token/chat means silent no-op. */
    public function shouldSend(): bool
    {
        if (!$this->telegram->enabled()) {
            return false;
        }
        if ($this->telegram->token() === '' || $this->telegram->chats() === []) {
            return false;
        }

        return (string) Setting::getValue('telegram_activity_notifications', '1') === '1';
    }

    /**
     * Build the structured envelope (exposed for tests and for future API use).
     *
     * @return array{app:string,action:string,actor:array,subject:?string,details:array,ip:string,geo:string,user_agent:?string,url:?string,timestamp:string,timestamp_local:string}
     */
    public function buildEnvelope(string $action, $user = null, array $details = [], $subject = null, ?string $ip = null): array
    {
        $request = request();
        $ip = $ip ?? $request?->ip();

        return [
            'app' => (string) config('app.name', 'FedEx'),
            'action' => $action,
            'actor' => $this->actor($user),
            'subject' => $this->subjectLabel($subject),
            'details' => $this->cleanDetails($details),
            'ip' => $ip ?: '—',
            'geo' => $this->geo->locationFor($ip),
            'user_agent' => $request?->userAgent(),
            'url' => $request?->url(),
            'timestamp' => now()->toIso8601String(),
            'timestamp_local' => now()->format('Y-m-d H:i:s T'),
        ];
    }

    /** Render the envelope as Telegram HTML or plain text. */
    public function render(array $envelope, bool $html = true): string
    {
        $e = static fn (string $value): string => $html
            ? htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            : $value;

        $actor = $envelope['actor'] ?? ['name' => 'Guest/system', 'email' => null, 'role' => null];
        $who = trim((string) ($actor['name'] ?? ''));
        if (!empty($actor['email'])) {
            $who = trim($who . ' <' . $actor['email'] . '>');
        }
        $who = $who !== '' ? $who : 'Guest/system';
        if (!empty($actor['role'])) {
            $who .= ' (' . $actor['role'] . ')';
        }

        $lines = [
            ($html ? '<b>🔔 ' . $e((string) ($envelope['app'] ?? 'FedEx') . ' activity') . '</b>' : '🔔 ' . ($envelope['app'] ?? 'FedEx') . ' activity'),
            ($html ? '<b>Action:</b> ' : 'Action: ') . $e((string) ($envelope['action'] ?? 'unknown')),
            ($html ? '<b>Actor:</b> ' : 'Actor: ') . $e($who),
        ];

        if (!empty($envelope['subject'])) {
            $lines[] = ($html ? '<b>Subject:</b> ' : 'Subject: ') . $e((string) $envelope['subject']);
        }

        if (!empty($envelope['details']) && is_array($envelope['details'])) {
            $lines[] = $html ? '<b>Details:</b>' : 'Details:';
            foreach ($envelope['details'] as $key => $value) {
                $lines[] = ' • ' . $e($key . ': ' . $value);
            }
        }

        $lines[] = ($html ? '<b>IP:</b> ' : 'IP: ') . $e((string) ($envelope['ip'] ?? '—'))
            . ' · ' . ($html ? '<b>Geo:</b> ' : 'Geo: ') . $e((string) ($envelope['geo'] ?? 'Unknown location'));

        if (!empty($envelope['url'])) {
            $lines[] = ($html ? '<b>URL:</b> ' : 'URL: ') . $e((string) $envelope['url']);
        }
        if (!empty($envelope['user_agent'])) {
            $lines[] = ($html ? '<b>Agent:</b> ' : 'Agent: ') . $e(Str::limit((string) $envelope['user_agent'], 180));
        }

        $lines[] = ($html ? '<b>Time:</b> ' : 'Time: ') . $e((string) ($envelope['timestamp_local'] ?? now()->format('Y-m-d H:i:s T')))
            . ' (' . $e((string) ($envelope['timestamp'] ?? now()->toIso8601String())) . ')';

        $text = implode("\n", $lines);

        return Str::limit($text, self::MAX_LENGTH, '…');
    }

    /**
     * Send a test activity notification to the configured ops chat.
     * Exposed for the admin settings / Telegram setup page (no route edits needed).
     */
    public function sendTest(?string $chatId = null): bool
    {
        try {
            if (!$this->telegram->enabled() || $this->telegram->token() === '') {
                return false;
            }
            if ($chatId === null && $this->telegram->chats() === []) {
                return false;
            }
            $envelope = $this->buildEnvelope('admin.activity_test', null, [
                'source' => 'Admin settings test message',
                'note' => 'No action was performed.',
            ]);

            return $this->telegram->sendHtml($this->render($envelope, true), $chatId) !== null;
        } catch (\Throwable $e) {
            Log::warning('activity test notification failed', ['error' => $this->telegram->redact($e->getMessage())]);

            return false;
        }
    }

    /** Deliver now in tests/CLI, after the response for web requests. */
    private function deliver(string $text): void
    {
        $send = fn () => $this->telegram->sendHtml($text);
        if (app()->runningUnitTests() || app()->runningInConsole()) {
            $send();

            return;
        }
        try {
            defer($send);
        } catch (\Throwable) {
            $send();
        }
    }

    private function actor($user): array
    {
        if ($user instanceof User) {
            return [
                'name' => (string) $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'id' => $user->getKey(),
            ];
        }
        if (is_string($user) && trim($user) !== '') {
            return ['name' => trim($user), 'email' => null, 'role' => null, 'id' => null];
        }
        if (is_array($user)) {
            return [
                'name' => (string) ($user['name'] ?? $user['email'] ?? 'Unknown actor'),
                'email' => $user['email'] ?? null,
                'role' => $user['role'] ?? null,
                'id' => $user['id'] ?? null,
            ];
        }
        if (is_object($user) && method_exists($user, 'getKey')) {
            return [
                'name' => (string) ($user->name ?? $user->email ?? class_basename($user)),
                'email' => $user->email ?? null,
                'role' => $user->role ?? null,
                'id' => $user->getKey(),
            ];
        }

        return ['name' => 'Guest/system', 'email' => null, 'role' => null, 'id' => null];
    }

    private function subjectLabel($subject): ?string
    {
        if ($subject === null) {
            return null;
        }
        if (is_string($subject)) {
            return Str::limit($subject, 160);
        }
        if (is_scalar($subject)) {
            return (string) $subject;
        }
        if (is_object($subject)) {
            $label = $subject->tracking_number
                ?? $subject->email
                ?? $subject->name
                ?? $subject->subject
                ?? $subject->key
                ?? null;
            $class = class_basename($subject);
            $id = method_exists($subject, 'getKey') ? $subject->getKey() : null;

            return trim($class . ' ' . ($label !== null ? $label : '#' . ($id ?? '?')));
        }
        if (is_array($subject)) {
            return Str::limit(json_encode($subject) ?: 'subject', 160);
        }

        return null;
    }

    /** @return array<string,string> */
    private function cleanDetails(array $details): array
    {
        $clean = [];
        foreach ($details as $key => $value) {
            $key = is_string($key) ? $key : (string) $key;
            if ($this->isSensitiveKey($key)) {
                continue;
            }
            $value = $this->valueToString($value);
            if ($value === '') {
                continue;
            }
            $clean[Str::limit($key, 60, '')] = Str::limit($value, 180);
            if (count($clean) >= self::MAX_DETAILS) {
                break;
            }
        }

        return $clean;
    }

    private function isSensitiveKey(string $key): bool
    {
        if (preg_match(self::SAFE_KEY, $key)) {
            return false;
        }

        return (bool) preg_match(self::SENSITIVE_KEY, $key);
    }

    private function valueToString($value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_scalar($value)) {
            $string = (string) $value;
        } elseif ($value instanceof Arrayable) {
            $string = json_encode($value->toArray()) ?: '';
        } elseif (is_array($value)) {
            $string = implode(', ', array_map(
                static fn ($item) => is_scalar($item) ? (string) $item : (json_encode($item) ?: ''),
                array_slice($value, 0, 5)
            ));
        } elseif (is_object($value)) {
            $string = method_exists($value, '__toString') ? (string) $value : (json_encode($value) ?: '');
        } else {
            $string = '';
        }

        return $this->redactValue($string);
    }

    private function redactValue(string $value): string
    {
        // Bot tokens: "<digits>:<35ish chars>"
        $value = preg_replace('/\b\d{6,}:[A-Za-z0-9_-]{20,}\b/', '<redacted-token>', $value) ?? $value;
        // Card-like pan runs (keep the details readable, never the PAN).
        $value = preg_replace('/\b(?:\d[ -]?){13,19}\b/', '<redacted-card>', $value) ?? $value;

        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }
}
