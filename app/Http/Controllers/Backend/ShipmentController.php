<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Service;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\TrackingNumber;
use App\Models\User;
use App\Services\ShipmentService;
use Illuminate\Http\Request;

class ShipmentController extends Controller
{
    public function index(Request $request)
    {
        $query = Shipment::with(['user', 'officer', 'service'])->latest();
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        if ($request->filled('officer_id')) $query->where('officer_id', $request->integer('officer_id'));
        if ($request->filled('q')) {
            $q = trim($request->string('q'));
            $query->where(fn ($w) => $w->where('tracking_number', 'like', "%{$q}%")
                ->orWhere('recipient_name', 'like', "%{$q}%")
                ->orWhere('sender_name', 'like', "%{$q}%"));
        }
        return view('admin.shipments.index', [
            'shipments' => $query->paginate(20)->withQueryString(),
            'officers' => User::where('role', 'officer')->orderBy('name')->get(),
            'statuses' => Shipment::STATUSES,
        ]);
    }

    public function create()
    {
        return view('admin.shipments.create', $this->formData());
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $owner = User::findOrFail($data['user_id']);
        $officer = ! empty($data['officer_id']) ? User::find($data['officer_id']) : null;
        $service = ! empty($data['service_id']) ? Service::find($data['service_id']) : null;
        unset($data['user_id'], $data['officer_id'], $data['service_id']);
        $shipment = ShipmentService::createShipment($data, $owner, $officer, $service, $request->user());
        AuditLog::record('shipment.created', $shipment, ['tracking_number' => $shipment->tracking_number]);
        return redirect()->route('admin.shipments.show', $shipment)->with('success', 'Shipment created with tracking number ' . $shipment->tracking_number . '.');
    }

    public function show(Shipment $shipment)
    {
        $shipment->load(['user', 'officer', 'service', 'events.scanner', 'events.location', 'trackingNumberRecord']);
        return view('admin.shipments.show', [
            'shipment' => $shipment,
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
            'eventTypes' => TrackingEvent::TYPES,
            'officers' => User::whereIn('role', ['officer', 'admin', 'super_admin'])->orderBy('name')->get(),
        ]);
    }

    public function edit(Shipment $shipment)
    {
        return view('admin.shipments.create', $this->formData($shipment));
    }

    public function update(Request $request, Shipment $shipment)
    {
        $data = $request->validate($this->rules(true));
        if (isset($data['status'])) {
            $shipment->status = $data['status'];
            unset($data['status']);
        }
        if (array_key_exists('officer_id', $data)) {
            $shipment->officer_id = $data['officer_id'] ?: null;
            unset($data['officer_id']);
        }
        $shipment->update($data);
        AuditLog::record('shipment.updated', $shipment);
        return redirect()->route('admin.shipments.show', $shipment)->with('success', 'Shipment updated.');
    }

    public function destroy(Shipment $shipment)
    {
        $shipment->delete();
        AuditLog::record('shipment.deleted', $shipment, ['tracking_number' => $shipment->tracking_number]);
        return redirect()->route('admin.shipments.index')->with('success', 'Shipment deleted.');
    }

    public function assign(Request $request, Shipment $shipment)
    {
        $data = $request->validate(['officer_id' => ['nullable', 'exists:users,id']]);
        $shipment->update(['officer_id' => $data['officer_id'] ?: null]);
        AuditLog::record('shipment.assigned', $shipment, ['officer_id' => $data['officer_id']]);
        return back()->with('success', 'Officer assignment updated.');
    }

    private function formData(?Shipment $shipment = null): array
    {
        return [
            'shipment' => $shipment,
            'customers' => User::where('role', 'user')->orderBy('name')->get(),
            'officers' => User::where('role', 'officer')->orderBy('name')->get(),
            'services' => Service::where('is_active', true)->orderBy('sort_order')->get(),
            'statuses' => Shipment::STATUSES,
        ];
    }

    private function rules(bool $forUpdate = false): array
    {
        $rules = [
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
            'weight_kg' => ['required', 'numeric', 'min:0'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'packages' => ['nullable', 'integer', 'min:1', 'max:100'],
            'declared_value' => ['nullable', 'numeric', 'min:0'],
            'cod_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ];
        if ($forUpdate) {
            $rules['status'] = ['nullable', 'in:' . implode(',', array_keys(Shipment::STATUSES))];
            $rules['officer_id'] = ['nullable', 'exists:users,id'];
        } else {
            $rules['user_id'] = ['required', 'exists:users,id'];
            $rules['officer_id'] = ['nullable', 'exists:users,id'];
            $rules['service_id'] = ['nullable', 'exists:services,id'];
        }
        return $rules;
    }
}
