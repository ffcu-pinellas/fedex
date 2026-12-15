<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Services\ShipmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File\File;

class TrackingEventController extends Controller
{
    /** Shipment status → tracking-event type used when posting a status change. */
    private const STATUS_TYPE_MAP = [
        'label_created' => 'label_created',
        'pickup_scheduled' => 'pickup_scheduled',
        'picked_up' => 'picked_up',
        'in_transit' => 'in_transit',
        'out_for_delivery' => 'out_for_delivery',
        'delivered' => 'delivered',
        'exception' => 'exception',
        'on_hold' => 'on_hold',
        'returned' => 'returned',
        'cancelled' => 'cancelled',
    ];

    private function photoRule(): array
    {
        return ['nullable', File::types(['jpg', 'jpeg', 'png', 'webp'])->max(20 * 1024)];
    }

    /** Store an uploaded event photo on the private disk; returns its path. */
    private function storePhoto(Request $request, Shipment $shipment): ?string
    {
        if (! $request->hasFile('photo')) {
            return null;
        }

        $path = $request->file('photo')->store("tracking-events/{$shipment->id}", 'local');
        app(\App\Services\ImageThumbnailService::class)->makeForPath($path);

        return $path;
    }

    private function deletePhotoFile(?string $path): void
    {
        if (is_string($path) && $path !== '' && str_starts_with($path, 'tracking-events/') && ! str_contains($path, '..')) {
            Storage::disk('local')->delete($path);
            Storage::disk('local')->delete(\App\Services\ImageThumbnailService::thumbPathFor($path));
        }
    }

    public function store(Request $request, Shipment $shipment)
    {
        $data = $request->validate([
            'type' => ['nullable', 'required_without:status', 'in:' . implode(',', array_keys(TrackingEvent::TYPES))],
            'status' => ['nullable', 'in:' . implode(',', array_keys(self::STATUS_TYPE_MAP))],
            'location_id' => ['nullable', 'exists:locations,id'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:2'],
            'facility_code' => ['nullable', 'string', 'max:20'],
            'remark_visible' => ['nullable', 'string', 'max:1000'],
            'remark_internal' => ['nullable', 'string', 'max:1000'],
            'event_at' => ['nullable', 'date'],
            'photo' => $this->photoRule(),
        ]);
        $status = $data['status'] ?? null;
        unset($data['status'], $data['photo']);
        // Status-change form: the status drives the event type (and, through
        // ShipmentService::addEvent, the shipment status + notifications).
        // A note-only submission posts a customer-visible "Update" event.
        $data['type'] = $status ? self::STATUS_TYPE_MAP[$status] : ($data['type'] ?? 'note');
        if (! empty($data['location_id'])) {
            $loc = Location::find($data['location_id']);
            $data['city'] = $data['city'] ?: $loc?->city;
            $data['state'] = $data['state'] ?: $loc?->state;
            $data['country'] = $data['country'] ?: $loc?->country;
            $data['facility_code'] = $data['facility_code'] ?: $loc?->code;
        }
        if ($photoPath = $this->storePhoto($request, $shipment)) {
            $data['photo_path'] = $photoPath;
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
            'photo' => $this->photoRule(),
            'remove_photo' => ['nullable', 'boolean'],
        ]);
        $removePhoto = ! empty($data['remove_photo']);
        unset($data['photo'], $data['remove_photo']);
        $event->update($data);
        $event->refresh();

        if ($removePhoto && $event->photo_path) {
            $this->deletePhotoFile($event->photo_path);
            $event->update(['photo_path' => null]);
        } elseif ($photoPath = $this->storePhoto($request, $shipment)) {
            $this->deletePhotoFile($event->photo_path);
            $event->update(['photo_path' => $photoPath]);
        }

        AuditLog::record('tracking_event.updated', $event);
        return back()->with('success', 'Scan updated (correction recorded in audit log).');
    }

    public function destroy(Shipment $shipment, TrackingEvent $event)
    {
        $this->deletePhotoFile($event->photo_path ?? null);
        $event->delete();
        AuditLog::record('tracking_event.deleted', $event, ['shipment' => $shipment->tracking_number]);
        return back()->with('success', 'Scan removed.');
    }
}
