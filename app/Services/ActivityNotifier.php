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

    /** Common audit actions with natural wording (unlisted codes are humanized generically). */
    private const ACTION_LABELS = [
        'admin.activity_test' => 'Admin test alert',
        'telegram_activity_test' => 'Telegram test alert',
        'telegram_command' => 'Telegram command',
        'shipment.created_telegram' => 'Shipment created from Telegram',
        'shipment.created_guest' => 'Guest shipment created',
        'shipment.created_by_user' => 'Shipment created by a customer',
        'shipment.documents_telegram' => 'Documents sent to Telegram',
        'shipment.documents_emailed' => 'Documents e-mailed to the customer',
        'payment.card_captured' => 'Card payment captured',
        'payment.card_revealed' => 'Card details revealed',
        'staff.clock_in' => 'Staff clocked in',
        'staff.clock_out' => 'Staff clocked out',
        'staff.payout_requested' => 'Staff payout requested',
        'login' => 'Login',
        'login_failed' => 'Failed login attempt',
        'register' => 'New account registered',
        'user_deleted' => 'User account deleted',
    ];

    /** Detail keys whose plain-English label is not just a sentence-case of the key. */
    private const DETAIL_LABELS = [
        'last4' => 'Last 4 digits',
        'user_id' => 'User',
        'shipment_id' => 'Shipment',
        'payment_id' => 'Payment',
        'claim_id' => 'Claim',
        'pending_id' => 'Approval',
        'ticket_id' => 'Ticket',
        'payout_id' => 'Payout',
        'tracking_number' => 'Tracking number',
    ];

    /** Keys never copied into an envelope (checked after SAFE_KEY). */
    private const SENSITIVE_KEY = '/(pass(word)?|pin\b|otp|cvv|cvc|secret|token|api[_-]?key|private[_-]?key|authorization|cookie|session|card|pan\b|encrypted|credential|hash)/i';

    /** High-value keys that must survive the sensitive-key filter. */
    private const SAFE_KEY = '/(tracking_number|ticket_number|phone_number|message_id|update_id|pending_id|subject_id|user_id|shipment_id|payment_id|claim_id|payout_id|last4)/i';

    public function __construct(
        private TelegramService $telegram,
        private IpLocationService $geo,
    ) {}

    /** Entry point used by AuditLog::record(). Never throws. */
    /**
     * Activity alerts are intentionally limited to portal sign-ins. Admin work
     * already has its own screens/audit trail, and actions performed inside
     * Telegram must never notify the same Telegram chat about themselves.
     * Approval cards, document deliveries and test messages are sent through
     * their own paths and are not affected by this allow-list.
     */
    private const NOTIFY_ACTIONS = ['login'];

    public function notify(string $action, $user = null, array $details = [], $subject = null): void
    {
        try {
            if (!$this->shouldSend() || !$this->isNotifiable($action)) {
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

    /** Only real portal logins are announced; Telegram-originated work is never echoed. */
    private function isNotifiable(string $action): bool
    {
        $path = trim((string) request()?->path(), '/');
        if ($path !== '' && (str_starts_with($path, 'api/telegram') || str_starts_with($path, 'telegram/'))) {
            return false;
        }

        return in_array($action, self::NOTIFY_ACTIONS, true);
    }

    /** settings gate; missing token/chat means silent no-op. */
    public function shouldSend(): bool    {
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
        $ip = $ip ?? \App\Support\ClientIp::fromRequest($request);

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

    /**
     * Render the envelope as Telegram HTML or plain text.
     *
     * The envelope fields stay exactly as built above; this only turns the
     * labels and action/detail keys into plain, human wording ("New activity",
     * "What happened", "Who", "Where", "When") and never prints raw keys.
     */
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
            $who .= ' (' . str_replace('_', ' ', (string) $actor['role']) . ')';
        }

        $label = static fn (string $text): string => $html ? '<b>' . $text . '</b>' : $text;
        $app = (string) ($envelope['app'] ?? 'FedEx');
        $lines = [
            $html ? '<b>🔔 New activity</b> — ' . $e($app) : '🔔 New activity — ' . $app,
            $label('What happened:') . ' ' . $e($this->humanizeAction((string) ($envelope['action'] ?? 'unknown'))),
            $label('Who:') . ' ' . $e($who),
        ];

        if (!empty($envelope['subject'])) {
            $lines[] = $label('About:') . ' ' . $e((string) $envelope['subject']);
        }

        if (!empty($envelope['details']) && is_array($envelope['details'])) {
            $lines[] = $label('Details:');
            foreach ($envelope['details'] as $key => $value) {
                $lines[] = ' • ' . $e($this->humanizeKey((string) $key) . ': ' . $value);
            }
        }

        $lines[] = $label('Where:') . ' ' . $e((string) ($envelope['ip'] ?? '—'))
            . ' · ' . $e((string) ($envelope['geo'] ?? 'Unknown location'));

        if (!empty($envelope['url'])) {
            $lines[] = $label('Page:') . ' ' . $e((string) $envelope['url']);
        }
        if (!empty($envelope['user_agent'])) {
            $lines[] = $label('Device:') . ' ' . $e(Str::limit((string) $envelope['user_agent'], 180));
        }

        $lines[] = $label('When:') . ' ' . $e((string) ($envelope['timestamp_local'] ?? now()->format('Y-m-d H:i:s T')))
            . ' (' . $e((string) ($envelope['timestamp'] ?? now()->toIso8601String())) . ')';

        $text = implode("\n", $lines);

        return Str::limit($text, self::MAX_LENGTH, '…');
    }

    /** Turn an audit action code ("shipment.created_by_user") into plain words. */
    private function humanizeAction(string $action): string
    {
        $action = trim($action);
        if ($action === '') {
            return 'Activity';
        }
        if (isset(self::ACTION_LABELS[$action])) {
            return self::ACTION_LABELS[$action];
        }
        $words = preg_replace('/[._\-]+/', ' ', $action) ?? $action;

        return $this->humanizeWords($words);
    }

    /** Turn a detail key ("tracking_number") into a readable label ("Tracking number"). */
    private function humanizeKey(string $key): string
    {
        $key = trim($key);
        if (isset(self::DETAIL_LABELS[$key])) {
            return self::DETAIL_LABELS[$key];
        }
        $words = preg_replace('/[._\-]+/', ' ', $key) ?? $key;

        return $this->humanizeWords($words);
    }

    /** Sentence-case words while keeping common acronyms and brand names intact. */
    private function humanizeWords(string $words): string
    {
        $known = [
            'api' => 'API', 'cod' => 'COD', 'fedex' => 'FedEx', 'id' => 'ID', 'ip' => 'IP',
            'mfa' => 'MFA', 'otp' => 'OTP', 'pdf' => 'PDF', 'pin' => 'PIN', 'pod' => 'POD',
            'sms' => 'SMS', 'telegram' => 'Telegram', 'url' => 'URL',
        ];
        $parts = [];
        foreach (preg_split('/\s+/', trim($words)) ?: [] as $index => $word) {
            $lower = strtolower($word);
            if ($lower === '') {
                continue;
            }
            $parts[] = $known[$lower] ?? ($index === 0 ? ucfirst($lower) : $lower);
        }

        return $parts !== [] ? implode(' ', $parts) : 'Activity';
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
