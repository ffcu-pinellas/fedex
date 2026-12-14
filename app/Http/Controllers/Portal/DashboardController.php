<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Models\Shipment;
use App\Models\SupportTicket;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function user(Request $request)
    {
        $user = $request->user();

        $incomingQuery = fn () => Shipment::where('user_id', '!=', $user->id)
            ->where(fn ($w) => $w->where('recipient_email', $user->email)->orWhere('recipient_name', $user->name));

        // Billing figures are optional: the billing module may be deployed separately.
        $unpaidCount = 0;
        $unpaidTotal = 0.0;
        if (class_exists(\App\Models\Invoice::class)) {
            try {
                $unpaidCount = (int) \App\Models\Invoice::where('user_id', $user->id)->where('status', 'unpaid')->count();
                $unpaidTotal = (float) \App\Models\Invoice::where('user_id', $user->id)->where('status', 'unpaid')->sum('total');
            } catch (\Throwable) {
                // billing tables not migrated yet — show zeros.
            }
        }

        return view('user.dashboard', [
            'shipments' => Shipment::where('user_id', $user->id)->latest()->paginate(10),
            'activeCount' => Shipment::where('user_id', $user->id)->whereNotIn('status', ['delivered', 'cancelled', 'returned'])->count(),
            'deliveredCount' => Shipment::where('user_id', $user->id)->where('status', 'delivered')->count(),
            'tickets' => SupportTicket::where('user_id', $user->id)->latest()->take(5)->get(),
            'openClaims' => Claim::where('user_id', $user->id)->whereIn('status', ['open', 'in_review'])->count(),
            'incomingCount' => $incomingQuery()->count(),
            'incomingShipments' => $incomingQuery()->with('service')->latest()->take(3)->get(),
            'openTickets' => SupportTicket::where('user_id', $user->id)->where('status', 'open')->count(),
            'unpaidCount' => $unpaidCount,
            'unpaidTotal' => $unpaidTotal,
            'unreadNotifications' => $user->notifications()->whereNull('read_at')->count(),
        ]);
    }

    public function officer(Request $request)
    {
        $user = $request->user();
        $base = $user->isAdmin()
            ? Shipment::query()
            : Shipment::where('officer_id', $user->id);
        return view('officer.dashboard', [
            'assignedCount' => (clone $base)->count(),
            'inTransit' => (clone $base)->whereIn('status', ['picked_up', 'in_transit', 'out_for_delivery'])->count(),
            'exceptions' => (clone $base)->where('status', 'exception')->count(),
            'deliveredToday' => (clone $base)->where('status', 'delivered')->whereDate('delivered_at', today())->count(),
            'shipments' => (clone $base)->with(['user', 'service'])->latest()->paginate(15),
        ]);
    }
}
