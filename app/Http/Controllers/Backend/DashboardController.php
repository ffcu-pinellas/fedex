<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\PaymentCapture;
use App\Models\PendingAction;
use App\Models\SearchLog;
use App\Models\Shipment;
use App\Models\SupportTicket;
use App\Models\TrackingNumber;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $labels = [];
        $counts = [];
        $revenueByDay = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::today()->subDays($i);
            $labels[] = $day->format('D d M');
            $counts[] = Shipment::whereDate('created_at', $day)->count();
            $revenueByDay[] = round((float) Shipment::whereDate('created_at', $day)->sum('rate_amount'), 2);
        }
        $statusBreakdown = Shipment::query()
            ->select('status', DB::raw('COUNT(*) as c'))
            ->groupBy('status')->pluck('c', 'status')->all();
        $topSearches = SearchLog::query()
            ->select('query', DB::raw('COUNT(*) as c'))
            ->groupBy('query')->orderByDesc('c')->take(8)->get();

        return view('admin.dashboard', [
            'totalShipments' => Shipment::count(),
            'inTransit' => Shipment::whereIn('status', ['picked_up', 'in_transit', 'out_for_delivery'])->count(),
            'deliveredToday' => Shipment::where('status', 'delivered')->whereDate('delivered_at', Carbon::today())->count(),
            'exceptions' => Shipment::where('status', 'exception')->count(),
            'availableNumbers' => TrackingNumber::where('status', 'available')->count(),
            'invalidNumbers' => TrackingNumber::whereIn('status', ['invalid', 'void'])->count(),
            'customers' => User::where('role', 'user')->count(),
            'officers' => User::where('role', 'officer')->count(),
            'openTickets' => SupportTicket::where('status', 'open')->count(),
            'openClaims' => Claim::whereIn('status', ['open', 'in_review'])->count(),
            'pendingPayments' => PaymentCapture::where('status', 'pending_manual')->count(),
            // Approvals inbox (recommendation 1.7): actionable pending vs expired-open rows.
            'approvalsPending' => PendingAction::where('status', 'pending')
                ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count(),
            'approvalsExpired' => PendingAction::where('status', 'pending')
                ->whereNotNull('expires_at')->where('expires_at', '<=', now())->count(),
            'recentClaims' => Claim::with('user')->latest()->take(5)->get(),
            'revenue' => (float) Shipment::whereNotNull('rate_amount')->sum('rate_amount'),
            'labels' => $labels,
            'counts' => $counts,
            'revenueByDay' => $revenueByDay,
            'statusBreakdown' => $statusBreakdown,
            'topSearches' => $topSearches,
            'recentShipments' => Shipment::with(['user', 'service'])->latest()->take(10)->get(),
            'recentAudit' => AuditLog::with('user')->latest()->take(10)->get(),
            'stuckShipments' => Shipment::whereIn('status', ['picked_up', 'in_transit'])
                ->where('created_at', '<', Carbon::now()->subHours(48))
                ->latest()->take(5)->get(),
        ]);
    }
}
