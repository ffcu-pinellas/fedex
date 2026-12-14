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
        return view('user.dashboard', [
            'shipments' => Shipment::where('user_id', $user->id)->latest()->paginate(10),
            'activeCount' => Shipment::where('user_id', $user->id)->whereNotIn('status', ['delivered', 'cancelled', 'returned'])->count(),
            'deliveredCount' => Shipment::where('user_id', $user->id)->where('status', 'delivered')->count(),
            'tickets' => SupportTicket::where('user_id', $user->id)->latest()->take(5)->get(),
            'openClaims' => Claim::where('user_id', $user->id)->whereIn('status', ['open', 'in_review'])->count(),
            'incomingCount' => Shipment::where('user_id', '!=', $user->id)->where(fn ($w) => $w->where('recipient_email', $user->email)->orWhere('recipient_name', $user->name))->count(),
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
