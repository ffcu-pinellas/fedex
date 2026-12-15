<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Log;

class NotifyService
{
    /** Map internal event types to preference keys. */
    private const PREF_KEYS = [
        'shipment_created' => 'shipment_created',
        'guest_created' => 'shipment_created',
        'status_changed' => 'status_change',
        'out_for_delivery' => 'out_for_delivery',
        'delivered' => 'delivered',
        'exception' => 'exception',
        'returned' => 'exception',
        'on_hold' => 'status_change',
        'pod_uploaded' => 'pod_uploaded',
        'ticket_reply' => 'ticket_reply',
        'ticket_new' => 'ticket_reply',
    ];

    public function __construct(
        private MailerService $mailer,
        private TelegramService $telegram,
    ) {}

    /**
     * In-app notification (+ configured email/SMS/telegram fan-out).
     * Pass $emailVars to also send the matching email template.
     *
     * Channel routing honours the preference matrix: a channel is used only
     * when the channel master switch is on AND the event's own cell for that
     * channel is on (falling back to the legacy per-event flag / default when
     * no cell has been saved yet).
     */
    public function push(?User $user, string $type, string $title, ?string $body = null, ?int $shipmentId = null, ?string $trackingNumber = null, array $emailVars = [], array $data = []): ?UserNotification
    {
        if (!$user) return null;
        $prefs = $user->notificationPrefs();
        $prefKey = self::PREF_KEYS[$type] ?? null;

        $note = null;
        if ($this->allows($prefs, $prefKey, 'in_app')) {
            $note = UserNotification::create([
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'shipment_id' => $shipmentId,
                'tracking_number' => $trackingNumber,
                'data' => $data ?: null,
            ]);
        }

        if ($user->email && $emailVars && $this->allows($prefs, $prefKey, 'email')) {
            try {
                // Digest frequencies hold non-transactional email in the queue
                // until cron's mail_drain releases it (see MailerService::drainQueue).
                $freq = (string) ($prefs['email_digest_frequency'] ?? 'immediate');
                $bypass = in_array($type, ['otp', 'password_reset', 'security'], true);
                $this->mailer->sendTemplate($type === 'status_changed' ? 'status_changed' : $type, $user->email, $emailVars + [
                    'name' => $user->name,
                    'tracking_number' => $trackingNumber ?? $emailVars['tracking_number'] ?? '',
                ], $freq !== 'immediate' && $freq !== '' && ! $bypass);
            } catch (\Throwable $e) {
                Log::warning('notify email failed', ['error' => $e->getMessage()]);
            }
        }

        // SMS is opt-in per event (channel switch + event cell) and needs a phone on file.
        if ($user->phone && $this->allows($prefs, $prefKey, 'sms')) {
            try {
                app(SmsService::class)->send($user->phone, $title . ($body ? ' — ' . $body : ''));
            } catch (\Throwable $e) {
                Log::warning('notify sms failed', ['error' => $e->getMessage()]);
            }
        }

        // Per-user Telegram preference is ops-only (not shown in the UI); kept for backwards compatibility.
        if (($prefs['telegram'] ?? false)) {
            $this->telegramEvent($type, $title . ($body ? "\n" . $body : ''));
        }

        return $note;
    }

    /**
     * Is a channel allowed for this event? Channel master switch + event cell
     * (`event_channel`), falling back to the legacy event flag when unset.
     */
    private function allows(array $prefs, ?string $prefKey, string $channel): bool
    {
        $channelOn = (bool) ($prefs[$channel] ?? in_array($channel, ['in_app', 'email'], true));
        if (!$channelOn) {
            return false;
        }
        if ($prefKey === null) {
            return true;
        }
        $cell = $prefKey . '_' . $channel;
        if (array_key_exists($cell, $prefs)) {
            return (bool) $prefs[$cell];
        }

        return (bool) ($prefs[$prefKey] ?? true);
    }

    /** Notify all admins (in-app). Optionally telegram. */
    public function pushAdmins(string $type, string $title, ?string $body = null, bool $telegram = false): void
    {
        User::whereIn('role', ['super_admin', 'admin'])->where('is_active', true)->get()->each(function ($admin) use ($type, $title, $body) {
            $this->push($admin, $type, $title, $body);
        });
        if ($telegram) {
            $this->telegramEvent($type, $title . ($body ? "\n" . $body : ''));
        }
    }

    /** Send to the configured ops Telegram chat(s) when the event is enabled. */
    public function telegramEvent(string $event, string $text): bool
    {
        if (!$this->telegram->enabled()) return false;
        $events = array_filter(array_map('trim', explode(',', (string) Setting::getValue('telegram_events', ''))));
        if ($events && !in_array($event, $events, true) && !in_array('*', $events, true)) return false;
        try {
            return $this->telegram->send($text);
        } catch (\Throwable $e) {
            Log::warning('telegram notify failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /** Send to the configured ops Telegram chat(s) when the event is enabled (HTML parse mode). */
    public function telegramEventHtml(string $event, string $html): bool
    {
        if (!$this->telegram->enabled()) return false;
        $events = array_filter(array_map('trim', explode(',', (string) Setting::getValue('telegram_events', ''))));
        if ($events && !in_array($event, $events, true) && !in_array('*', $events, true)) return false;
        try {
            return $this->telegram->sendHtml($html) !== null;
        } catch (\Throwable $e) {
            Log::warning('telegram notify failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /** Lifecycle helper used by shipment controllers/services. */
    public function shipmentEvent(object $shipment, string $type, string $title, ?string $body = null, array $extraVars = []): void
    {
        $vars = array_merge([
            'tracking_number' => (string) $shipment->tracking_number,
            'status' => $shipment->statusLabel(),
            'recipient_name' => (string) ($shipment->recipient_name ?? ''),
            'service' => $shipment->service?->name ?? '',
            'route' => method_exists($shipment, 'routeSummary') ? $shipment->routeSummary() : '',
            'event' => $body ?? '',
            'location' => '',
        ], $extraVars);

        if (!empty($shipment->user_id)) {
            $owner = User::find($shipment->user_id);
            if ($owner) {
                $emailCode = match ($type) {
                    'delivered' => 'delivered',
                    'exception' => 'exception',
                    default => 'status_changed',
                };
                // push() maps type->template by same name; status_changed template exists.
                $this->push($owner, $type, $title, $body, (int) $shipment->id, (string) $shipment->tracking_number, $vars);
            }
        }

        // Tracking subscribers (guest/public followers)
        $emails = [];
        if (!empty($shipment->guest_email)) $emails[] = $shipment->guest_email;
        if (!empty($shipment->recipient_email)) $emails[] = $shipment->recipient_email;
        try {
            foreach (\App\Models\TrackingSubscription::where('tracking_number', (string) $shipment->tracking_number)->pluck('email') as $subEmail) {
                $emails[] = $subEmail;
            }
        } catch (\Throwable) {
        }
        foreach (array_unique($emails) as $email) {
            try {
                $this->mailer->sendTemplate('tracking_update', $email, $vars);
            } catch (\Throwable $e) {
                Log::warning('tracking subscriber mail failed', ['error' => $e->getMessage()]);
            }
        }

        // SMS fan-out for the owner is handled inside push() (per-event preference matrix).

        $this->telegramEvent($type, $title . "\n" . ((string) $shipment->tracking_number) . ($body ? "\n" . $body : ''));
    }
}
