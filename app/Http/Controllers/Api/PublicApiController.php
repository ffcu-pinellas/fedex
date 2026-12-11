<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\PublicController;
use App\Models\Location;
use Illuminate\Http\Request;

class PublicApiController extends Controller
{
    public function track(string $number)
    {
        $shipment = PublicController::lookup($number);
        if (! $shipment) {
            return response()->json(['found' => false]);
        }
        return response()->json([
            'found' => true,
            'tracking_number' => $shipment->tracking_number,
            'status' => $shipment->status,
            'status_label' => $shipment->statusLabel(),
            'service' => $shipment->service?->name,
            'route' => $shipment->routeSummary(),
            'estimated_delivery' => $shipment->estimated_delivery_at?->toIso8601String(),
            'events' => $shipment->events->map(fn ($e) => [
                'type' => $e->typeLabel(),
                'location' => $e->locationLabel(),
                'at' => $e->event_at?->format('M j, Y g:i A'),
                'remark' => $e->remark_visible,
            ])->values(),
        ]);
    }

    public function locations(Request $request)
    {
        $query = Location::where('is_active', true)->orderBy('name');
        if ($request->filled('q')) {
            $q = trim($request->string('q'));
            $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%")->orWhere('state', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"));
        }
        return response()->json($query->take(20)->get(['id', 'code', 'name', 'type', 'city', 'state', 'postal_code', 'address', 'phone', 'hours']));
    }

    public function csrf(Request $request)
    {
        return response()->json(['token' => csrf_token()]);
    }
}
