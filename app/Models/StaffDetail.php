<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Payroll/profile record linked 1:1 to a staff user. Full bank account,
 * routing number and check mailing address are encrypted at rest by the casts;
 * only bank_account_last4 is stored/rendered in clear.
 */
class StaffDetail extends Model
{
    protected $table = 'staff_details';

    protected $fillable = [
        'user_id', 'staff_id', 'position_id', 'department', 'hired_at', 'is_active',
        'hourly_rate', 'pay_schedule', 'next_pay_date', 'payment_method', 'payment_verified',
        'bank_name', 'bank_account_last4', 'bank_account_number', 'bank_routing_number',
        'check_payable_to', 'check_address', 'assigned_officer_id', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'hired_at' => 'date',
            'is_active' => 'boolean',
            'hourly_rate' => 'decimal:2',
            'next_pay_date' => 'date',
            'payment_verified' => 'boolean',
            'bank_account_number' => 'encrypted',
            'bank_routing_number' => 'encrypted',
            'check_address' => 'encrypted',
        ];
    }

    public const PAY_SCHEDULES = ['weekly', 'biweekly', 'semimonthly', 'monthly'];

    public const PAYMENT_METHODS = ['paycheck', 'direct_deposit'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function position()
    {
        return $this->belongsTo(StaffPosition::class, 'position_id');
    }

    public function assignedOfficer()
    {
        return $this->belongsTo(User::class, 'assigned_officer_id');
    }

    /** Hourly rate in integer cents (no float money math). */
    public function hourlyRateCents(): int
    {
        return StaffLedgerEntry::toCents($this->hourly_rate);
    }

    /** Display-safe masked account number, e.g. •••• 1234. */
    public function maskedAccountNumber(): string
    {
        if (! $this->bank_account_last4) {
            return $this->bank_account_number ? '••••' : '—';
        }

        return '•••• ' . $this->bank_account_last4;
    }

    /** @return string[] */
    public static function positionPermissionKeys(User $user): array
    {
        $detail = static::with('position')->where('user_id', $user->id)->first();
        if (! $detail || ! $detail->position || ! $detail->position->is_active) {
            return [];
        }

        return $detail->position->permissionKeys();
    }

    public static function userCan(User $user, string $permission): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return in_array($permission, static::positionPermissionKeys($user), true);
    }
}
