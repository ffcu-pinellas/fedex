<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * A customer's saved card (contract for the shipping wizard + billing pay-now).
 *
 * The full PAN lives only in `pan_encrypted` (Laravel Crypt / APP_KEY) and is
 * hidden from serialization. Use `maskedNumber` for presentation, `fullNumber()`
 * only when charging or revealing (never log the result). CVC is never stored.
 */
class SavedCard extends Model
{
    public const BRANDS = ['visa', 'mastercard', 'amex', 'discover', 'other'];

    protected $fillable = [
        'user_id', 'brand', 'last4', 'exp_month', 'exp_year', 'holder_name',
        'billing_zip', 'pan_encrypted', 'is_default', 'last_used_at',
    ];

    /** Never expose the ciphertext (or anything decryptable) in lists/JSON. */
    protected $hidden = ['pan_encrypted'];

    protected $appends = ['masked_number', 'brand_label', 'brand_class', 'expiry_label'];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // ------------------------------------------------------------------ presentation accessors

    /** •••• •••• •••• 1234 — the only number format allowed in lists. */
    public function getMaskedNumberAttribute(): string
    {
        $dot = "\u{2022}";

        return $dot . $dot . $dot . $dot . ' ' . $dot . $dot . $dot . $dot . ' ' . $dot . $dot . $dot . $dot . ' ' . $this->last4;
    }

    public function getBrandLabelAttribute(): string
    {
        return self::brandLabelFor($this->brand);
    }

    public function getBrandClassAttribute(): string
    {
        return self::normalizeBrand($this->brand);
    }

    public function getExpiryLabelAttribute(): string
    {
        return sprintf('%02d/%02d', (int) $this->exp_month, ((int) $this->exp_year) % 100);
    }

    // ------------------------------------------------------------------ secure access

    /**
     * Decrypt the PAN. Only call for charging or for the audited reveal flow;
     * never log, flash or render the returned value in a list.
     */
    public function fullNumber(): ?string
    {
        try {
            return $this->pan_encrypted ? Crypt::decryptString($this->pan_encrypted) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function isExpired(): bool
    {
        $month = (int) $this->exp_month;
        $year = (int) $this->exp_year;
        if ($month < 1 || $month > 12 || $year < 2000) {
            return true;
        }

        try {
            return Carbon::create($year, $month, 1)->endOfMonth()->isPast();
        } catch (\Throwable) {
            return true;
        }
    }

    public function isDefault(): bool
    {
        return (bool) $this->is_default;
    }

    // ------------------------------------------------------------------ queries

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    public static function defaultFor(int $userId): ?self
    {
        return static::where('user_id', $userId)->where('is_default', true)->orderByDesc('id')->first();
    }

    // ------------------------------------------------------------------ brand helpers (shared with the wizard)

    /** Normalise a stored brand or a PaymentCapture brand label to our class keys. */
    public static function normalizeBrand(?string $brand): string
    {
        $b = strtolower(trim((string) $brand));

        return match (true) {
            $b === 'visa' => 'visa',
            in_array($b, ['mastercard', 'master card', 'mc'], true) => 'mastercard',
            in_array($b, ['amex', 'american express', 'americanexpress'], true) => 'amex',
            $b === 'discover' => 'discover',
            default => 'other',
        };
    }

    public static function brandLabelFor(?string $brand): string
    {
        return match (self::normalizeBrand($brand)) {
            'visa' => 'Visa',
            'mastercard' => 'Mastercard',
            'amex' => 'American Express',
            'discover' => 'Discover',
            default => 'Other',
        };
    }

    /** Detect our normalised brand key from a PAN's leading digits. */
    public static function detectBrand(string $digits): string
    {
        $digits = preg_replace('/\D/', '', $digits) ?? '';
        if (preg_match('/^4/', $digits)) {
            return 'visa';
        }
        if (preg_match('/^(5[1-5]|2[2-7])/', $digits)) {
            return 'mastercard';
        }
        if (preg_match('/^3[47]/', $digits)) {
            return 'amex';
        }
        if (preg_match('/^(6011|65|64[4-9]|622)/', $digits)) {
            return 'discover';
        }

        return 'other';
    }

    public static function luhnOk(string $digits): bool
    {
        $digits = preg_replace('/\D/', '', $digits) ?? '';
        if ($digits === '' || strlen($digits) < 13 || strlen($digits) > 19) {
            return false;
        }
        $sum = 0;
        $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alt = ! $alt;
        }

        return $sum % 10 === 0;
    }
}
