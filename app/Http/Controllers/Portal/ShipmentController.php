<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Service;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Services\ShipmentService;
use Illuminate\Http\Request;

class ShipmentController extends Controller
{
    public function create(Request $request)
    {
        $services = Service::where('is_active', true)->orderBy('sort_order')->get();
        $quote = null;
        if ($request->filled(['service_id', 'weight_kg'])) {
            $service = $services->firstWhere('id', (int) $request->integer('service_id'));
            if ($service) {
                $quote = ShipmentService::estimateRate($service, (float) $request->input('weight_kg'), $request->input('length_cm'), $request->input('width_cm'), $request->input('height_cm'));
            }
        }
        return view('user.ship', [
            'services' => $services,
            'quote' => $quote,
            'user' => $request->user(),
        ]);
    }

    public function quote(Request $request)
    {
        $data = $request->validate([
            'service_id' => ['required', 'exists:services,id'],
            'weight_kg' => ['required', 'numeric', 'min:0.01'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'packages' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $service = Service::findOrFail($data['service_id']);
        $rate = ShipmentService::estimateRate($service, (float) $data['weight_kg'], $data['length_cm'] ?? null, $data['width_cm'] ?? null, $data['height_cm'] ?? null) * max(1, (int) ($data['packages'] ?? 1));
        return response()->json([
            'rate' => round($rate, 2),
            'formatted' => '$' . number_format($rate, 2),
            'service' => $service->name,
            'estimated_days' => $service->estimated_days,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'service_id' => ['required', 'exists:services,id'],
            'sender_name' => ['required', 'string', 'max:255'],
            'sender_address' => ['nullable', 'string', 'max:255'],
            'sender_city' => ['nullable', 'string', 'max:100'],
            'sender_state' => ['nullable', 'string', 'max:50'],
            'sender_postal' => ['nullable', 'string', 'max:20'],
            'sender_country' => ['nullable', 'string', 'max:2'],
            'sender_phone' => ['nullable', 'string', 'max:30'],
            'sender_email' => ['nullable', 'email', 'max:255'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_address' => ['nullable', 'string', 'max:255'],
            'recipient_city' => ['nullable', 'string', 'max:100'],
            'recipient_state' => ['nullable', 'string', 'max:50'],
            'recipient_postal' => ['nullable', 'string', 'max:20'],
            'recipient_country' => ['nullable', 'string', 'max:2'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'recipient_email' => ['nullable', 'email', 'max:255'],
            'weight_kg' => ['required', 'numeric', 'min:0.01'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'packages' => ['nullable', 'integer', 'min:1', 'max:100'],
            'declared_value' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $service = Service::findOrFail($data['service_id']);
        unset($data['service_id']);
        $shipment = ShipmentService::createShipment($data, $request->user(), null, $service, $request->user());
        AuditLog::record('shipment.created_by_user', $shipment, ['tracking_number' => $shipment->tracking_number]);
        return redirect()->route('portal.track.page', ['number' => $shipment->tracking_number])
            ->with('success', 'Shipment created. Tracking number: ' . $shipment->tracking_number);
    }

    public function mine(Request $request)
    {
        return view('user.shipments', [
            'shipments' => Shipment::where('user_id', $request->user()->id)->with('service')->latest()->paginate(15),
        ]);
    }

    public function showMine(Request $request, Shipment $shipment)
    {
        abort_unless($shipment->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $shipment->load(['service', 'officer', 'events.scanner', 'events.location']);
        return view('user.shipment-show', ['shipment' => $shipment]);
    }

    public function officerIndex(Request $request)
    {
        $query = $request->user()->isAdmin()
            ? Shipment::query()
            : Shipment::where('officer_id', $request->user()->id);
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        if ($request->filled('q')) {
            $q = trim($request->string('q'));
            $query->where(fn ($w) => $w->where('tracking_number', 'like', "%{$q}%")->orWhere('recipient_name', 'like', "%{$q}%"));
        }
        return view('officer.shipments', [
            'shipments' => $query->with(['user', 'service'])->latest()->paginate(15)->withQueryString(),
            'statuses' => Shipment::STATUSES,
        ]);
    }

    public function officerShow(Request $request, Shipment $shipment)
    {
        abort_unless($request->user()->isAdmin() || $shipment->officer_id === $request->user()->id, 403);
        $shipment->load(['user', 'service', 'events.scanner', 'events.location']);
        return view('officer.shipment-show', [
            'shipment' => $shipment,
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
            'eventTypes' => TrackingEvent::TYPES,
        ]);
    }

    public function officerStoreEvent(Request $request, Shipment $shipment)
    {
        abort_unless($request->user()->isAdmin() || $shipment->officer_id === $request->user()->id, 403);
        $data = $request->validate([
            'type' => ['required', 'in:' . implode(',', array_keys(TrackingEvent::TYPES))],
            'location_id' => ['nullable', 'exists:locations,id'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:2'],
            'facility_code' => ['nullable', 'string', 'max:20'],
            'remark_visible' => ['nullable', 'string', 'max:1000'],
            'remark_internal' => ['nullable', 'string', 'max:1000'],
            'event_at' => ['nullable', 'date'],
        ]);
        if (! empty($data['location_id'])) {
            $loc = Location::find($data['location_id']);
            $data['city'] = $data['city'] ?: $loc?->city;
            $data['state'] = $data['state'] ?: $loc?->state;
            $data['country'] = $data['country'] ?: $loc?->country;
            $data['facility_code'] = $data['facility_code'] ?: $loc?->code;
        }
        $data['event_at'] = $data['event_at'] ?? now();
        ShipmentService::addEvent($shipment, $data, $request->user());
        AuditLog::record('tracking_event.created_officer', $shipment, ['type' => $data['type']]);
        return back()->with('success', 'Scan posted. Tracking page updated.');
    }
}
