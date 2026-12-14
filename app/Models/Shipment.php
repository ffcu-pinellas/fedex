<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shipment extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'label_created' => 'Label Created',
        'pickup_scheduled' => 'Pickup Scheduled',
        'picked_up' => 'Picked Up',
        'in_transit' => 'In Transit',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'exception' => 'Delivery Exception',
        'on_hold' => 'On Hold',
        'returned' => 'Returned to Shipper',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'tracking_number', 'tracking_number_id', 'user_id', 'officer_id', 'service_id', 'status',
        'sender_name', 'sender_company', 'sender_address', 'sender_address2', 'sender_address3', 'sender_city', 'sender_state', 'sender_postal', 'sender_country', 'sender_phone', 'sender_phone_ext', 'sender_email', 'sender_tax_id', 'sender_residential',
        'recipient_name', 'recipient_company', 'recipient_address', 'recipient_address2', 'recipient_address3', 'recipient_city', 'recipient_state', 'recipient_postal', 'recipient_country', 'recipient_phone', 'recipient_phone_ext', 'recipient_email', 'recipient_tax_id', 'recipient_residential',
        'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'packages', 'declared_value', 'cod_amount',
        'rate_amount', 'estimated_delivery_at', 'picked_up_at', 'delivered_at', 'notes',
        'guest_name', 'guest_email', 'guest_phone', 'pod_photo_path', 'pod_signature_path', 'pod_location', 'pod_by', 'pod_at',
        'hold_location_id', 'delivery_instructions', 'remote_sign', 'contents_type',
        'billing_ref_po', 'billing_ref_dept', 'billing_ref_invoice', 'insurance_amount', 'hold_reason', 'package_photo_path', 'contents_detail',
        'invalidated_at', 'invalidated_reason',
    ];

    protected function casts(): array
    {
        return [
            'weight_kg' => 'decimal:2',
            'length_cm' => 'decimal:2',
            'width_cm' => 'decimal:2',
            'height_cm' => 'decimal:2',
            'declared_value' => 'decimal:2',
            'cod_amount' => 'decimal:2',
            'rate_amount' => 'decimal:2',
            'estimated_delivery_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'delivered_at' => 'datetime',
            'pod_at' => 'datetime',
            'remote_sign' => 'boolean',
            'sender_residential' => 'boolean',
            'recipient_residential' => 'boolean',
            'insurance_amount' => 'decimal:2',
            'invalidated_at' => 'datetime',
        ];
    }

    public function user() { return $this->belongsTo(User::class, 'user_id'); }
    public function officer() { return $this->belongsTo(User::class, 'officer_id'); }
    public function service() { return $this->belongsTo(Service::class); }
    public function trackingNumberRecord() { return $this->belongsTo(TrackingNumber::class, 'tracking_number_id'); }
    public function events() { return $this->hasMany(TrackingEvent::class)->orderBy('event_at'); }
    public function latestEvent() { return $this->hasOne(TrackingEvent::class)->latestOfMany('event_at'); }
    public function holdLocation() { return $this->belongsTo(Location::class, 'hold_location_id'); }
    public function podBy() { return $this->belongsTo(User::class, 'pod_by'); }
    public function documents() { return $this->hasMany(Document::class); }
    public function deliveryChanges() { return $this->hasMany(DeliveryChangeRequest::class)->latest(); }

    /**
     * Human-readable "Signed by" for the delivery proof.
     *
     * pod_by now stores the signer's name; legacy rows stored a staff user id.
     * Falls back to the linked user's name for numeric ids and to null when no
     * proof has been captured.
     */
    public function podSignerName(): ?string
    {
        $raw = $this->pod_by;
        if ($raw === null || $raw === '') {
            return $this->podBy?->name;
        }
        if (is_numeric($raw)) {
            return $this->podBy?->name ?? (string) $raw;
        }

        return (string) $raw;
    }

    /** True when the tracking number / shipment was nullified (see ShipmentInvalidationService). */
    public function isInvalidated(): bool { return $this->invalidated_at !== null; }

    public function isGuest(): bool { return $this->user_id === null; }
    public function contactEmail(): ?string { return $this->recipient_email ?: $this->guest_email ?: $this->sender_email; }
    public function isCodReleasable(): bool { return (float) $this->cod_amount > 0 && $this->status === 'delivered'; }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function routeSummary(): string
    {
        $from = trim("{$this->sender_city}, {$this->sender_state}");
        $to = trim("{$this->recipient_city}, {$this->recipient_state}");
        return $from . ' → ' . $to;
    }

    /** FedEx badge colour for a shipment status. */
    public function statusColor(): string
    {
        return match ($this->status) {
            'delivered' => 'green',
            'exception', 'returned', 'cancelled', 'invalid' => 'red',
            'on_hold', 'held' => 'amber',
            'picked_up', 'in_transit', 'out_for_delivery', 'arrived_facility' => 'blue',
            default => 'purple',
        };
    }}
