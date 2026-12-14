<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\PaymentCapture;
use App\Models\SavedCard;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Card capture only (no external gateway): the full number is encrypted at
 * rest and charged manually by operations from Admin → Payments.
 * Full card details are NEVER sent to Telegram/email.
 *
 * Billing additions (C4):
 *  - captureSavedCard(Shipment, SavedCard, ?User, ?ip): PaymentCapture
 *        contract for the shipping wizard (charges a customer's saved card).
 *  - captureInvoice(Invoice, array $card, ?User, ?ip): PaymentCapture
 *        pay-now with a new card; settles the invoice on success.
 *  - captureInvoiceWithSavedCard(Invoice, SavedCard, ?User, ?ip): PaymentCapture
 *        pay-now with a saved card; settles the invoice on success.
 *
 * Invoice captures are recorded as `charged` (the existing success status in
 * the manual flow) with `processed_at` set, linked via invoices.payment_capture_id.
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

    // ------------------------------------------------------------------ billing: saved cards

    /**
     * Charge the shipment's rate to one of the customer's saved cards.
     *
     * Contract for the shipping wizard: it may call this after creating a
     * shipment to capture payment with a saved card. The capture is recorded as
     * `charged` so the lazily generated invoice is immediately paid.
     *
     * @throws AuthorizationException when the card does not belong to the payer/shipment owner
     * @throws ValidationException when card capture is disabled or the saved card is unusable
     */
    public function captureSavedCard(Shipment $shipment, SavedCard $card, ?User $user = null, ?string $ip = null): PaymentCapture
    {
        if (! self::enabled()) {
            throw ValidationException::withMessages(['card_number' => 'Card payments are currently unavailable.']);
        }

        $this->assertSavedCardUsableForShipment($shipment, $card, $user);

        $number = $card->fullNumber();
        if (! $number || ! PaymentCapture::luhnOk($number)) {
            throw ValidationException::withMessages(['saved_card_id' => 'The saved card could not be read. Please add it again.']);
        }

        $capture = PaymentCapture::create([
            'shipment_id' => $shipment->id,
            'user_id' => $user?->id ?? $shipment->user_id,
            'guest_email' => $shipment->user_id ? null : ($shipment->guest_email ?: $shipment->sender_email),
            'amount' => round((float) ($shipment->rate_amount ?? 0), 2),
            'currency' => 'USD',
            'brand' => PaymentCapture::brandFor($number),
            'last4' => $card->last4 ?: substr($number, -4),
            'exp_month' => $card->exp_month,
            'exp_year' => $card->exp_year,
            'cardholder_name' => $card->holder_name,
            'encrypted_number' => $card->pan_encrypted,
            'billing_zip' => $card->billing_zip,
            'status' => 'charged',
            'processed_by' => $user?->id,
            'processed_at' => now(),
            'ip' => $ip,
        ]);

        $card->forceFill(['last_used_at' => now()])->save();

        AuditLog::record('payment.card_captured', $shipment, [
            'amount' => (string) $capture->amount,
            'brand' => $capture->brand,
            'last4' => $capture->last4,
            'saved_card_id' => $card->id,
            'source' => 'saved_card',
        ], $user);

        return $capture;
    }

    // ------------------------------------------------------------------ billing: pay an invoice

    /**
     * Pay an invoice with card form data (card_number, card_exp "MM/YY",
     * card_cvc, card_name, card_zip). Creates a `charged` PaymentCapture linked
     * to the invoice and marks the invoice paid.
     */
    public function captureInvoice(Invoice $invoice, array $card, ?User $user = null, ?string $ip = null): PaymentCapture
    {
        if (! self::enabled()) {
            throw ValidationException::withMessages(['card_number' => 'Card payments are currently unavailable.']);
        }

        $this->assertInvoicePayableBy($invoice, $user);

        $card = array_merge([
            'card_number' => '',
            'card_exp' => '',
            'card_cvc' => '',
            'card_name' => '',
            'card_zip' => '',
        ], $card);

        self::assertValidCard($card);
        if (trim((string) $card['card_name']) === '') {
            throw ValidationException::withMessages(['card_name' => 'Please enter the name on the card.']);
        }

        $digits = preg_replace('/\D/', '', (string) $card['card_number']) ?? '';
        preg_match('/^(\d{2})\s*\/\s*(\d{2})$/', (string) $card['card_exp'], $m);

        return $this->recordInvoiceCapture($invoice, $user, $ip, [
            'brand' => PaymentCapture::brandFor($digits),
            'last4' => substr($digits, -4),
            'exp_month' => $m[1] ?? null,
            'exp_year' => isset($m[2]) ? '20' . $m[2] : null,
            'holder' => trim((string) $card['card_name']),
            'zip' => trim((string) ($card['card_zip'] ?? '')) ?: null,
            'encrypted_number' => Crypt::encryptString($digits),
        ]);
    }

    /**
     * Pay an account invoice with one of the customer's saved cards. The PAN is
     * never decrypted for display — the stored ciphertext is copied to the
     * capture row and the number is only decrypted transiently for a Luhn check.
     */
    public function captureInvoiceWithSavedCard(Invoice $invoice, SavedCard $card, ?User $user = null, ?string $ip = null): PaymentCapture
    {
        if (! self::enabled()) {
            throw ValidationException::withMessages(['card_number' => 'Card payments are currently unavailable.']);
        }

        $this->assertInvoicePayableBy($invoice, $user);

        if ($invoice->user_id === null) {
            throw new AuthorizationException('Saved cards can only be used on account invoices.');
        }

        $staff = $user && $user->isStaff();
        if (! $staff && (int) $card->user_id !== (int) $invoice->user_id) {
            throw new AuthorizationException('That card does not belong to this customer.');
        }

        if ($card->isExpired()) {
            throw ValidationException::withMessages(['saved_card_id' => 'That saved card has expired. Please add a new card or choose another one.']);
        }

        $number = $card->fullNumber();
        if (! $number || ! PaymentCapture::luhnOk($number)) {
            throw ValidationException::withMessages(['saved_card_id' => 'The saved card could not be read. Please add it again.']);
        }

        $capture = $this->recordInvoiceCapture($invoice, $user, $ip, [
            'brand' => PaymentCapture::brandFor($number),
            'last4' => $card->last4 ?: substr($number, -4),
            'exp_month' => $card->exp_month,
            'exp_year' => $card->exp_year,
            'holder' => $card->holder_name,
            'zip' => $card->billing_zip,
            'encrypted_number' => $card->pan_encrypted,
        ]);

        $card->forceFill(['last_used_at' => now()])->save();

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

    // ------------------------------------------------------------------ internals

    private function assertInvoicePayableBy(Invoice $invoice, ?User $user): void
    {
        $staff = $user && $user->isStaff();
        if ($staff) {
            return;
        }

        if ($invoice->user_id === null) {
            // Guest invoice: only the anonymous signed-link flow (or an admin) may pay.
            if ($user !== null) {
                throw new AuthorizationException('This invoice belongs to a guest customer.');
            }

            return;
        }

        if (! $user || (int) $invoice->user_id !== (int) $user->id) {
            throw new AuthorizationException('You can only pay your own invoices.');
        }
    }

    private function assertSavedCardUsableForShipment(Shipment $shipment, SavedCard $card, ?User $user): void
    {
        if ($card->isExpired()) {
            throw ValidationException::withMessages(['saved_card_id' => 'That saved card has expired. Please add a new card or choose another one.']);
        }

        $staff = $user && $user->isStaff();
        if ($staff) {
            return;
        }

        if ($user === null && $shipment->user_id === null) {
            throw new AuthorizationException('Saved cards can only be used for account shipments.');
        }

        if ($user !== null && (int) $card->user_id !== (int) $user->id) {
            throw new AuthorizationException('You can only use your own saved cards.');
        }

        if ($shipment->user_id !== null && (int) $card->user_id !== (int) $shipment->user_id) {
            throw new AuthorizationException('That saved card does not belong to the shipment owner.');
        }
    }

    /**
     * Create the capture, audit it, link it to the invoice and mark it paid —
     * all inside one transaction with the invoice row locked so a double-submit
     * cannot charge twice.
     */
    private function recordInvoiceCapture(Invoice $invoice, ?User $user, ?string $ip, array $card): PaymentCapture
    {
        $capture = DB::transaction(function () use ($invoice, $user, $ip, $card) {
            /** @var Invoice|null $fresh */
            $fresh = Invoice::whereKey($invoice->getKey())->lockForUpdate()->first();
            if (! $fresh) {
                throw new \RuntimeException('Invoice not found.');
            }
            if (! $fresh->isUnpaid()) {
                throw ValidationException::withMessages([
                    'invoice' => $fresh->isVoid()
                        ? 'This invoice has been voided and cannot be paid.'
                        : 'This invoice has already been paid.',
                ]);
            }

            $capture = PaymentCapture::create([
                'shipment_id' => $fresh->shipment_id,
                'user_id' => $user?->id ?? $fresh->user_id,
                'guest_email' => $fresh->guest_email,
                'amount' => $fresh->total,
                'currency' => $fresh->currency ?: 'USD',
                'brand' => $card['brand'] ?? null,
                'last4' => $card['last4'] ?? null,
                'exp_month' => $card['exp_month'] ?? null,
                'exp_year' => $card['exp_year'] ?? null,
                'cardholder_name' => $card['holder'] ?? null,
                'encrypted_number' => $card['encrypted_number'] ?? null,
                'billing_zip' => $card['zip'] ?? null,
                'status' => 'charged',
                'processed_by' => $user?->id,
                'processed_at' => now(),
                'ip' => $ip,
            ]);

            AuditLog::record('payment.card_captured', $fresh, [
                'invoice_id' => $fresh->id,
                'invoice_number' => $fresh->number,
                'payment_capture_id' => $capture->id,
                'amount' => (string) $capture->amount,
                'currency' => $capture->currency,
                'brand' => $capture->brand,
                'last4' => $capture->last4,
                'source' => 'invoice_pay_now',
            ], $user);

            $fresh->markPaid($capture, $user, $user ? 'pay_now' : 'guest_pay_now');

            return $capture;
        });

        $invoice->refresh();

        return $capture;
    }
}
