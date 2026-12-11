<?php

namespace App\Services;

use App\Models\Service;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\TrackingNumber;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ShipmentService
{
    public static function estimateRate(Service $service, float $weightKg, $lengthCm = null, $widthCm = null, $heightCm = null): float
    {
        $billable = max(0.0, $weightKg);
        if ($lengthCm && $widthCm && $heightCm) {
            $volumetric = ((float) $lengthCm * (float) $widthCm * (float) $heightCm) / 5000;
            $billable = max($billable, $volumetric);
        }
        $price = (float) $service->base_rate + ((float) $service->per_kg_rate * $billable);
        return round($price, 2);
    }

    public static function claimTrackingNumber(string $format, ?string $serviceCode, ?User $by): TrackingNumber
    {
        $tn = TrackingNumber::where('format', $format)
            ->where('status', 'available')
            ->orderBy('id')
            ->first();
        if (! $tn) {
            $pool = TrackingNumberService::generatePool($format, 1, $serviceCode, $by);
            $tn = $pool[0] ?? null;
        }
        return $tn;
    }

    public static function createShipment(array $data, User $owner, ?User $officer, ?Service $service, ?User $actor): Shipment
    {
        return DB::transaction(function () use ($data, $owner, $officer, $service, $actor) {
            $format = $service?->tracking_format ?: '12';
            $tn = self::claimTrackingNumber($format, $service?->code, $actor);
            $rate = null;
            if ($service) {
                $rate = self::estimateRate($service, (float) ($data['weight_kg'] ?? 0), $data['length_cm'] ?? null, $data['width_cm'] ?? null, $data['height_cm'] ?? null);
            }
            $estimated = $service ? now()->addDays((int) $service->estimated_days) : null;
            $shipment = Shipment::create(array_merge($data, [
                'tracking_number' => $tn->number,
                'tracking_number_id' => $tn->id,
                'user_id' => $owner->id,
                'officer_id' => $officer?->id,
                'service_id' => $service?->id,
                'status' => 'label_created',
                'rate_amount' => $rate,
                'estimated_delivery_at' => $estimated,
            ]));
            $tn->update(['status' => 'assigned', 'shipment_id' => $shipment->id]);
            TrackingEvent::create([
                'shipment_id' => $shipment->id,
                'tracking_number' => $shipment->tracking_number,
                'type' => 'label_created',
                'city' => $data['sender_city'] ?? null,
                'state' => $data['sender_state'] ?? null,
                'country' => $data['sender_country'] ?? 'US',
                'remark_visible' => 'Shipping label created.',
                'event_at' => now(),
                'scanned_by' => $actor?->id,
            ]);
            return $shipment;
        });
    }

    public static function addEvent(Shipment $shipment, array $data, ?User $scanner): TrackingEvent
    {
        $event = TrackingEvent::create(array_merge($data, [
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'scanned_by' => $scanner?->id,
        ]));
        $statusMap = [
            'label_created' => 'label_created',
            'pickup_scheduled' => 'pickup_scheduled',
            'picked_up' => 'picked_up',
            'arrived_facility' => 'in_transit',
            'departed_facility' => 'in_transit',
            'in_transit' => 'in_transit',
            'out_for_delivery' => 'out_for_delivery',
            'delivered' => 'delivered',
            'exception' => 'exception',
            'on_hold' => 'on_hold',
            'returned' => 'returned',
            'cancelled' => 'cancelled',
        ];
        if (isset($statusMap[$event->type])) {
            $updates = ['status' => $statusMap[$event->type]];
            if ($event->type === 'picked_up') $updates['picked_up_at'] = $event->event_at;
            if ($event->type === 'delivered') $updates['delivered_at'] = $event->event_at;
            $shipment->update($updates);
        }
        return $event;
    }
}
