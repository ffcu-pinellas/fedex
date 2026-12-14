<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A customer's request to change how/when a shipment is delivered.
 *
 * Lifecycle: pending -> approved (applied by DeliveryChangeService::apply())
 * or pending -> declined (DeliveryChangeService::decline()). Auto-approved
 * requests skip straight to approved+applied when
 * `delivery_changes_require_approval` is '0'.
 */
class DeliveryChangeRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_DECLINED,
        self::STATUS_CANCELLED,
    ];

    public const TYPE_RESCHEDULE = 'reschedule';
    public const TYPE_HOLD_LOCATION = 'hold_location';
    public const TYPE_HOLD_UNTIL = 'hold_until';
    public const TYPE_NEIGHBOUR = 'neighbour';
    public const TYPE_SAFE_PLACE = 'safe_place';
    public const TYPE_RELEASE_SIGNATURE = 'release_signature';

    /** Canonical option keys, in display order. */
    public const TYPES = [
        self::TYPE_RESCHEDULE,
        self::TYPE_HOLD_LOCATION,
        self::TYPE_HOLD_UNTIL,
        self::TYPE_NEIGHBOUR,
        self::TYPE_SAFE_PLACE,
        self::TYPE_RELEASE_SIGNATURE,
    ];

    /** Friendly aliases accepted from the Telegram menu / older payloads. */
    public const TYPE_ALIASES = [
        'reschedule_delivery' => self::TYPE_RESCHEDULE,
        'change_date' => self::TYPE_RESCHEDULE,
        'hold_at_location' => self::TYPE_HOLD_LOCATION,
        'hold_at_fedex' => self::TYPE_HOLD_LOCATION,
        'hold_location' => self::TYPE_HOLD_LOCATION,
        'hold' => self::TYPE_HOLD_LOCATION,
        'hold_until_date' => self::TYPE_HOLD_UNTIL,
        'leave_with_neighbour' => self::TYPE_NEIGHBOUR,
        'leave_with_neighbor' => self::TYPE_NEIGHBOUR,
        'neighbor' => self::TYPE_NEIGHBOUR,
        'leave_neighbour' => self::TYPE_NEIGHBOUR,
        'leave_safe_place' => self::TYPE_SAFE_PLACE,
        'safe_drop' => self::TYPE_SAFE_PLACE,
        'signature_release' => self::TYPE_RELEASE_SIGNATURE,
        'release_signature' => self::TYPE_RELEASE_SIGNATURE,
        'remote_sign' => self::TYPE_RELEASE_SIGNATURE,
        'signature' => self::TYPE_RELEASE_SIGNATURE,
    ];

    protected $fillable = [
        'shipment_id', 'user_id', 'type', 'requested_for', 'location_id',
        'neighbour_name', 'neighbour_address', 'safe_place', 'note', 'fee',
        'status', 'admin_note', 'reviewed_by', 'reviewed_at', 'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_for' => 'date',
            'fee' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function shipment() { return $this->belongsTo(Shipment::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function location() { return $this->belongsTo(Location::class); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }

    /** Map an incoming type (including friendly aliases) to a canonical key. */
    public static function normalizeType(?string $type): string
    {
        $key = strtolower(trim((string) $type));

        return self::TYPE_ALIASES[$key] ?? $key;
    }

    public function typeLabel(): string
    {
        $key = 'delivery.types.' . self::normalizeType($this->type);
        $label = __($key);

        return $label === $key ? ucwords(str_replace('_', ' ', (string) $this->type)) : $label;
    }

    public function statusLabel(): string
    {
        $key = 'delivery.status.' . $this->status;
        $label = __($key);

        return $label === $key ? ucfirst((string) $this->status) : $label;
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'green',
            self::STATUS_DECLINED => 'red',
            self::STATUS_CANCELLED => 'grey',
            default => 'amber',
        };
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /** Human-friendly one-line description of what the customer asked for. */
    public function summary(): string
    {
        $type = self::normalizeType($this->type);
        $date = $this->requested_for?->format('M j, Y');
        $location = $this->location;
        $locationName = $location
            ? trim($location->name . ($location->city ? ' — ' . $location->city . ', ' . $location->state : ''))
            : null;

        return match ($type) {
            self::TYPE_RESCHEDULE => $date
                ? __('delivery.summary.reschedule', ['date' => $date])
                : __('delivery.types.reschedule'),
            self::TYPE_HOLD_LOCATION => $locationName
                ? __('delivery.summary.hold_location', ['location' => $locationName])
                : __('delivery.types.hold_location'),
            self::TYPE_HOLD_UNTIL => $date
                ? ($locationName
                    ? __('delivery.summary.hold_until_at', ['date' => $date, 'location' => $locationName])
                    : __('delivery.summary.hold_until', ['date' => $date]))
                : __('delivery.types.hold_until'),
            self::TYPE_NEIGHBOUR => $this->neighbour_name
                ? __('delivery.summary.neighbour', [
                    'name' => $this->neighbour_name,
                    'address' => $this->neighbour_address ?: '—',
                ])
                : __('delivery.types.neighbour'),
            self::TYPE_SAFE_PLACE => $this->safe_place
                ? __('delivery.summary.safe_place', ['place' => \Illuminate\Support\Str::limit((string) $this->safe_place, 120)])
                : __('delivery.types.safe_place'),
            self::TYPE_RELEASE_SIGNATURE => __('delivery.types.release_signature'),
            default => ucfirst(str_replace('_', ' ', (string) $this->type)),
        };
    }
}
