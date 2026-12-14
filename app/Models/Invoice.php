<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

/**
 * Customer invoice (one per shipment, generated lazily by InvoiceService).
 *
 * `total` always mirrors the shipment's `rate_amount` for auto-generated
 * invoices; the admin editor may recompute it from line items + fees.
 */
class Invoice extends Model
{
    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PAID = 'paid';
    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_UNPAID => 'Unpaid',
        self::STATUS_PAID => 'Paid',
        self::STATUS_VOID => 'Void',
    ];

    protected $fillable = [
        'shipment_id', 'user_id', 'guest_email', 'number', 'status',
        'subtotal', 'fees', 'total', 'currency', 'due_date', 'paid_at',
        'payment_capture_id', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'fees' => 'decimal:2',
            'total' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    // ------------------------------------------------------------------ relations

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('id');
    }

    public function paymentCapture()
    {
        return $this->belongsTo(PaymentCapture::class, 'payment_capture_id');
    }

    // ------------------------------------------------------------------ state helpers

    /** `paid` helper — true when the invoice has been settled. */
    public function paid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isPaid(): bool
    {
        return $this->paid();
    }

    public function isUnpaid(): bool
    {
        return $this->status === self::STATUS_UNPAID;
    }

    public function isVoid(): bool
    {
        return $this->status === self::STATUS_VOID;
    }

    public function isGuest(): bool
    {
        return $this->user_id === null;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /** FedEx badge colour for the invoice status. */
    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_PAID => 'green',
            self::STATUS_VOID => 'grey',
            default => 'amber',
        };
    }

    public function isOverdue(): bool
    {
        return $this->isUnpaid() && $this->due_date && $this->due_date->isPast();
    }

    /** Display name for the billed party (account holder, else guest email). */
    public function ownerName(): string
    {
        if ($this->user) {
            return (string) $this->user->name;
        }

        return $this->guest_email ?: 'Guest customer';
    }

    public function ownerEmail(): ?string
    {
        return $this->user?->email ?? $this->guest_email;
    }

    /**
     * Signed 7-day pay link for guest invoices (null for account invoices).
     */
    public function guestPayUrl(int $days = 7): ?string
    {
        if (! $this->isGuest() || $this->isVoid()) {
            return null;
        }

        return URL::temporarySignedRoute('billing.guest.pay.show', now()->addDays($days), ['invoice' => $this->id]);
    }

    // ------------------------------------------------------------------ transitions

    /**
     * Mark the invoice paid. Links the settling capture (when given), stamps
     * paid_at and writes the `invoice.paid` audit entry exactly once.
     */
    public function markPaid(?PaymentCapture $capture = null, ?User $actor = null, string $source = 'system'): self
    {
        $wasPaid = $this->status === self::STATUS_PAID;

        $this->status = self::STATUS_PAID;
        $this->paid_at = $this->paid_at ?: now();
        if ($capture) {
            $this->payment_capture_id = $capture->id;
        }
        $this->save();

        if (! $wasPaid) {
            AuditLog::record('invoice.paid', $this, [
                'number' => $this->number,
                'total' => (string) $this->total,
                'currency' => $this->currency,
                'source' => $source,
                'payment_capture_id' => $capture?->id ?? $this->payment_capture_id,
                'last4' => $capture?->last4,
                'actor_id' => $actor?->id,
            ], $actor);
        }

        return $this;
    }

    /** Void an invoice (unpaid invoices only is enforced by callers). */
    public function void(?User $actor = null, ?string $reason = null): self
    {
        if ($this->status === self::STATUS_VOID) {
            return $this;
        }

        $previous = $this->status;
        $this->status = self::STATUS_VOID;
        $this->save();

        AuditLog::record('invoice.voided', $this, [
            'number' => $this->number,
            'total' => (string) $this->total,
            'previous_status' => $previous,
            'reason' => $reason,
            'actor_id' => $actor?->id,
        ], $actor);

        return $this;
    }

    // ------------------------------------------------------------------ scopes
    //
    // NOTE: `paid()` and `void()` are instance helpers (above), so there are
    // deliberately no scopePaid()/scopeVoid() methods — Eloquent would route
    // Invoice::paid() to the instance method and throw. Use
    // Invoice::where('status', Invoice::STATUS_PAID) for queries.

    public function scopeUnpaid($query)
    {
        return $query->where('status', self::STATUS_UNPAID);
    }
}
