<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payout request lifecycle with a hard transition guard:
 *   pending → approved | rejected
 *   approved → paid
 * A request always moves money through the ledger: creation writes a
 * `payout_hold` row (subtracting from available balance) inside the same
 * transaction. Rejection releases the hold; payment settles it.
 */
class StaffPayoutRequest extends Model
{
    protected $table = 'staff_payout_requests';

    protected $fillable = [
        'user_id', 'amount', 'amount_cents', 'period_start', 'period_end', 'status',
        'reviewed_by', 'notes', 'ledger_entry_id', 'method', 'proof_path',
        'rejection_reason', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'amount_cents' => 'integer',
            'period_start' => 'date',
            'period_end' => 'date',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public const TRANSITIONS = [
        'pending' => ['approved', 'rejected'],
        'approved' => ['paid'],
        'rejected' => [],
        'paid' => [],
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function ledgerEntry()
    {
        return $this->belongsTo(StaffLedgerEntry::class, 'ledger_entry_id');
    }

    public function amountCents(): int
    {
        if ($this->amount_cents !== null) {
            return (int) $this->amount_cents;
        }

        return StaffLedgerEntry::toCents($this->amount);
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * Apply an admin decision transactionally with a status re-check (stale
     * concurrent reviews cannot double-pay). Returns the fresh request.
     *
     * @param  array{method?:?string,notes?:?string,rejection_reason?:?string,proof_path?:?string}  $payload
     */
    public static function settle(User $reviewer, self $request, string $decision, array $payload = []): self
    {
        return DB::transaction(function () use ($reviewer, $request, $decision, $payload) {
            $payout = static::whereKey($request->getKey())->lockForUpdate()->firstOrFail();

            if ((int) $payout->user_id === (int) $reviewer->id) {
                throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('You cannot review your own payout request.');
            }
            if (! self::canTransition($payout->status, $decision)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot move payout request from {$payout->status} to {$decision}.",
                ]);
            }

            $hold = $payout->ledger_entry_id
                ? StaffLedgerEntry::whereKey($payout->ledger_entry_id)->lockForUpdate()->first()
                : null;

            $data = ['reviewed_by' => $reviewer->id, 'reviewed_at' => now()];

            if ($decision === 'approved') {
                $data['status'] = 'approved';
                $data['method'] = $payload['method'] ?? $payout->method;
                if (! empty($payload['notes'])) {
                    $data['notes'] = $payload['notes'];
                }
                $hold?->update(['status' => 'approved']);
            }

            if ($decision === 'rejected') {
                $reason = trim((string) ($payload['rejection_reason'] ?? ''));
                if ($reason === '') {
                    throw ValidationException::withMessages(['rejection_reason' => 'A rejection reason is required.']);
                }
                $data['status'] = 'rejected';
                $data['rejection_reason'] = $reason;
                if (! empty($payload['notes'])) {
                    $data['notes'] = $payload['notes'];
                }
                $hold?->update([
                    'status' => 'rejected',
                    'description' => trim(($hold->description ? $hold->description . ' ' : '') . 'Released: ' . $reason),
                ]);
            }

            if ($decision === 'paid') {
                $cents = $payout->amountCents();
                $data['status'] = 'paid';
                $data['method'] = $payload['method'] ?? $payout->method;
                if (! empty($payload['proof_path'])) {
                    $data['proof_path'] = $payload['proof_path'];
                }
                $hold?->update([
                    'status' => 'paid',
                    'paid_cents' => $cents,
                ]);
            }

            $payout->update($data);
            AuditLog::record('staff.payout_' . $decision, $payout, [
                'amount_cents' => $payout->amountCents(),
                'status' => $decision,
                'method' => $data['method'] ?? null,
            ], $reviewer);

            return $payout->fresh();
        });
    }
}
