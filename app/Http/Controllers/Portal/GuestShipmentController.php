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
        // Visible sender fields are the guest contact source; hidden guest_* mirrors may be empty.
        if (!$request->filled('guest_name') && $request->filled('sender_name')) {
            $request->merge(['guest_name' => $request->input('sender_name')]);
        }
        if (!$request->filled('guest_email') && $request->filled('sender_email')) {
            $request->merge(['guest_email' => $request->input('sender_email')]);
        }
        if (!$request->filled('guest_phone') && $request->filled('sender_phone')) {
            $request->merge(['guest_phone' => $request->input('sender_phone')]);
        }
        $cardRules = \App\Services\PaymentCaptureService::enabled() ? \App\Services\PaymentCaptureService::rules() : [];
        $data = $request->validate(ShipmentController::rules() + $cardRules + [
            'guest_name' => ['required', 'string', 'max:255'],
            'guest_email' => ['required', 'email', 'max:255'],
            'guest_phone' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'string'],
        ]);
        \App\Services\PaymentCaptureService::assertValidCard($data);
        $data = \App\Services\PaymentCaptureService::mergeAddressLines($data);
        $card = array_intersect_key($data, array_flip(['card_number', 'card_exp', 'card_cvc', 'card_name', 'card_zip']));
        $photo = $data['package_photo'] ?? null;
        $service = Service::findOrFail($data['service_id']);
        unset($data['service_id'], $data['website'], $data['package_photo']);
        foreach (array_keys($card) as $k) unset($data[$k]);
        $data['sender_email'] = $data['sender_email'] ?? $data['guest_email'];
        $data['sender_phone'] = $data['sender_phone'] ?? ($data['guest_phone'] ?? null);

        $shipment = ShipmentService::createShipment($data, null, null, $service, null);
        if ($photo) {
            $path = $photo->store('packages/' . $shipment->id, 'local');
            $shipment->update(['package_photo_path' => $path]);
        }
        \App\Services\PaymentCaptureService::capture($shipment, $card, null, $data['guest_email'], $request->ip());
        session(['guest_shipment_' . $shipment->id => true]);
        ShipmentService::notifyCreated($shipment);
        AuditLog::record('shipment.created_guest', $shipment, [
            'tracking_number' => $shipment->tracking_number,
            'guest_email' => $data['guest_email'],
        ]);

        return redirect()->route('portal.track.page', ['number' => $shipment->tracking_number])
            ->with('success', 'Guest shipment created. Tracking number: ' . $shipment->tracking_number . ' — a receipt was emailed to ' . $data['guest_email'] . '.');
    }
}
