<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PaymentCapture;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * Card capture only (no external gateway): the full number is encrypted at
 * rest and charged manually by operations from Admin → Payments.
 * Full card details are NEVER sent to Telegram/email.
 */
class PaymentCaptureService
{
    public static function enabled(): bool
    {
        return Setting::getValue('card_capture_enabled', '1') === '1';
    }

    public static function rules(): array
    {
        return [
            'card_number' => ['required', 'string', 'max:30'],
            'card_exp' => ['required', 'string', 'max:10'],
            'card_cvc' => ['required', 'string', 'max:6'],
            'card_name' => ['required', 'string', 'max:120'],
            'card_zip' => ['nullable', 'string', 'max:20'],
            'card_address' => ['nullable', 'string', 'max:255'],
            'card_address2' => ['nullable', 'string', 'max:255'],
            'card_city' => ['nullable', 'string', 'max:100'],
            'card_state' => ['nullable', 'string', 'max:50'],
            'card_country' => ['nullable', 'string', 'max:2'],
        ];
    }

    /** Server-side Luhn + expiry check. Throws ValidationException on failure. */
    public static function assertValidCard(array $data): void
    {
        $digits = preg_replace('/\D/', '', (string) ($data['card_number'] ?? '')) ?? '';
        if (strlen($digits) < 13 || strlen($digits) > 19 || !PaymentCapture::luhnOk($digits)) {
            throw ValidationException::withMessages(['card_number' => 'That card number does not look right — please check it and try again.']);
        }
        if (!preg_match('/^(\d{2})\s*\/\s*(\d{2})$/', (string) ($data['card_exp'] ?? ''), $m)) {
            throw ValidationException::withMessages(['card_exp' => 'Please enter the expiry date as MM / YY.']);
        }
        $mm = (int) $m[1];
        $end = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', sprintf('%04d-%02d-01 23:59:59', 2000 + (int) $m[2], $mm === 12 ? 12 : $mm + 1));
        if ($mm < 1 || $mm > 12 || ($end !== false && $end < new \DateTimeImmutable())) {
            throw ValidationException::withMessages(['card_exp' => 'Please enter a valid, future expiry date.']);
        }
        if (strlen(preg_replace('/\D/', '', (string) ($data['card_cvc'] ?? '')) ?? '') < 3) {
            throw ValidationException::withMessages(['card_cvc' => 'Please enter the 3-digit security code (CVC).']);
        }
    }

    public static function capture(Shipment $shipment, array $data, ?User $user, ?string $guestEmail, ?string $ip): ?PaymentCapture
    {
        if (!self::enabled() || empty($data['card_number'])) return null;
        $digits = preg_replace('/\D/', '', (string) $data['card_number']) ?? '';
        preg_match('/^(\d{2})\s*\/\s*(\d{2})$/', (string) ($data['card_exp'] ?? ''), $m);
        $capture = PaymentCapture::create([
            'shipment_id' => $shipment->id,
            'user_id' => $user?->id,
            'guest_email' => $guestEmail,
            'amount' => $shipment->rate_amount,
            'currency' => 'USD',
            'brand' => PaymentCapture::brandFor($digits),
            'last4' => substr($digits, -4),
            'exp_month' => $m[1] ?? null,
            'exp_year' => isset($m[2]) ? '20' . $m[2] : null,
            'cardholder_name' => $data['card_name'] ?? null,
            'encrypted_number' => Crypt::encryptString($digits),
            'billing_zip' => $data['card_zip'] ?? null,
            'status' => 'pending_manual',
            'ip' => $ip,
        ]);
        AuditLog::record('payment.card_captured', $shipment, [
            'amount' => (string) $capture->amount,
            'brand' => $capture->brand,
            'last4' => $capture->last4,
        ], $user);
        return $capture;
    }

    /** Merge address line 2/3 + company display into the single address fields. */
    public static function mergeAddressLines(array $data): array
    {
        foreach (['sender', 'recipient'] as $p) {
            $extra = [];
            if (!empty($data[$p . '_company'])) $extra[] = $data[$p . '_company'];
            if (!empty($data[$p . '_address2'])) $extra[] = $data[$p . '_address2'];
            if (!empty($data[$p . '_address3'])) $extra[] = $data[$p . '_address3'];
            if ($extra) {
                $data[$p . '_address'] = trim(($data[$p . '_address'] ?? '') . ', ' . implode(', ', $extra), ', ');
            }
        }
        return $data;
    }
}
