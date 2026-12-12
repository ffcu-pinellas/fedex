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
     * In-app notification (+ configured email/telegram fan-out).
     * Pass $emailVars to also send the matching email template.
     */
    public function push(?User $user, string $type, string $title, ?string $body = null, ?int $shipmentId = null, ?string $trackingNumber = null, array $emailVars = [], array $data = []): ?UserNotification
    {
        if (!$user) return null;
        $prefs = $user->notificationPrefs();
        $prefKey = self::PREF_KEYS[$type] ?? null;

        $note = null;
        if (($prefs['in_app'] ?? true) && ($prefKey === null || ($prefs[$prefKey] ?? true))) {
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

        if ($user->email && ($prefs['email'] ?? true) && ($prefKey === null || ($prefs[$prefKey] ?? true)) && $emailVars) {
            try {
                $this->mailer->sendTemplate($type === 'status_changed' ? 'status_changed' : $type, $user->email, $emailVars + [
                    'name' => $user->name,
                    'tracking_number' => $trackingNumber ?? $emailVars['tracking_number'] ?? '',
                ]);
            } catch (\Throwable $e) {
                Log::warning('notify email failed', ['error' => $e->getMessage()]);
            }
        }

        if (($prefs['telegram'] ?? false)) {
            $this->telegramEvent($type, $title . ($body ? "\n" . $body : ''));
        }

        return $note;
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

        // SMS (opt-in pref + Twilio configured in Settings → Sms)
        try {
            if ($shipment->user_id && $shipment->user) {
                $prefs = $shipment->user->notificationPrefs();
                if (($prefs['sms'] ?? false) && ($prefs['delivered'] ?? true) && in_array($type, ['delivered', 'exception'], true) && $shipment->user->phone) {
                    app(SmsService::class)->send($shipment->user->phone, $title . ' — ' . $vars['status'] . '. Track: ' . url('/portal/track?number=' . $shipment->tracking_number));
                }
            }
        } catch (\Throwable) {
        }

        $this->telegramEvent($type, $title . "\n" . ((string) $shipment->tracking_number) . ($body ? "\n" . $body : ''));
    }
}
