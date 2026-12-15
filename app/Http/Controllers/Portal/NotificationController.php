<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\UserNotification;
use App\Services\SmsService;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /** Channel master switches. Telegram is ops-only, so it is not user-managed (hidden in the UI). */
    private const CHANNEL_KEYS = ['in_app', 'email', 'sms'];

    /** Event groups shown in the preference matrix. */
    public const EVENT_KEYS = [
        'shipment_created',
        'status_change',
        'out_for_delivery',
        'delivered',
        'exception',
        'pod_uploaded',
        'ticket_reply',
    ];

    /** Topic presets: quick filters over notification types. */
    public const PRESETS = [
        'important' => ['exception', 'delivered', 'out_for_delivery'],
        'quiet' => ['delivered'],
        'all' => [],
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $type = trim((string) $request->query('type', ''));
        $preset = trim((string) $request->query('preset', ''));
        $unreadOnly = $request->boolean('unread');

        $query = $user->notifications();
        if ($preset !== '' && isset(self::PRESETS[$preset]) && self::PRESETS[$preset] !== []) {
            $query->whereIn('type', self::PRESETS[$preset]);
        } elseif ($type !== '') {
            $query->where('type', $type);
        }
        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        return view('user.notifications.index', [
            'notifications' => $query->paginate(20)->withQueryString(),
            'prefs' => $user->notificationPrefs(),
            'unread' => $user->notifications()->whereNull('read_at')->count(),
            'channelKeys' => self::CHANNEL_KEYS,
            'eventKeys' => self::EVENT_KEYS,
            'smsConfigured' => app(SmsService::class)->enabled(),
            'filterType' => $type,
            'filterPreset' => $preset,
            'filterUnread' => $unreadOnly,
            'types' => $user->notifications()->distinct()->orderBy('type')->pluck('type'),
            'presets' => self::PRESETS,
        ]);
    }

    public function read(Request $request, UserNotification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 403);
        $notification->forceFill(['read_at' => now()])->save();
        return back();
    }

    public function readAll(Request $request)
    {
        $request->user()->notifications()->whereNull('read_at')->update(['read_at' => now()]);
        return back()->with('success', 'All notifications marked read.');
    }

    /**
     * Save the preference matrix: one boolean per event × channel (keys like
     * `delivered_email`). The channel master switches (`in_app`, `email`, `sms`)
     * are derived as "any event enabled on that channel" so the matrix is the
     * single source of truth. The legacy row flag (`delivered`) is kept in sync
     * for older code paths. `telegram` is preserved untouched because per-user
     * Telegram delivery is not supported (alerts go to the operations chat), so
     * the UI hides that column instead of showing a no-op toggle.
     */
    public function prefs(Request $request)
    {
        $request->validate([
            'prefs' => ['nullable', 'array'],
            'email_digest_frequency' => ['nullable', 'in:immediate,daily,weekly,off'],
        ]);

        $user = $request->user();
        $prefs = $user->notificationPrefs();

        $freq = (string) $request->input('email_digest_frequency', $prefs['email_digest_frequency'] ?? 'immediate');
        $prefs['email_digest_frequency'] = in_array($freq, ['immediate', 'daily', 'weekly', 'off'], true) ? $freq : 'immediate';

        foreach (self::EVENT_KEYS as $event) {
            $any = false;
            foreach (self::CHANNEL_KEYS as $channel) {
                $cell = $event . '_' . $channel;
                $prefs[$cell] = $request->boolean('prefs.' . $cell);
                $any = $any || $prefs[$cell];
            }
            // Backwards-compatible row flag (used when a per-cell key is absent).
            $prefs[$event] = $any;
        }

        foreach (self::CHANNEL_KEYS as $channel) {
            $enabled = false;
            foreach (self::EVENT_KEYS as $event) {
                $enabled = $enabled || (bool) ($prefs[$event . '_' . $channel] ?? false);
            }
            $prefs[$channel] = $enabled;
        }

        // Ops-only Telegram preference: never overwrite from this form.
        $prefs['telegram'] = (bool) ($prefs['telegram'] ?? false);

        $user->forceFill(['notification_prefs' => $prefs])->save();
        AuditLog::record('notification_prefs.updated', $user);

        return back()->with('success', __('fedex.notify_saved'));
    }
}
