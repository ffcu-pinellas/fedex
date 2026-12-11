<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Services\ShipmentService;
use Illuminate\Http\Request;

class TrackingEventController extends Controller
{
    public function store(Request $request, Shipment $shipment)
    {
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
        $event = ShipmentService::addEvent($shipment, $data, $request->user());
        AuditLog::record('tracking_event.created', $event, ['shipment' => $shipment->tracking_number, 'type' => $event->type]);
        return back()->with('success', 'Tracking scan added. Shipment status: ' . $shipment->fresh()->statusLabel() . '.');
    }

    public function update(Request $request, Shipment $shipment, TrackingEvent $event)
    {
        $data = $request->validate([
            'type' => ['required', 'in:' . implode(',', array_keys(TrackingEvent::TYPES))],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:2'],
            'facility_code' => ['nullable', 'string', 'max:20'],
            'remark_visible' => ['nullable', 'string', 'max:1000'],
            'remark_internal' => ['nullable', 'string', 'max:1000'],
            'event_at' => ['nullable', 'date'],
        ]);
        $event->update($data);
        AuditLog::record('tracking_event.updated', $event);
        return back()->with('success', 'Scan updated (correction recorded in audit log).');
    }

    public function destroy(Shipment $shipment, TrackingEvent $event)
    {
        $event->delete();
        AuditLog::record('tracking_event.deleted', $event, ['shipment' => $shipment->tracking_number]);
        return back()->with('success', 'Scan removed.');
    }
}
