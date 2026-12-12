<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\Setting;
use App\Services\ShipmentService;
use Illuminate\Http\Request;

class GuestShipmentController extends Controller
{
    public function create(Request $request)
    {
        if (Setting::getValue('guest_shipping', '1') !== '1') {
            return redirect()->route('portal.login')->with('error', 'Guest shipping is currently disabled. Please sign in to create a shipment.');
        }
        if ($request->user()) {
            return redirect()->route('portal.ship.create');
        }
        return view('public.guest-ship', [
            'services' => Service::where('is_active', true)->orderBy('sort_order')->get(),
            'user' => null,
            'prefill' => [],
            'addresses' => collect(),
            'insuranceRatePercent' => (float) (Setting::getValue('insurance_rate_percent', '2') ?: 2),
        ]);
    }

    public function quotePublic(Request $request)
    {
        if (Setting::getValue('guest_shipping', '1') !== '1') {
            return response()->json(['message' => 'Guest shipping is disabled.'], 403);
        }
        // Reuse the account quote logic.
        return app(ShipmentController::class)->quote($request);
    }

    public function store(Request $request)
    {
        if (Setting::getValue('guest_shipping', '1') !== '1') {
            return redirect()->route('portal.login')->with('error', 'Guest shipping is currently disabled.');
        }
        // Honeypot (bots fill hidden field).
        if ($request->filled('website')) {
            return redirect()->route('portal.ship.guest.create')->with('error', 'Submission rejected.');
        }
        $data = $request->validate(ShipmentController::rules() + [
            'guest_name' => ['required', 'string', 'max:255'],
            'guest_email' => ['required', 'email', 'max:255'],
            'guest_phone' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'string'],
        ]);
        $service = Service::findOrFail($data['service_id']);
        unset($data['service_id'], $data['website']);
        $data['sender_email'] = $data['sender_email'] ?? $data['guest_email'];
        $data['sender_phone'] = $data['sender_phone'] ?? ($data['guest_phone'] ?? null);

        $shipment = ShipmentService::createShipment($data, null, null, $service, null);
        ShipmentService::notifyCreated($shipment);
        AuditLog::record('shipment.created_guest', $shipment, [
            'tracking_number' => $shipment->tracking_number,
            'guest_email' => $data['guest_email'],
        ]);

        return redirect()->route('portal.track.page', ['number' => $shipment->tracking_number])
            ->with('success', 'Guest shipment created. Tracking number: ' . $shipment->tracking_number . ' — a receipt was emailed to ' . $data['guest_email'] . '.');
    }
}
