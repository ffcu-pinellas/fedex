<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\UserNotification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    private const PREF_KEYS = [
        'in_app', 'email', 'telegram',
        'shipment_created', 'status_change', 'out_for_delivery', 'delivered', 'exception', 'ticket_reply', 'pod_uploaded',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        return view('user.notifications.index', [
            'notifications' => $user->notifications()->paginate(20),
            'prefs' => $user->notificationPrefs(),
            'unread' => $user->notifications()->whereNull('read_at')->count(),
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

    public function prefs(Request $request)
    {
        $data = $request->validate(['prefs' => ['nullable', 'array']]);
        $prefs = $request->user()->notificationPrefs();
        foreach (self::PREF_KEYS as $key) {
            $prefs[$key] = $request->boolean('prefs.' . $key);
        }
        $request->user()->forceFill(['notification_prefs' => $prefs])->save();
        AuditLog::record('notification_prefs.updated', $request->user());
        return back()->with('success', 'Notification preferences saved.');
    }
}
