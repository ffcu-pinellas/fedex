<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff ledger: the auditable source of truth for every money movement.
 * All amounts are integer cents — no float arithmetic is used to compute
 * earnings, balances, holds or payouts.
 *
 * Types and their effect on the available balance:
 *   bonus / reimbursement / adjustment (positive) ... credit when approved+
 *   debt .............................................. always subtracts when approved+
 *   payout_hold ....................................... subtracts while pending/approved/paid
 *   payout ............................................ subtracts the paid_cents portion
 */
class StaffLedgerEntry extends Model
{
    protected $table = 'staff_ledger_entries';

    protected $fillable = [
        'user_id', 'type', 'amount_cents', 'paid_cents', 'status', 'description',
        'attachment_path', 'entry_date', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'paid_cents' => 'integer',
            'entry_date' => 'date',
        ];
    }

    public const TYPES = ['debt', 'reimbursement', 'bonus', 'payout', 'payout_hold', 'adjustment'];

    public const STATUSES = ['pending', 'approved', 'paid', 'partially_paid', 'rejected'];

    public const CREDIT_TYPES = ['reimbursement', 'bonus', 'adjustment'];

    public const ACTIVE_STATUSES = ['approved', 'paid', 'partially_paid'];

    public const HOLD_STATUSES = ['pending', 'approved', 'paid', 'partially_paid'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Parse a decimal money string ("12.34", "1,234.5", 1234) into integer cents. */
    public static function toCents(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value;
        }

        $string = trim((string) $value);
        $negative = str_starts_with($string, '-');
        if ($negative) {
            $string = substr($string, 1);
        }
        $string = str_replace([',', ' ', '$'], '', $string);

        if (! preg_match('/^\d+(\.\d+)?$/', $string)) {
            return 0;
        }

        [$whole, $fraction] = array_pad(explode('.', $string, 2), 2, '');
        $fraction = substr(str_pad($fraction, 2, '0'), 0, 2);
        $cents = ((int) $whole) * 100 + (int) $fraction;

        return $negative ? -$cents : $cents;
    }

    public static function formatCents(int $cents, string $symbol = '$'): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return $sign . $symbol . number_format(intdiv($abs, 100)) . '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Decimal string for a decimal(10,2) column, e.g. 1234 → "12.34". */
    public static function formatAmount(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return $sign . intdiv($abs, 100) . '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Balance breakdown for a staff member, in integer cents.
     *
     * @return array{earned_cents:int,credits_cents:int,debts_cents:int,holds_cents:int,paid_cents:int,balance_cents:int,available_cents:int}
     */
    public static function summaryFor(User $user): array
    {
        $earned = StaffTimeLog::earnedCentsFor($user);

        $credits = (int) static::query()
            ->where('user_id', $user->id)
            ->whereIn('type', self::CREDIT_TYPES)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->sum('amount_cents');

        $debts = (int) static::query()
            ->where('user_id', $user->id)
            ->where('type', 'debt')
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->sum('amount_cents');

        $holds = (int) static::query()
            ->where('user_id', $user->id)
            ->where('type', 'payout_hold')
            ->whereIn('status', self::HOLD_STATUSES)
            ->sum('amount_cents');

        $paid = (int) static::query()
            ->where('user_id', $user->id)
            ->where('type', 'payout')
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->sum('paid_cents');

        $balance = $earned + $credits - $debts - $holds - $paid;

        return [
            'earned_cents' => $earned,
            'credits_cents' => $credits,
            'debts_cents' => $debts,
            'holds_cents' => $holds,
            'paid_cents' => $paid,
            'balance_cents' => $balance,
            'available_cents' => max(0, $balance),
        ];
    }

    /** Approve a pending ledger entry (admin action, transactional with status re-check). */
    public function approve(User $reviewer): self
    {
        return DB::transaction(function () use ($reviewer) {
            $entry = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if ((int) $entry->user_id === (int) $reviewer->id) {
                throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('You cannot approve your own ledger entry.');
            }
            if ($entry->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Only pending entries can be approved.']);
            }

            $entry->update(['status' => 'approved']);
            AuditLog::record('staff.ledger_approved', $entry, ['type' => $entry->type, 'amount_cents' => $entry->amount_cents], $reviewer);

            return $entry->fresh();
        });
    }

    /**
     * Mark a credit entry paid/partially paid with optional proof.
     * Debts and payout holds are not payable here (they are owed by staff / held).
     */
    public function pay(User $reviewer, int $paidCents, ?string $proofPath = null): self
    {
        return DB::transaction(function () use ($reviewer, $paidCents, $proofPath) {
            $entry = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($entry->type, self::CREDIT_TYPES, true)) {
                throw ValidationException::withMessages(['type' => 'Only bonus, reimbursement and adjustment entries can be paid.']);
            }
            if (! in_array($entry->status, ['pending', 'approved', 'partially_paid'], true)) {
                throw ValidationException::withMessages(['status' => 'This entry is already settled.']);
            }
            $remaining = (int) $entry->amount_cents - (int) $entry->paid_cents;
            if ($paidCents <= 0 || $paidCents > $remaining) {
                throw ValidationException::withMessages(['paid_cents' => 'Payment must be between 1 cent and the remaining ' . self::formatCents($remaining) . '.']);
            }

            $newPaid = (int) $entry->paid_cents + $paidCents;
            $entry->update([
                'paid_cents' => $newPaid,
                'status' => $newPaid >= (int) $entry->amount_cents ? 'paid' : 'partially_paid',
                'attachment_path' => $proofPath ?: $entry->attachment_path,
            ]);
            AuditLog::record('staff.ledger_paid', $entry, ['type' => $entry->type, 'paid_cents' => $newPaid], $reviewer);

            return $entry->fresh();
        });
    }
}
