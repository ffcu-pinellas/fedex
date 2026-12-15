<?php

namespace App\Services;

use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class MailerService
{
    /** Marker inside the branded wrapper; used to avoid wrapping a body twice. */
    public const BRAND_MARKER = 'fedex-email-wrapper';

    /** Default fallback copy when no editable template exists. */
    private const FALLBACKS = [
        'otp' => ['Your verification code', '<p>Hello {{name}},</p><p>Your verification code is <strong>{{code}}</strong>. It expires in {{minutes}} minutes.</p><p>If you did not request this, ignore this email.</p>'],
        'welcome' => ['Welcome to {{app_name}}', '<p>Hello {{name}},</p><p>Your account is ready. You can now create shipments and track packages.</p>'],
        'shipment_created' => ['Shipment created — {{tracking_number}}', '<p>Hello {{recipient_name}},</p><p>Your shipment <strong>{{tracking_number}}</strong> has been created ({{service}}).</p><p>Route: {{route}}</p>'],
        'status_changed' => ['Update on {{tracking_number}}: {{status}}', '<p>Hello,</p><p>Shipment <strong>{{tracking_number}}</strong> is now <strong>{{status}}</strong>.</p><p>{{location}} — {{event}}</p>'],
        'delivered' => ['Delivered: {{tracking_number}}', '<p>Your shipment <strong>{{tracking_number}}</strong> was delivered.</p>'],
        'exception' => ['Action needed: {{tracking_number}}', '<p>A delivery exception occurred on shipment <strong>{{tracking_number}}</strong>.</p><p>{{event}}</p>'],
        'ticket_reply' => ['Re: {{subject}}', '<p>Hello {{name}},</p><p>We replied to your support ticket:</p><blockquote>{{reply}}</blockquote>'],
        'password_reset' => ['Reset your password', '<p>Use this link to reset your password: {{url}}</p><p>It expires in {{minutes}} minutes.</p>'],
        'guest_created' => ['Your shipment is booked — {{tracking_number}}', '<p>Thank you. Your guest shipment <strong>{{tracking_number}}</strong> ({{service}}) has been created.</p><p>Track it any time on the tracking page.</p>'],
        'tracking_update' => ['Tracking update: {{tracking_number}}', '<p>Shipment <strong>{{tracking_number}}</strong> status: <strong>{{status}}</strong>.</p>'],
    ];

    public function chain(): array
    {
        $chain = (string) Setting::getValue('mail_chain', 'resend,brevo,smtp');
        $parts = array_filter(array_map('trim', explode(',', $chain)));
        return $parts ?: ['smtp'];
    }

    public function queueEnabled(): bool
    {
        return Setting::getValue('mail_queue_enabled', '0') === '1';
    }

    /**
     * Render + send (or queue) an email from an editable template.
     * Returns the EmailLog (null if recipient empty).
     */
    public function sendTemplate(string $code, string $recipient, array $vars = [], bool $forceQueue = false): ?EmailLog
    {
        $recipient = trim($recipient);
        if ($recipient === '') return null;

        [$subject, $body] = $this->render($code, $vars);
        // Brand the stored copy too, so email_logs rows and queued/drained mail
        // carry the FedEx header/footer. branded() is idempotent.
        $body = $this->branded($body, $subject);

        $log = EmailLog::create([
            'template_code' => $code,
            'recipient' => $recipient,
            'subject' => $subject,
            'status' => 'queued',
            'token' => Str::random(48),
        ]);

        if ($this->hasColumnBody()) {
            $log->forceFill(['body_html' => $body])->save();
        } else {
            // body stored until migration adds column; send immediately in that case
            return $this->deliver($log, $subject, $body);
        }

        if ($forceQueue || $this->queueEnabled()) {
            return $log;
        }
        return $this->deliver($log, $subject, $body);
    }

    public function sendPlain(string $recipient, string $subject, string $bodyHtml, string $code = 'plain', bool $forceQueue = false): ?EmailLog
    {
        $recipient = trim($recipient);
        if ($recipient === '') return null;
        $bodyHtml = $this->branded($bodyHtml, $subject);
        $log = EmailLog::create([
            'template_code' => $code,
            'recipient' => $recipient,
            'subject' => $subject,
            'status' => 'queued',
            'token' => Str::random(48),
        ]);
        if ($this->hasColumnBody()) {
            $log->forceFill(['body_html' => $bodyHtml])->save();
        }
        return ($forceQueue || $this->queueEnabled()) && $this->hasColumnBody()
            ? $log
            : $this->deliver($log, $subject, $bodyHtml);
    }

    /** Attempt delivery through the configured provider chain. */
    public function deliver(EmailLog $log, ?string $subject = null, ?string $body = null): EmailLog
    {
        $subject = $subject ?? $log->subject;
        $body = $body ?? ($this->hasColumnBody() ? (string) $log->body_html : '');
        if ($body === '') {
            $log->forceFill(['status' => 'failed', 'error' => 'Missing email body'])->save();
            return $log;
        }
        // Brand every outgoing body exactly once (queued rows / direct deliver()
        // callers / pre-branded bodies are all safe because of the marker check).
        $html = $this->withPixel($this->branded($body, $subject), $log);
        $errors = [];

        foreach ($this->chain() as $provider) {
            try {
                $ok = match ($provider) {
                    'resend' => $this->sendResend($log->recipient, $subject, $html),
                    'brevo' => $this->sendBrevo($log->recipient, $subject, $html),
                    default => $this->sendSmtp($log->recipient, $subject, $html),
                };
                if ($ok) {
                    $log->forceFill(['status' => 'sent', 'error' => null])->save();
                    return $log;
                }
                $errors[] = $provider . ': rejected';
            } catch (\Throwable $e) {
                $errors[] = $provider . ': ' . $e->getMessage();
                Log::warning('mail provider failed', ['provider' => $provider, 'error' => $e->getMessage()]);
            }
        }

        $log->forceFill(['status' => 'failed', 'error' => implode(' | ', $errors)])->save();
        return $log;
    }

    /** Drain queued mail (used by cron). Returns count processed. */
    public function drainQueue(int $limit = 50): int
    {
        $n = 0;
        $held = 0;
        EmailLog::where('status', 'queued')->orderBy('id')->limit($limit * 4)->get()->each(function ($log) use (&$n, &$held, $limit) {
            if ($this->digestHold($log)) {
                $held++;
                return;
            }
            if ($n >= $limit) {
                return;
            }
            $this->deliver($log);
            $n++;
        });
        return $n;
    }

    /**
     * Per-user email digest gating: a queued (non-transactional) email is
     * held until it is old enough for the recipient's frequency
     * (daily >= 24h, weekly >= 7d, off = held). Security/OTP/reset mail
     * always goes immediately. Guests (no user row) are immediate.
     */
    private function digestHold(EmailLog $log): bool
    {
        if (in_array((string) $log->template_code, ['otp', 'password_reset'], true)) {
            return false;
        }
        static $cache = [];
        $email = strtolower(trim((string) $log->recipient));
        if (! array_key_exists($email, $cache)) {
            $cache[$email] = \App\Models\User::whereRaw('LOWER(email) = ?', [$email])->first();
        }
        $user = $cache[$email];
        if (! $user) {
            return false;
        }
        $freq = (string) ($user->notificationPrefs()['email_digest_frequency'] ?? 'immediate');
        if ($freq === 'immediate' || $freq === '') {
            return false;
        }
        if ($freq === 'off') {
            return true;
        }
        $ageHours = $log->created_at ? $log->created_at->diffInHours(now(), true) : 0;

        return $freq === 'weekly' ? $ageHours < 24 * 7 : $ageHours < 24;
    }

    public function render(string $code, array $vars): array
    {
        $tpl = EmailTemplate::where('code', $code)->where('is_active', true)->first();
        if ($tpl) {
            return $tpl->render($vars);
        }
        [$subject, $body] = self::FALLBACKS[$code] ?? ['Notification', '<p>{{message}}</p>'];
        foreach ($vars as $k => $v) {
            $subject = str_replace('{{' . $k . '}}', (string) $v, $subject);
            $body = str_replace('{{' . $k . '}}', e((string) $v), $body);
        }
        return [$subject, $body];
    }

    /**
     * Wrap an HTML body / template fragment in the shared FedEx-styled e-mail
     * layout (resources/views/emails/fedex-layout.blade.php).
     *
     * Idempotent: a body that already carries the wrapper marker (e.g. rendered
     * by ShipmentDocumentService / TrackingNotificationService or re-delivered
     * from the queue) is returned untouched, so the header/footer never repeat.
     * A template failure falls back to the plain body so delivery is never blocked.
     */
    public function branded(string $body, string $title = 'FedEx'): string
    {
        if ($body === '' || str_contains($body, self::BRAND_MARKER)) {
            return $body;
        }

        try {
            return view('emails.fedex-layout', [
                'content' => $body,
                'title' => $title !== '' ? $title : 'FedEx',
                'lang' => app()->getLocale(),
                'homeUrl' => url('/'),
                'supportUrl' => url('/portal/support'),
                'trackUrl' => url('/portal/track'),
                'shipUrl' => url('/portal/ship'),
            ])->render();
        } catch (\Throwable $e) {
            Log::warning('email branding failed', ['error' => $e->getMessage()]);

            return $body;
        }
    }

    private function withPixel(string $body, EmailLog $log): string
    {
        $pixel = '<img src="' . e($log->pixelUrl()) . '" width="1" height="1" alt="" style="display:none">';
        if (str_contains($body, '</body>')) {
            return str_replace('</body>', $pixel . '</body>', $body);
        }
        return $body . $pixel;
    }

    private function fromAddress(): string
    {
        return (string) (Setting::getValue('mail_from_address', '') ?: config('mail.from.address') ?: 'no-reply@fedex.local');
    }

    private function fromName(): string
    {
        return (string) (Setting::getValue('mail_from_name', '') ?: config('mail.from.name') ?: config('app.name'));
    }

    private function sendResend(string $to, string $subject, string $html): bool
    {
        $key = (string) Setting::getValue('resend_api_key', '');
        if ($key === '') return false;
        $resp = Http::withToken($key)->acceptJson()->post('https://api.resend.com/emails', [
            'from' => $this->fromName() . ' <' . $this->fromAddress() . '>',
            'to' => [$to],
            'subject' => $subject,
            'html' => $html,
        ]);
        return $resp->successful();
    }

    private function sendBrevo(string $to, string $subject, string $html): bool
    {
        $key = (string) Setting::getValue('brevo_api_key', '');
        if ($key === '') return false;
        $resp = Http::withHeaders(['api-key' => $key])->acceptJson()->post('https://api.brevo.com/v3/smtp/email', [
            'sender' => ['email' => $this->fromAddress(), 'name' => $this->fromName()],
            'to' => [['email' => $to]],
            'subject' => $subject,
            'htmlContent' => $html,
        ]);
        return $resp->successful();
    }

    private function sendSmtp(string $to, string $subject, string $html): bool
    {
        Mail::html($html, function ($m) use ($to, $subject) {
            $m->to($to)->subject($subject);
        });
        return true;
    }

    private function hasColumnBody(): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                $has = \Illuminate\Support\Facades\Schema::hasColumn('email_logs', 'body_html');
            } catch (\Throwable) {
                $has = false;
            }
        }
        return $has;
    }

    /** Seed editable templates for all lifecycle codes. */
    public function seedTemplates(): void
    {
        foreach (self::FALLBACKS as $code => [$subject, $body]) {
            EmailTemplate::updateOrCreate(
                ['code' => $code],
                ['name' => ucwords(str_replace('_', ' ', $code)), 'subject' => $subject, 'body_html' => $body, 'is_active' => true]
            );
        }
    }
}
