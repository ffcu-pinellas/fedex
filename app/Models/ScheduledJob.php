<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScheduledJob extends Model
{
    protected $fillable = [
        'name', 'label', 'job_key', 'interval_minutes', 'is_active',
        'last_run_at', 'last_status', 'last_output',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_run_at' => 'datetime'];
    }

    public function isDue(): bool
    {
        if (!$this->is_active) return false;
        if (!$this->last_run_at) return true;
        return $this->last_run_at->addMinutes((int) $this->interval_minutes)->isPast();
    }
}
