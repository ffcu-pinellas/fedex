<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Portal sign-in trail for the admin staff console (one row per staff session). */
class StaffLoginLog extends Model
{
    protected $table = 'staff_login_logs';

    protected $fillable = ['user_id', 'logged_in_at', 'ip', 'location', 'user_agent'];

    protected function casts(): array
    {
        return ['logged_in_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
