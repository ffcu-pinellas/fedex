<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * C11 — saved shipping-form draft for a signed-in customer.
 *
 * `data` holds the whitelisted wizard fields (never card data or uploaded
 * files). Guest drafts are kept in the session instead of this table.
 */
class ShipmentDraft extends Model
{
    protected $fillable = ['user_id', 'guest_token', 'data', 'current_step'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'current_step' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function forUser(int $userId): ?self
    {
        try {
            return static::where('user_id', $userId)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function forGuest(string $token): ?self
    {
        if ($token === '') {
            return null;
        }

        try {
            return static::where('guest_token', $token)->first();
        } catch (\Throwable) {
            return null;
        }
    }
}
