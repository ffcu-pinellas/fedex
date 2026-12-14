<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrackingEvent extends Model
{
    public const TYPES = [
        'label_created' => 'Label Created',
        'pickup_scheduled' => 'Pickup Scheduled',
        'picked_up' => 'Picked Up',
        'arrived_facility' => 'Arrived at Facility',
        'departed_facility' => 'Departed Facility',
        'in_transit' => 'In Transit',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'exception' => 'Delivery Exception',
        'on_hold' => 'On Hold',
        'returned' => 'Returned to Shipper',
        'cancelled' => 'Cancelled',
        'delivery_change' => 'Delivery Change',
        'note' => 'Update',
    ];

    protected $table = 'tracking_events';

    protected $fillable = [
        'shipment_id', 'tracking_number', 'type', 'location_id',
        'city', 'state', 'country', 'facility_code',
        'remark_visible', 'remark_internal', 'photo_path', 'event_at', 'scanned_by',
    ];

    protected function casts(): array
    {
        return ['event_at' => 'datetime'];
    }

    public function shipment() { return $this->belongsTo(Shipment::class); }
    public function location() { return $this->belongsTo(Location::class); }
    public function scanner() { return $this->belongsTo(User::class, 'scanned_by'); }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst(str_replace('_', ' ', (string) $this->type));
    }

    public function locationLabel(): string
    {
        $parts = array_filter([$this->city, $this->state, $this->country]);
        $label = implode(', ', $parts);
        return $this->facility_code ? trim($label . ' (' . $this->facility_code . ')') : $label;
    }
}
