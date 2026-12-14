<?php

namespace App\Services;

use App\Mail\TrackingNotificationMail;
use App\Models\EmailLog;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\TrackingSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Event-driven tracking notifications ("picked up", "in transit", "out for
 * delivery", "delivered") for public subscribers and, optionally, the shipment
 * owner.
 *
 * Design notes:
 *  - One message per shipment + event + channel + recipient. The reservation is
 *    an insertOrIgnore into tracking_notification_log (unique index), so the
 *    observer path, the explicit Telegram hook (shipmentStatusChanged) and the
 *    TrackingEvent/status double-trigger can never send twice.
 *  - E-mail copy is editable per event + locale through tracking_msg_<event>_<en|es>
 *    with {{placeholders}}; SMS reuses the same template, stripped to plain text.
 *  - SMS is only sent when SmsService is actually configured; nothing is faked.
 *  - Delivered e-mail can attach the POD photo from the private "local" disk.
 *  - Tracking/claims/unsubscribe links are guaranteed in the rendered body even
 *    when an admin template omits them.
 */
class TrackingNotificationService
{
    public const EVENTS = ['picked_up', 'in_transit', 'out_for_delivery', 'delivered'];

    public const CHANNELS = ['email', 'sms'];

    public const LOCALES = ['en', 'es'];

    public const DEFAULT_EVENTS = self::EVENTS;

    public const DEFAULT_CHANNELS = ['email', 'sms'];

    public const DEFAULT_WINDOW_START = '11:00';

    public const DEFAULT_WINDOW_END = '15:00';

    public const WINDOW_PLACEHOLDERS = ['window', 'window_start', 'window_end'];

    // ------------------------------------------------------------------
    // Configuration (Setting keys; code-level sensible defaults)
    // ------------------------------------------------------------------

    /** @return array<int, string> */
    public function enabledEvents(): array
    {
        return $this->listOf(Setting::getValue('tracking_notify_events'), self::EVENTS, self::DEFAULT_EVENTS);
    }

    /** @return array<int, string> */
    public function enabledChannels(): array
    {
        return $this->listOf(Setting::getValue('tracking_notify_channels'), self::CHANNELS, self::DEFAULT_CHANNELS);
    }

    public function ownerEnabled(): bool
    {
        return $this->boolSetting('tracking_notify_owner', true);
    }

    public function deliveredPhotoEnabled(): bool
    {
        return $this->boolSetting('tracking_notify_delivered_photo', true);
    }

    public function windowStart(?Shipment $shipment = null): string
    {
        $override = $shipment ? $this->shipmentOverride($shipment, ['tracking_window_start', 'delivery_window_start', 'delivery_window_from', 'window_start']) : null;
        $value = $override ?: (string) Setting::getValue('tracking_window_start', self::DEFAULT_WINDOW_START);

        return $this->sanitizeClock($value, self::DEFAULT_WINDOW_START);
    }

    public function windowEnd(?Shipment $shipment = null): string
    {
        $override = $shipment ? $this->shipmentOverride($shipment, ['tracking_window_end', 'delivery_window_end', 'delivery_window_to', 'window_end']) : null;
        $value = $override ?: (string) Setting::getValue('tracking_window_end', self::DEFAULT_WINDOW_END);

        return $this->sanitizeClock($value, self::DEFAULT_WINDOW_END);
    }

    /** e.g. "11 a.m. and 3 p.m." */
    public function formatWindow(string $start, string $end): string
    {
        return $this->formatClock($start) . ' and ' . $this->formatClock($end);
    }

    /** "11:00" → "11 a.m.", "15:00" → "3 p.m.", "11:30" → "11:30 a.m." */
    public function formatClock(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        try {
            if (preg_match('/^(\d{1,2}):(\d{2})/', $value, $m) && (int) $m[1] <= 23 && (int) $m[2] <= 59) {
                $hour = (int) $m[1];
                $minute = (int) $m[2];
            } else {
                $parsed = \Carbon\Carbon::parse($value);
                $hour = (int) $parsed->format('G');
                $minute = (int) $parsed->format('i');
            }
        } catch (\Throwable) {
            return $value;
        }

        $hour12 = $hour % 12;
        if ($hour12 === 0) {
            $hour12 = 12;
        }
        $suffix = $hour >= 12 ? 'p.m.' : 'a.m.';

        return $minute === 0 ? "{$hour12} {$suffix}" : sprintf('%d:%02d %s', $hour12, $minute, $suffix);
    }

    // ------------------------------------------------------------------
    // Templates
    // ------------------------------------------------------------------

    public function templateFor(string $event, string $locale = 'en'): string
    {
        $locale = $this->normalizeLocale($locale);
        $stored = Setting::getValue('tracking_msg_' . $event . '_' . $locale);
        if (is_string($stored) && trim($stored) !== '') {
            return $stored;
        }

        return $this->defaultTemplate($event, $locale);
    }

    public function defaultTemplate(string $event, string $locale = 'en'): string
    {
        $locale = $this->normalizeLocale($locale);
        $key = 'tracking_notify.templates.' . $event;

        $template = trans($key, [], $locale);
        if (is_string($template) && $template !== '' && $template !== $key) {
            return $template;
        }
        $template = trans($key, [], 'en');
        if (is_string($template) && $template !== '' && $template !== $key) {
            return $template;
        }

        return '<p>Hello {{name}},</p><p>Your package <strong>{{tracking}}</strong> has an update: {{status}}.</p>'
            . '<p><a href="{{tracking_url}}">Track your package</a></p>';
    }

    /** @return array<string, array<string, string>> event => locale => template */
    public function templates(): array
    {
        $templates = [];
        foreach (self::EVENTS as $event) {
            foreach (self::LOCALES as $locale) {
                $templates[$event][$locale] = $this->templateFor($event, $locale);
            }
        }

        return $templates;
    }

    /** @return array<string, string> placeholder => human description */
    public function placeholders(): array
    {
        $keys = [
            'name', 'tracking', 'tracking_url', 'claims_url', 'unsubscribe_url', 'preferences_url',
            'window', 'window_start', 'window_end', 'status', 'event', 'location', 'service',
            'signed_by', 'signed_by_line', 'shipment_status', 'ship_url', 'ship_again_url', 'support_url',
        ];
        $out = [];
        foreach ($keys as $key) {
            $label = trans('tracking_notify.placeholders.' . $key, [], $this->normalizeLocale(app()->getLocale()));
            $out['{{' . $key . '}}'] = (is_string($label) && $label !== '' && $label !== 'tracking_notify.placeholders.' . $key) ? $label : $key;
        }

        return $out;
    }

    public function eventLabel(string $event, ?string $locale = null): string
    {
        $locale = $this->normalizeLocale($locale);
        $key = 'tracking_notify.events.' . $event;
        $label = trans($key, [], $locale);
        if (! is_string($label) || $label === '' || $label === $key) {
            $label = trans($key, [], 'en');
        }
        if (! is_string($label) || $label === '' || $label === $key) {
            $label = ucwords(str_replace('_', ' ', $event));
        }

        return $label;
    }

    /** Plain-text subject with {{placeholders}} (un-escaped, for mail headers). */
    public function renderSubject(string $event, array $vars, string $locale = 'en'): string
    {
        $locale = $this->normalizeLocale($locale);
        $key = 'tracking_notify.subjects.' . $event;
        $subject = trans($key, [], $locale);
        if (! is_string($subject) || $subject === '' || $subject === $key) {
            $subject = trans($key, [], 'en');
        }
        if (! is_string($subject) || $subject === '' || $subject === $key) {
            $subject = 'FedEx update — {{tracking}}';
        }

        return trim($this->replacePlaceholders($subject, $vars, false));
    }

    /**
     * Final branded HTML body. Appends the tracking CTA, subscriber unsubscribe
     * note and delivered "This wasn't delivered to me" claims link when the
     * (possibly admin-edited) template did not already include them.
     */
    public function renderEmailBody(string $event, array $vars, string $locale = 'en', ?TrackingSubscription $subscription = null): string
    {
        $locale = $this->normalizeLocale($locale);
        $html = $this->renderEventTemplate($event, $vars, $locale);

        $trackingUrl = (string) ($vars['tracking_url'] ?? '');
        if ($trackingUrl !== '' && ! str_contains($html, '/portal/track?number=')) {
            $html .= $this->ctaButton($trackingUrl, $locale);
        }

        if ($subscription !== null) {
            $unsubscribeUrl = (string) ($vars['unsubscribe_url'] ?? '');
            if ($unsubscribeUrl !== '' && ! str_contains($html, '/portal/track/unsubscribe/')) {
                $html .= '<p style="margin:22px 0 0;font-size:13px;line-height:1.5;color:#6b6b6b;">'
                    . $this->staticCopy('tracking_notify.email.unsubscribe_note', "You're receiving this because you signed up for tracking updates.", $locale)
                    . ' <a href="' . e($unsubscribeUrl) . '" style="color:#ff6200;text-decoration:underline;">'
                    . $this->staticCopy('tracking_notify.email.unsubscribe_link', 'Unsubscribe', $locale) . '</a>.</p>';
            }
        }

        if ($event === 'delivered' && ! str_contains($html, '/portal/claims/create')) {
            $claimsUrl = (string) ($vars['claims_url'] ?? '');
            if ($claimsUrl !== '') {
                $html .= '<p style="margin:18px 0 0;font-size:14px;line-height:1.5;color:#555555;">'
                    . $this->staticCopy('tracking_notify.email.claims_lead', 'Something not right with this delivery?', $locale)
                    . ' <a href="' . e($claimsUrl) . '" style="color:#ff6200;text-decoration:underline;">'
                    . $this->staticCopy('tracking_notify.email.claims_prompt', "This wasn't delivered to me", $locale) . '</a>.</p>';
            }
        }

        return app(MailerService::class)->branded($html, $this->renderSubject($event, $vars, $locale));
    }

    /** Short plain-text version for SMS, reusing the same editable template. */
    public function renderSms(string $event, array $vars, string $locale = 'en'): string
    {
        $locale = $this->normalizeLocale($locale);
        $html = $this->renderEventTemplate($event, $vars, $locale);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        $url = (string) ($vars['tracking_url'] ?? '');
        if ($url !== '' && ! str_contains($text, '/portal/track?number=')) {
            $text = trim($text . ' ' . $url);
        }

        return $this->limitSms($text, $url);
    }

    private function renderEventTemplate(string $event, array $vars, string $locale): string
    {
        $template = $this->templateFor($event, $locale);
        $isHtml = preg_match('/<[a-z][^>]*>/i', $template) === 1;
        if (! $isHtml) {
            // Plain-text template from the admin: escape and keep line breaks.
            $template = nl2br(e($template), false);
        }

        return $this->replacePlaceholders($template, $vars, true);
    }

    private function ctaButton(string $url, string $locale): string
    {
        return '<p style="margin:22px 0 8px;"><a href="' . e($url) . '" class="fdx-btn" style="display:inline-block;background-color:#ff6200;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:4px;">'
            . e($this->staticCopy('tracking_notify.email.track_cta', 'Track your package', $locale))
            . '</a></p>';
    }

    /**
     * Resolve a lang string, falling back to the built-in English copy when a
     * translation file is missing. Output is NOT escaped: callers only pass
     * trusted static lang copy (dynamic values are escaped separately).
     */
    private function staticCopy(string $key, string $fallback, string $locale): string
    {
        $value = trans($key, [], $locale);
        if (! is_string($value) || $value === '' || $value === $key) {
            $value = $fallback;
        }

        return $value;
    }

    private function replacePlaceholders(string $text, array $vars, bool $escape): string
    {
        $keys = [
            'name', 'tracking', 'tracking_url', 'claims_url', 'unsubscribe_url', 'preferences_url',
            'window', 'window_start', 'window_end', 'status', 'event', 'description', 'location',
            'service', 'signed_by', 'signed_by_line', 'shipment_status', 'ship_url', 'ship_again_url', 'support_url',
        ];
        $replace = [];
        foreach ($keys as $key) {
            $value = (string) ($vars[$key] ?? '');
            $replace['{{' . $key . '}}'] = $escape ? e($value) : $value;
        }

        return str_replace(array_keys($replace), array_values($replace), $text);
    }

    private function limitSms(string $text, string $url): string
    {
        $max = 320;
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        // Keep the tracking link intact when trimming a long template.
        $tail = '';
        $body = $text;
        if ($url !== '' && str_contains($text, $url)) {
            $body = trim(str_replace($url, '', $text));
            $tail = ' ' . $url;
        }
        $budget = max(40, $max - mb_strlen($tail) - 1);

        return rtrim(mb_substr($body, 0, $budget)) . '…' . $tail;
    }

    // ------------------------------------------------------------------
    // Event mapping
    // ------------------------------------------------------------------

    /** Map a tracking event type (or its public description) to one of the four notify events. */
    public function mapEvent(?string $type, ?string $description = null): ?string
    {
        $type = strtolower(trim((string) $type));
        $typeMap = [
            'picked_up' => 'picked_up',
            'pickedup' => 'picked_up',
            'in_transit' => 'in_transit',
            'moving' => 'in_transit',
            'transit' => 'in_transit',
            'arrived_facility' => 'in_transit',
            'departed_facility' => 'in_transit',
            'out_for_delivery' => 'out_for_delivery',
            'outfordelivery' => 'out_for_delivery',
            'delivered' => 'delivered',
        ];
        if (isset($typeMap[$type])) {
            return $typeMap[$type];
        }
        // Explicit non-notify scans never fall through to description matching
        // (e.g. an "exception" scan whose note mentions "delivered" or a hold).
        if (in_array($type, ['label_created', 'pickup_scheduled', 'exception', 'on_hold', 'returned', 'cancelled'], true)) {
            return null;
        }

        $text = strtolower(trim((string) $description));
        if ($text === '') {
            return null;
        }

        if (preg_match('/\b(out for delivery|on (a |the )?(fedex )?vehicle for delivery|on vehicle for delivery|with delivery courier)\b/', $text)) {
            return 'out_for_delivery';
        }
        if (preg_match('/\b(delivered|delivery completed|signed for by)\b/', $text)
            && ! preg_match('/\b(not|never|unable|attempted|failed|undelivered|return(ed)? to)\b/', $text)) {
            return 'delivered';
        }
        if (preg_match('/\b(picked up|picked-up|pickedup|pickup complete|collected)\b/', $text)) {
            return 'picked_up';
        }
        if (preg_match('/\b(in transit|departed|arrived|on the way|en route|moving|transferred)\b/', $text)) {
            return 'in_transit';
        }

        return null;
    }

    /** Map a shipment status change to one of the four notify events (or null). */
    public function mapStatus(?string $status): ?string
    {
        return match (strtolower(trim((string) $status))) {
            'picked_up' => 'picked_up',
            'in_transit' => 'in_transit',
            'out_for_delivery' => 'out_for_delivery',
            'delivered' => 'delivered',
            default => null,
        };
    }

    // ------------------------------------------------------------------
    // Variable building
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public function varsFor(Shipment $shipment, string $event, array $context = [], ?string $locale = null, array $overrides = []): array
    {
        $locale = $this->normalizeLocale($locale ?? app()->getLocale());
        $shipment->loadMissing(['service']);
        $signer = $event === 'delivered' ? $this->signerName($shipment) : '';

        return $this->composeVars((string) $shipment->tracking_number, $event, $locale, [
            'name' => (string) ($context['name'] ?? ($shipment->recipient_name ?: 'there')),
            'service' => (string) ($shipment->service?->name ?? ''),
            'location' => (string) ($context['location'] ?? ''),
            'description' => (string) ($context['description'] ?? ''),
            'signed_by' => $signer,
            'window_start' => $this->windowStart($shipment),
            'window_end' => $this->windowEnd($shipment),
            'shipment_status' => $shipment->statusLabel(),
        ], $overrides);
    }

    /** @return array<string, string> */
    private function composeVars(string $tracking, string $event, string $locale, array $info = [], array $overrides = []): array
    {
        $locale = $this->normalizeLocale($locale);
        $start = $this->sanitizeClock((string) ($info['window_start'] ?? $this->windowStart()), self::DEFAULT_WINDOW_START);
        $end = $this->sanitizeClock((string) ($info['window_end'] ?? $this->windowEnd()), self::DEFAULT_WINDOW_END);
        $signer = trim((string) ($info['signed_by'] ?? ''));

        $signedByLine = '';
        if ($event === 'delivered' && $signer !== '') {
            $line = trans('tracking_notify.email.signed_by_line', ['name' => $signer], $locale);
            if (is_string($line) && $line !== '' && $line !== 'tracking_notify.email.signed_by_line') {
                $signedByLine = ' ' . $line;
            } else {
                $signedByLine = ' Signed for by: ' . $signer . '.';
            }
        }

        $name = trim((string) ($info['name'] ?? ''));
        $label = $this->eventLabel($event, $locale);

        return array_merge([
            'name' => $name !== '' ? $name : 'there',
            'tracking' => $tracking,
            'tracking_url' => url('/portal/track?number=' . rawurlencode($tracking)),
            'claims_url' => $this->claimsUrl($tracking),
            'preferences_url' => url('/portal/notifications'),
            'unsubscribe_url' => url('/portal/notifications'),
            'support_url' => url('/portal/support'),
            'ship_url' => url('/portal/ship'),
            'ship_again_url' => url('/portal/ship'),
            'window' => $this->formatWindow($start, $end),
            'window_start' => $this->formatClock($start),
            'window_end' => $this->formatClock($end),
            'status' => $label,
            'event' => $label,
            'description' => (string) ($info['description'] ?? ''),
            'location' => (string) ($info['location'] ?? ''),
            'service' => (string) ($info['service'] ?? ''),
            'signed_by' => $signer,
            'signed_by_line' => $signedByLine,
            'shipment_status' => (string) ($info['shipment_status'] ?? $label),
        ], $overrides);
    }

    // ------------------------------------------------------------------
    // Notification dispatch
    // ------------------------------------------------------------------

    /** Send every due notification for one shipment + one of the four events. */
    public function notify(Shipment $shipment, string $event, array $context = []): void
    {
        $event = strtolower(trim($event));
        if (! in_array($event, self::EVENTS, true)) {
            return;
        }

        try {
            if (! in_array($event, $this->enabledEvents(), true)) {
                return;
            }
            $channels = $this->enabledChannels();
            if ($channels === []) {
                return;
            }

            $shipment->loadMissing(['user', 'service']);
            $emailOn = in_array('email', $channels, true);
            $smsOn = in_array('sms', $channels, true);

            $photo = ($event === 'delivered' && $emailOn) ? $this->podPhoto($shipment) : null;

            $subscriptions = TrackingSubscription::where('tracking_number', (string) $shipment->tracking_number)
                ->where('active', true)
                ->orderBy('id')
                ->get();

            foreach ($subscriptions as $subscription) {
                try {
                    $subEvents = $this->listOf($subscription->events, self::EVENTS, self::EVENTS);
                    if (! in_array($event, $subEvents, true)) {
                        continue;
                    }
                    $subChannels = $this->listOf($subscription->channels, self::CHANNELS, ['email']);
                    if ($subChannels === []) {
                        continue;
                    }

                    $locale = $this->recipientLocale($subscription, $shipment, 'subscriber');
                    $vars = $this->varsFor($shipment, $event, $context, $locale, [
                        'unsubscribe_url' => url('/portal/track/unsubscribe/' . $subscription->token),
                    ]);

                    if ($emailOn && in_array('email', $subChannels, true) && ! empty($subscription->email)) {
                        $this->notifyEmail($shipment, $event, (string) $subscription->email, 'subscriber', $subscription, $vars, $photo, $locale);
                    }
                    if ($smsOn && in_array('sms', $subChannels, true) && ! empty($subscription->phone)) {
                        $this->notifySms($shipment, $event, (string) $subscription->phone, 'subscriber', $subscription, $vars, $locale);
                    }
                } catch (\Throwable $e) {
                    Log::warning('tracking notification subscriber failed', [
                        'shipment_id' => $shipment->getKey(),
                        'event' => $event,
                        'error' => Str::limit($e->getMessage(), 200),
                    ]);
                }
            }

            // Owner e-mail is the only owner channel and is controlled by its own toggle.
            if ($this->ownerEnabled() && $emailOn) {
                try {
                    $ownerEmail = $this->ownerEmail($shipment);
                    if ($ownerEmail !== '') {
                        $locale = $this->recipientLocale(null, $shipment, 'owner');
                        $ownerName = $shipment->user?->name ?: ($shipment->guest_name ?: ($shipment->recipient_name ?: 'there'));
                        $vars = $this->varsFor($shipment, $event, $context, $locale, [
                            'name' => (string) $ownerName,
                            'unsubscribe_url' => url('/portal/notifications'),
                        ]);
                        $this->notifyEmail($shipment, $event, $ownerEmail, 'owner', null, $vars, $photo, $locale);
                    }
                } catch (\Throwable $e) {
                    Log::warning('tracking notification owner failed', [
                        'shipment_id' => $shipment->getKey(),
                        'event' => $event,
                        'error' => Str::limit($e->getMessage(), 200),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('tracking notification failed', [
                'shipment_id' => $shipment->getKey(),
                'event' => $event,
                'error' => Str::limit($e->getMessage(), 200),
            ]);
        }
    }

    /** Observer entry point: a TrackingEvent row was created. */
    public function handleTrackingEvent(TrackingEvent $event): void
    {
        try {
            $shipment = $event->relationLoaded('shipment') && $event->shipment
                ? $event->shipment
                : Shipment::find($event->shipment_id);
            if (! $shipment) {
                return;
            }

            $mapped = $this->mapEvent((string) $event->type, (string) ($event->remark_visible ?? ''));
            if ($mapped === null) {
                return;
            }

            $location = method_exists($event, 'locationLabel')
                ? $event->locationLabel()
                : trim(implode(', ', array_filter([$event->city, $event->state])));

            $this->notify($shipment, $mapped, [
                'description' => (string) ($event->remark_visible ?? ''),
                'location' => $location,
                'source' => 'tracking_event',
            ]);
        } catch (\Throwable $e) {
            Log::warning('tracking event observer failed', [
                'event_id' => $event->getKey(),
                'error' => Str::limit($e->getMessage(), 200),
            ]);
        }
    }

    /** Observer entry point: a Shipment row was updated (status / delivered_at). */
    public function handleShipmentUpdated(Shipment $shipment): void
    {
        try {
            $event = null;

            if ($shipment->wasChanged('status')) {
                $event = $this->mapStatus((string) $shipment->status);
            }
            if ($event === null && $shipment->wasChanged('delivered_at') && $shipment->delivered_at !== null && $shipment->status === 'delivered') {
                $event = 'delivered';
            }
            if ($event === null && $shipment->wasChanged('picked_up_at') && $shipment->picked_up_at !== null && $shipment->status === 'picked_up') {
                $event = 'picked_up';
            }
            if ($event === null) {
                return;
            }

            $this->notify($shipment, $event, ['source' => 'shipment_updated']);
        } catch (\Throwable $e) {
            Log::warning('shipment observer failed', [
                'shipment_id' => $shipment->getKey(),
                'error' => Str::limit($e->getMessage(), 200),
            ]);
        }
    }

    /**
     * Explicit status-change hook used by the Telegram bot (admin/Telegram
     * updates). The observer usually fires first; the dedupe log makes this a
     * harmless no-op in that case and the safety net if observers are absent.
     */
    public function shipmentStatusChanged(Shipment $shipment, ?string $oldStatus = null): void
    {
        try {
            $event = $this->mapStatus((string) $shipment->status);
            if ($event === null) {
                return;
            }
            $fresh = Shipment::find($shipment->getKey()) ?? $shipment;
            $this->notify($fresh, $event, ['source' => 'status_changed', 'old_status' => $oldStatus]);
        } catch (\Throwable $e) {
            Log::warning('tracking status hook failed', [
                'shipment_id' => $shipment->getKey(),
                'error' => Str::limit($e->getMessage(), 200),
            ]);
        }
    }

    // ------------------------------------------------------------------
    // Channels
    // ------------------------------------------------------------------

    private function notifyEmail(
        Shipment $shipment,
        string $event,
        string $recipient,
        string $audience,
        ?TrackingSubscription $subscription,
        array $vars,
        ?array $photo,
        string $locale,
    ): void {
        $recipient = mb_strtolower(trim($recipient));
        if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $reserved = $this->reserveDedupe($shipment, $event, 'email', $recipient, $subscription?->id, $audience);
        if ($reserved === null) {
            return; // already notified for this shipment + event + channel + recipient
        }

        $log = null;
        try {
            $subject = $this->renderSubject($event, $vars, $locale);
            $body = $this->renderEmailBody($event, $vars, $locale, $subscription);
            $log = $this->createEmailLog('tracking_notify_' . $event, $recipient, $subject, $body);
            $html = $log ? $this->withPixel($body, $log) : $body;
            $files = ($event === 'delivered' && $photo !== null) ? [$photo] : [];

            Mail::to($recipient)->send(new TrackingNotificationMail($subject, $html, $files));

            if ($log) {
                $log->forceFill(['status' => 'sent', 'error' => null])->save();
            }
            $this->finishDedupe($reserved, 'sent', null, [
                'email_log_id' => $log?->getKey(),
                'subject' => $subject,
                'attachments' => count($files),
            ]);
        } catch (\Throwable $e) {
            if ($log) {
                try {
                    $log->forceFill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250)])->save();
                } catch (\Throwable) {
                }
            }
            $this->finishDedupe($reserved, 'failed', Str::limit($e->getMessage(), 250));
            Log::warning('tracking notification email failed', [
                'shipment_id' => $shipment->getKey(),
                'event' => $event,
                'audience' => $audience,
                'error' => Str::limit($e->getMessage(), 200),
            ]);
        }
    }

    private function notifySms(
        Shipment $shipment,
        string $event,
        string $phone,
        string $audience,
        ?TrackingSubscription $subscription,
        array $vars,
        string $locale,
    ): void {
        $sms = app(SmsService::class);
        // Never fake SMS: if no provider is configured, skip without logging a
        // sent/failed row so a later configuration still gets future events.
        if (! $sms->enabled()) {
            return;
        }

        $phone = app(TrackingSubscriptionService::class)->normalizePhone($phone);
        if ($phone === '') {
            return;
        }

        $reserved = $this->reserveDedupe($shipment, $event, 'sms', $phone, $subscription?->id, $audience);
        if ($reserved === null) {
            return;
        }

        try {
            $text = $this->renderSms($event, $vars, $locale);
            $ok = $sms->send($phone, $text);
            $this->finishDedupe($reserved, $ok ? 'sent' : 'failed', $ok ? null : 'SMS provider rejected the message', [
                'chars' => mb_strlen($text),
            ]);
            if (! $ok) {
                Log::warning('tracking notification sms rejected', [
                    'shipment_id' => $shipment->getKey(),
                    'event' => $event,
                    'audience' => $audience,
                ]);
            }
        } catch (\Throwable $e) {
            $this->finishDedupe($reserved, 'failed', Str::limit($e->getMessage(), 250));
            Log::warning('tracking notification sms failed', [
                'shipment_id' => $shipment->getKey(),
                'event' => $event,
                'audience' => $audience,
                'error' => Str::limit($e->getMessage(), 200),
            ]);
        }
    }

    /** "Send test notification" from the admin page: current templates + sample data + e-mail log row. */
    public function sendTest(string $event, string $recipient, ?string $locale = null): bool
    {
        $event = strtolower(trim($event));
        if (! in_array($event, self::EVENTS, true)) {
            return false;
        }
        $recipient = mb_strtolower(trim($recipient));
        if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $locale = in_array($locale, self::LOCALES, true) ? $locale : $this->normalizeLocale(app()->getLocale());

        $tracking = '123456789012';
        $user = auth()->user();
        $vars = $this->composeVars($tracking, $event, $locale, [
            'name' => $user?->name ?: 'FedEx customer',
            'service' => 'FedEx Priority Overnight',
            'location' => 'Memphis, TN',
            'signed_by' => $event === 'delivered' ? 'J. Mounts' : '',
        ], [
            'unsubscribe_url' => url('/portal/notifications'),
            'preferences_url' => url('/portal/notifications'),
        ]);

        $log = null;
        try {
            $subject = '[Test] ' . $this->renderSubject($event, $vars, $locale);
            $body = $this->renderEmailBody($event, $vars, $locale, null);
            $log = $this->createEmailLog('tracking_notify_test', $recipient, $subject, $body);
            $html = $log ? $this->withPixel($body, $log) : $body;

            Mail::to($recipient)->send(new TrackingNotificationMail($subject, $html, []));

            if ($log) {
                $log->forceFill(['status' => 'sent', 'error' => null])->save();
            }

            return true;
        } catch (\Throwable $e) {
            if ($log) {
                try {
                    $log->forceFill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250)])->save();
                } catch (\Throwable) {
                }
            }
            Log::warning('tracking notification test email failed', [
                'event' => $event,
                'error' => Str::limit($e->getMessage(), 200),
            ]);

            return false;
        }
    }

    // ------------------------------------------------------------------
    // Dedupe log
    // ------------------------------------------------------------------

    /**
     * Atomically reserve the shipment+event+channel+recipient slot.
     *
     * @return int|false|null row id on success, false when the log is unavailable
     *                        (proceed without dedupe), null when already notified
     */
    private function reserveDedupe(
        Shipment $shipment,
        string $event,
        string $channel,
        string $recipient,
        ?int $subscriptionId,
        string $audience,
    ): int|false|null {
        $recipient = mb_strtolower(trim($recipient));
        $now = now();

        try {
            $inserted = DB::table('tracking_notification_log')->insertOrIgnore([
                'shipment_id' => $shipment->getKey(),
                'tracking_number' => (string) $shipment->tracking_number,
                'subscription_id' => $subscriptionId,
                'audience' => $audience,
                'event' => $event,
                'channel' => $channel,
                'recipient' => $recipient,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if (! $inserted) {
                return null;
            }

            $id = DB::table('tracking_notification_log')
                ->where('shipment_id', $shipment->getKey())
                ->where('event', $event)
                ->where('channel', $channel)
                ->where('recipient', $recipient)
                ->value('id');

            return $id !== null ? (int) $id : false;
        } catch (\Throwable $e) {
            Log::warning('tracking notification dedupe unavailable', [
                'shipment_id' => $shipment->getKey(),
                'event' => $event,
                'error' => Str::limit($e->getMessage(), 200),
            ]);

            return false;
        }
    }

    private function finishDedupe(int|false $id, string $status, ?string $error = null, array $meta = []): void
    {
        if (! is_int($id)) {
            return;
        }

        try {
            DB::table('tracking_notification_log')->where('id', $id)->update([
                'status' => $status,
                'error' => $error !== null ? Str::limit($error, 250) : null,
                'meta' => $meta !== [] ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'sent_at' => $status === 'sent' ? now() : null,
                'updated_at' => now(),
            ]);
        } catch (\Throwable) {
            // best-effort bookkeeping only.
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function createEmailLog(string $code, string $recipient, string $subject, string $body): ?EmailLog
    {
        try {
            $log = EmailLog::create([
                'template_code' => $code,
                'recipient' => $recipient,
                'subject' => $subject,
                'status' => 'queued',
                'token' => Str::random(48),
            ]);
            if ($log->exists) {
                try {
                    $log->forceFill(['body_html' => $body])->save();
                } catch (\Throwable) {
                    // body_html column missing on an old install: still send + track opens.
                }
            }

            return $log;
        } catch (\Throwable $e) {
            Log::warning('tracking notification email log failed', ['error' => Str::limit($e->getMessage(), 200)]);

            return null;
        }
    }

    /** Same open pixel as MailerService; the only network image in any outgoing mail. */
    private function withPixel(string $html, EmailLog $log): string
    {
        $pixel = '<img src="' . e($log->pixelUrl()) . '" width="1" height="1" alt="" style="display:none">';
        if (str_contains($html, '</body>')) {
            return str_replace('</body>', $pixel . '</body>', $html);
        }

        return $html . $pixel;
    }

    /** Read the POD photo from the private disk; never throws. */
    private function podPhoto(Shipment $shipment): ?array
    {
        try {
            if (! $this->deliveredPhotoEnabled()) {
                return null;
            }
            $path = trim((string) ($shipment->pod_photo_path ?? ''));
            if ($path === '') {
                return null;
            }
            $disk = Storage::disk('local');
            if (! $disk->exists($path)) {
                return null;
            }
            $data = $disk->get($path);
            if (! is_string($data) || $data === '') {
                return null;
            }
            $mime = 'image/jpeg';
            try {
                $detected = $disk->mimeType($path);
                if (is_string($detected) && $detected !== '') {
                    $mime = $detected;
                }
            } catch (\Throwable) {
            }
            $ext = match ($mime) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                default => 'jpg',
            };

            return [
                'data' => $data,
                'name' => 'delivery-photo-' . $shipment->tracking_number . '.' . $ext,
                'mime' => $mime,
            ];
        } catch (\Throwable $e) {
            Log::warning('tracking notification photo failed', [
                'shipment_id' => $shipment->getKey(),
                'error' => Str::limit($e->getMessage(), 200),
            ]);

            return null;
        }
    }

    /** Signed-by name: pod_by is now a nullable string name; legacy numeric ids resolve via podBy(). */
    private function signerName(Shipment $shipment): string
    {
        $raw = trim((string) ($shipment->pod_by ?? ''));
        if ($raw !== '' && ! ctype_digit($raw)) {
            return $raw;
        }

        $legacy = null;
        try {
            $legacy = $shipment->podBy?->name;
        } catch (\Throwable) {
        }
        $name = trim((string) ($legacy ?? ''));

        return $name !== '' ? $name : $raw;
    }

    private function ownerEmail(Shipment $shipment): string
    {
        $email = mb_strtolower(trim((string) ($shipment->user?->email ?: $shipment->guest_email)));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    private function recipientLocale(?TrackingSubscription $subscription, Shipment $shipment, string $audience): string
    {
        if ($subscription && in_array($subscription->locale, self::LOCALES, true)) {
            return $subscription->locale;
        }
        if ($audience === 'owner') {
            $preferred = $shipment->user?->preferred_locale;
            if (in_array($preferred, self::LOCALES, true)) {
                return $preferred;
            }
        }

        return $this->normalizeLocale(app()->getLocale());
    }

    private function claimsUrl(string $tracking): string
    {
        return url('/portal/claims/create?tracking=' . rawurlencode($tracking) . '&reason=not_delivered');
    }

    private function boolSetting(string $key, bool $default): bool
    {
        $raw = Setting::getValue($key);
        if ($raw === null) {
            return $default;
        }

        return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
    }

    private function normalizeLocale(?string $locale): string
    {
        return in_array($locale, self::LOCALES, true) ? (string) $locale : 'en';
    }

    /** Read a per-shipment window override if such a column ever exists. */
    private function shipmentOverride(Shipment $shipment, array $keys): ?string
    {
        foreach ($keys as $key) {
            try {
                $value = $shipment->getAttribute($key);
            } catch (\Throwable) {
                $value = null;
            }
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function sanitizeClock(string $value, string $default): string
    {
        $value = trim($value);
        if ($value === '') {
            return $default;
        }
        if (preg_match('/^(\d{1,2}):(\d{2})/', $value, $m) && (int) $m[1] <= 23 && (int) $m[2] <= 59) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }
        try {
            return \Carbon\Carbon::parse($value)->format('H:i');
        } catch (\Throwable) {
            return $default;
        }
    }

    /**
     * Parse a list stored as a JSON array, comma-separated string or PHP array.
     * null → defaults; an explicit empty value → [] (admin disabled everything).
     *
     * @param  array<int, string>  $allowed
     * @param  array<int, string>  $default
     * @return array<int, string>
     */
    private function listOf(mixed $value, array $allowed, array $default): array
    {
        if ($value === null) {
            return $default;
        }
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }
            if (str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                $value = is_array($decoded) ? $decoded : [];
            } else {
                $value = explode(',', $trimmed);
            }
        }
        if (! is_array($value)) {
            return $default;
        }
        $items = array_map(fn ($item): string => strtolower(trim((string) $item)), $value);

        return array_values(array_intersect($allowed, $items));
    }
}
