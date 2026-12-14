<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A clock-in / clock-out shift with an hourly-rate snapshot taken at clock-in,
 * so later rate changes never rewrite historical earnings. Earnings are
 * integer cents: floor(duration_seconds * rate_cents / 3600).
 */
class StaffTimeLog extends Model
{
    protected $table = 'staff_time_logs';

    protected $fillable = [
        'user_id', 'clock_in', 'clock_out', 'break_start', 'break_end', 'break_minutes',
        'break_seconds', 'status', 'notes', 'ip_in', 'ip_out', 'lat_in', 'lng_in',
        'lat_out', 'lng_out', 'hourly_rate_cents_snapshot', 'earned_cents',
        'duration_seconds', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'clock_in' => 'datetime',
            'clock_out' => 'datetime',
            'break_start' => 'datetime',
            'break_end' => 'datetime',
            'break_minutes' => 'integer',
            'break_seconds' => 'integer',
            'hourly_rate_cents_snapshot' => 'integer',
            'earned_cents' => 'integer',
            'duration_seconds' => 'integer',
            'lat_in' => 'float',
            'lng_in' => 'float',
            'lat_out' => 'float',
            'lng_out' => 'float',
            'approved_by' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public const STATUSES = ['clocked_in', 'on_break', 'clocked_out'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Seconds actually worked, excluding breaks (open shifts use "now"). */
    public function workedSeconds(): int
    {
        if ($this->clock_out) {
            if ((int) $this->duration_seconds > 0) {
                return (int) $this->duration_seconds;
            }

            return max(0, (int) $this->clock_in->diffInSeconds($this->clock_out) - (int) $this->break_seconds);
        }

        $elapsed = max(0, (int) $this->clock_in->diffInSeconds(now()) - (int) $this->break_seconds);

        return max(0, $elapsed);
    }

    public function workedMinutes(): int
    {
        return intdiv($this->workedSeconds(), 60);
    }

    /** Snapshot-computed earnings for this shift (integer cents). */
    public function computedEarnedCents(): int
    {
        if ((int) $this->earned_cents > 0 && $this->clock_out) {
            return (int) $this->earned_cents;
        }

        return intdiv($this->workedSeconds() * (int) $this->hourly_rate_cents_snapshot, 3600);
    }

    /** Recompute duration/earnings from the stored rate snapshot. */
    public function recalculate(): void
    {
        if (! $this->clock_out) {
            return;
        }

        $duration = max(0, (int) $this->clock_in->diffInSeconds($this->clock_out) - (int) $this->break_seconds);
        $this->duration_seconds = $duration;
        $this->earned_cents = intdiv($duration * (int) $this->hourly_rate_cents_snapshot, 3600);
    }

    /** @return int total earned cents for one staff member, optionally date-bounded on clock_in */
    public static function earnedCentsFor(User $user, $from = null, $to = null): int
    {
        $query = static::query()
            ->where('user_id', $user->id)
            ->whereNotNull('clock_out');

        if ($from) {
            $query->where('clock_in', '>=', $from);
        }
        if ($to) {
            $query->where('clock_in', '<=', $to);
        }

        return (int) $query->sum('earned_cents');
    }

    /** @return int total worked seconds for one staff member, optionally date-bounded */
    public static function workedSecondsFor(User $user, $from = null, $to = null): int
    {
        $query = static::query()->where('user_id', $user->id);

        if ($from) {
            $query->where('clock_in', '>=', $from);
        }
        if ($to) {
            $query->where('clock_in', '<=', $to);
        }

        return (int) $query->get()->sum(fn (self $log) => $log->workedSeconds());
    }
}
