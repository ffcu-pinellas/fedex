<?php

namespace App\Services;

use App\Models\Setting;

/**
 * C11 — itemized price breakdown shown before payment.
 *
 * The charged total never changes: the quoted/charged `rate_amount` is the
 * Total line. Service (base) and Fuel surcharge decompose that total using
 * the `fuel_surcharge_pct` setting (default 12%):
 *
 *   base  = total / (1 + pct/100)
 *   fuel  = total - base
 *   other = total - base - fuel   (rounding guard, normally 0.00)
 *
 * All three lines are rounded to 2dp so base + fuel + other === Total.
 */
class ShipmentPricingService
{
    public const DEFAULT_FUEL_PCT = 12.0;

    public static function fuelPercent(): float
    {
        $raw = Setting::getValue('fuel_surcharge_pct', (string) self::DEFAULT_FUEL_PCT);
        if ($raw === null || $raw === '') {
            $raw = self::DEFAULT_FUEL_PCT;
        }

        return max(0.0, min(100.0, (float) $raw));
    }

    /**
     * @return array{
     *     service: float, fuel_surcharge: float, other_fees: float, total: float, fuel_pct: float,
     *     service_formatted: string, fuel_surcharge_formatted: string,
     *     other_fees_formatted: string, total_formatted: string,
     *     fuel_label: string
     * }
     */
    public static function breakdown(float $rate, float $otherFees = 0.0): array
    {
        $total = round(max(0.0, $rate), 2);
        $pct = self::fuelPercent();

        // "Other fees" is normally 0.00; callers may pass a known fee (e.g. an
        // ancillary charge) and base/fuel are then computed on the remainder so
        // every line still adds up to the quoted total.
        $other = round(max(0.0, min($total, $otherFees)), 2);
        $baseable = round($total - $other, 2);
        $service = round($baseable / (1 + ($pct / 100)), 2);
        $fuel = round($baseable - $service, 2);
        // Absorb any rounding dust into "Other fees" so lines always sum to the total.
        $other = round($total - $service - $fuel, 2);

        $fmt = fn (float $amount): string => '$' . number_format($amount, 2);

        return [
            'service' => $service,
            'fuel_surcharge' => $fuel,
            'other_fees' => $other,
            'total' => $total,
            'fuel_pct' => $pct,
            'service_formatted' => $fmt($service),
            'fuel_surcharge_formatted' => $fmt($fuel),
            'other_fees_formatted' => $fmt($other),
            'total_formatted' => $fmt($total),
            'fuel_label' => __('ship.form.fuel_surcharge') . ' (' . rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.') . '%)',
        ];
    }
}
