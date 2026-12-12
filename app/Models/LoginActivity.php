<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginActivity extends Model
{
    protected $fillable = [
        'user_id', 'ip', 'user_agent', 'device', 'browser', 'platform',
        'city', 'country', 'is_new_device',
    ];

    protected function casts(): array
    {
        return ['is_new_device' => 'boolean'];
    }

    public function user() { return $this->belongsTo(User::class); }
}
