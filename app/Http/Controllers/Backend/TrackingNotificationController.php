<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\TrackingSubscription;
use App\Services\SmsService;
use App\Services\TrackingNotificationService;
use App\Services\TrackingSubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin controls for tracking notifications:
 *  - per-event + per-channel toggles, owner notification, delivered photo,
 *    delivery window and editable EN/ES templates (saved to Setting),
 *  - subscriber list with unsubscribe / remove,
 *  - "send test notification" e-mail.
 *
 * Mounted at /portal/admin/tracking-notifications by
 * routes/features/tracking_notify.php with the same guard style as the other
 * admin pages (auth + mfa + role:super_admin,admin).
 */
class TrackingNotificationController extends Controller
{
    public function __construct(
        private TrackingNotificationService $notifications,
        private TrackingSubscriptionService $subscriptions,
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $subscribers = TrackingSubscription::query()
            ->when($search !== '', function ($query) use ($search) {
                $term = '%' . $search . '%';
                $query->where(fn ($w) => $w->where('tracking_number', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            })
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.tracking-notifications.index', [
            'events' => TrackingNotificationService::EVENTS,
            'channels' => TrackingNotificationService::CHANNELS,
            'locales' => TrackingNotificationService::LOCALES,
            'enabledEvents' => $this->notifications->enabledEvents(),
            'enabledChannels' => $this->notifications->enabledChannels(),
            'ownerEnabled' => $this->notifications->ownerEnabled(),
            'photoEnabled' => $this->notifications->deliveredPhotoEnabled(),
            'windowStart' => $this->notifications->windowStart(),
            'windowEnd' => $this->notifications->windowEnd(),
            'windowPreview' => $this->notifications->formatWindow($this->notifications->windowStart(), $this->notifications->windowEnd()),
            'templates' => $this->notifications->templates(),
            'placeholders' => $this->notifications->placeholders(),
            'subscribers' => $subscribers,
            'smsConfigured' => app(SmsService::class)->enabled(),
            'search' => $search,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $eventKeys = TrackingNotificationService::EVENTS;
        $channelKeys = TrackingNotificationService::CHANNELS;

        $data = $request->validate([
            'events' => ['nullable', 'array'],
            'events.*' => ['in:' . implode(',', $eventKeys)],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['in:' . implode(',', $channelKeys)],
            'owner' => ['nullable', 'boolean'],
            'delivered_photo' => ['nullable', 'boolean'],
            'window_start' => ['required', 'string', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'window_end' => ['required', 'string', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'templates' => ['nullable', 'array'],
            'templates.*' => ['array'],
            'templates.*.en' => ['nullable', 'string', 'max:6000'],
            'templates.*.es' => ['nullable', 'string', 'max:6000'],
        ], [
            'window_start.regex' => __('tracking_notify.admin.window_invalid'),
            'window_end.regex' => __('tracking_notify.admin.window_invalid'),
        ]);

        $events = array_values(array_intersect($eventKeys, array_map('strval', (array) ($data['events'] ?? []))));
        $channels = array_values(array_intersect($channelKeys, array_map('strval', (array) ($data['channels'] ?? []))));
        $owner = $request->boolean('owner');
        $photo = $request->boolean('delivered_photo');
        $windowStart = $this->normalizeClock((string) $data['window_start']);
        $windowEnd = $this->normalizeClock((string) $data['window_end']);

        Setting::setValue('tracking_notify_events', implode(',', $events), 'string', 'tracking');
        Setting::setValue('tracking_notify_channels', implode(',', $channels), 'string', 'tracking');
        Setting::setValue('tracking_notify_owner', $owner ? '1' : '0', 'bool', 'tracking');
        Setting::setValue('tracking_notify_delivered_photo', $photo ? '1' : '0', 'bool', 'tracking');
        Setting::setValue('tracking_window_start', $windowStart, 'string', 'tracking');
        Setting::setValue('tracking_window_end', $windowEnd, 'string', 'tracking');

        $templates = (array) ($data['templates'] ?? []);
        $savedTemplates = [];
        foreach ($eventKeys as $event) {
            foreach (TrackingNotificationService::LOCALES as $locale) {
                if (! array_key_exists($locale, (array) ($templates[$event] ?? []))) {
                    continue;
                }
                // An empty textarea resets the event/locale back to the built-in default.
                $value = trim((string) $templates[$event][$locale]);
                Setting::setValue('tracking_msg_' . $event . '_' . $locale, $value, 'text', 'tracking');
                $savedTemplates[$event][$locale] = $value !== '';
            }
        }

        AuditLog::record('tracking_notify.settings_updated', null, [
            'events' => $events,
            'channels' => $channels,
            'owner' => $owner,
            'delivered_photo' => $photo,
            'window_start' => $windowStart,
            'window_end' => $windowEnd,
            'templates_customised' => $savedTemplates,
        ]);

        return redirect()
            ->route('admin.tracking-notifications.index')
            ->with('success', (string) __('tracking_notify.admin.saved'));
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'event' => ['required', 'in:' . implode(',', TrackingNotificationService::EVENTS)],
            'recipient' => ['required', 'email', 'max:255'],
            'locale' => ['nullable', 'in:en,es'],
        ]);

        $ok = $this->notifications->sendTest(
            (string) $data['event'],
            (string) $data['recipient'],
            $data['locale'] ?? null
        );

        AuditLog::record($ok ? 'tracking_notify.test_sent' : 'tracking_notify.test_failed', null, [
            'event' => $data['event'],
            'recipient' => $data['recipient'],
            'locale' => $data['locale'] ?? null,
        ]);

        return back()->with(
            $ok ? 'success' : 'error',
            $ok
                ? (string) __('tracking_notify.admin.test_sent', ['email' => $data['recipient']])
                : (string) __('tracking_notify.admin.test_failed')
        );
    }

    /** Disable a subscriber (keeps the row + history). */
    public function unsubscribeSubscriber(TrackingSubscription $subscription): RedirectResponse
    {
        $this->subscriptions->unsubscribe($subscription);

        AuditLog::record('tracking_notify.subscriber_unsubscribed', $subscription, [
            'tracking_number' => $subscription->tracking_number,
            'email' => $subscription->email,
            'phone' => $subscription->phone,
        ]);

        return back()->with('success', (string) __('tracking_notify.admin.sub_unsubscribed'));
    }

    /** Permanently remove a subscriber row (bypasses the disable-on-delete model hook). */
    public function destroySubscriber(TrackingSubscription $subscription): RedirectResponse
    {
        $payload = [
            'subscription_id' => $subscription->getKey(),
            'tracking_number' => $subscription->tracking_number,
            'email' => $subscription->email,
            'phone' => $subscription->phone,
        ];

        $this->subscriptions->remove($subscription);

        AuditLog::record('tracking_notify.subscriber_removed', null, $payload);

        return back()->with('success', (string) __('tracking_notify.admin.sub_removed'));
    }

    private function normalizeClock(string $value): string
    {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', trim($value), $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }

        return $value;
    }
}
