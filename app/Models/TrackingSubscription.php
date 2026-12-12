<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class TrackingSubscription extends Model
{
    protected $fillable = ['tracking_number', 'email', 'token'];

    protected static function booted(): void
    {
        static::creating(function ($m) {
            if (!$m->token) $m->token = Str::random(40);
        });
    }
}
