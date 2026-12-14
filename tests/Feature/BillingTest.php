<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\PaymentCapture;
use App\Models\SavedCard;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\PaymentCaptureService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * C4 billing: lazy invoices + line totals, ownership, pay-now (new/default
 * saved card), guest signed links, saved cards (Luhn/expiry, encrypted PAN,
 * no plaintext in DB/HTML/lists), admin invoice editor, statements and the
 * audited admin card reveal.
 *
 * Card numbers below are well-known PUBLIC test PANs (Luhn-valid), never real
 * customer data. They are only used inside assertions and are never printed.
 */
class BillingTest extends TestCase
{
    use RefreshDatabase;

    private const VISA = '4242424242424242';
    private const MASTERCARD = '5555555555554444';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
        ]);
        Setting::query()->delete();
        Setting::flushCache();
        Setting::setValue('telegram_enabled', '0', 'bool', 'telegram');
        Setting::setValue('telegram_activity_notifications', '0', 'bool', 'telegram');
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::setValue('sms_enabled', '0', 'bool', 'features');
        Setting::setValue('card_capture_enabled', '1', 'bool', 'features');
        Setting::setValue('fuel_surcharge_pct', '0', 'string', 'billing');
        Setting::setValue('insurance_rate_percent', '2', 'string', 'billing');
        Setting::flushCache();
    }

    // ------------------------------------------------------------------ helpers

    private function customer(string $name = 'Test Customer'): User
    {
        return User::factory()->create([
            'name' => $name,
            'role' => 'user',
            'is_active' => true,
        ]);
    }

    private function admin(string $role = 'admin'): User
    {
        return User::factory()->create([
            'name' => 'Billing Admin',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function shipmentFor(?User $owner, array $overrides = []): Shipment
    {
        return Shipment::create(array_merge([
            'tracking_number' => (string) random_int(100000000000, 999999999999),
            'user_id' => $owner?->id,
            'status' => 'label_created',
            'sender_name' => 'Sender Name',
            'sender_address' => '1000 Demo Street',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'sender_postal' => '38118',
            'sender_country' => 'US',
            'sender_email' => $owner?->email ?? 'guest@example.com',
            'recipient_name' => 'Receiver Name',
            'recipient_address' => '2200 Commerce Ave',
            'recipient_city' => 'Indianapolis',
            'recipient_state' => 'IN',
            'recipient_postal' => '46241',
            'recipient_country' => 'US',
            'recipient_email' => 'receiver@example.com',
            'weight_kg' => 2.5,
            'packages' => 1,
            'rate_amount' => 100.00,
        ], $overrides));
    }

    /** @return array<string, mixed> */
    private function cardPayload(array $overrides = []): array
    {
        return array_merge([
            'card_number' => self::VISA,
            'card_exp' => '12/' . substr((string) (now()->year + 3), -2),
            'card_cvc' => '123',
            'card_name' => 'Test Cardholder',
            'card_zip' => '38118',
        ], $overrides);
    }

    private function savedCard(User $user, string $number = self::VISA, bool $default = false, array $overrides = []): SavedCard
    {
        return SavedCard::create(array_merge([
            'user_id' => $user->id,
            'brand' => SavedCard::detectBrand($number),
            'last4' => substr($number, -4),
            'exp_month' => '12',
            'exp_year' => (string) (now()->year + 3),
            'holder_name' => 'Test Cardholder',
            'billing_zip' => '38118',
            'pan_encrypted' => Crypt::encryptString($number),
            'is_default' => $default,
        ], $overrides));
    }

    private function captureFor(Shipment $shipment, string $status = 'charged', ?float $amount = null, string $number = self::VISA): PaymentCapture
    {
        return PaymentCapture::create([
            'shipment_id' => $shipment->id,
            'user_id' => $shipment->user_id,
            'guest_email' => $shipment->user_id ? null : $shipment->guest_email,
            'amount' => $amount ?? (float) $shipment->rate_amount,
            'currency' => 'USD',
            'brand' => PaymentCapture::brandFor($number),
            'last4' => substr($number, -4),
            'exp_month' => '12',
            'exp_year' => (string) (now()->year + 3),
            'cardholder_name' => 'Test Cardholder',
            'encrypted_number' => Crypt::encryptString($number),
            'billing_zip' => '38118',
            'status' => $status,
            'processed_at' => in_array($status, ['charged', 'captured', 'approved'], true) ? now() : null,
        ]);
    }

    // ------------------------------------------------------------------ invoices

    public function test_invoice_is_lazily_created_with_line_items_that_match_the_shipment_rate(): void
    {
        Setting::setValue('fuel_surcharge_pct', '10', 'string', 'billing');

        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, [
            'rate_amount' => 100.00,
            'insurance_amount' => 50.00,
            'cod_amount' => 25.00,
        ]);

        $invoice = InvoiceService::ensureForShipment($shipment);

        $this->assertSame($shipment->id, $invoice->shipment_id);
        $this->assertSame($customer->id, $invoice->user_id);
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
        $this->assertFalse($invoice->paid());
        $this->assertTrue($invoice->isUnpaid());
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d{6}$/', $invoice->number);
        $this->assertSame('100.00', (string) $invoice->subtotal);
        $this->assertSame('0.00', (string) $invoice->fees);
        $this->assertSame('100.00', (string) $invoice->total);
        $this->assertSame('USD', $invoice->currency);
        $this->assertSame($shipment->created_at->copy()->addDays(14)->toDateString(), $invoice->due_date->toDateString());

        $items = $invoice->items;
        $this->assertCount(4, $items);

        // 90 base + 9 fuel (carved out of 99 post-insurance net) + 1 insurance + 0 COD = 100.
        $this->assertStringContainsString('base rate', $items[0]->description);
        $this->assertSame('90.00', (string) $items[0]->amount);
        $this->assertSame('Fuel surcharge (10%)', $items[1]->description);
        $this->assertSame('9.00', (string) $items[1]->amount);
        $this->assertStringContainsString('insurance', strtolower($items[2]->description));
        $this->assertSame('1.00', (string) $items[2]->amount);
        $this->assertStringContainsString('COD', $items[3]->description);
        $this->assertSame('0.00', (string) $items[3]->amount);
        $this->assertSame(100.00, round($items->sum(fn ($i) => (float) $i->amount), 2));
        $this->assertSame(round((float) $shipment->rate_amount, 2), round((float) $invoice->total, 2));

        // Lazy + idempotent: a second call returns the same invoice, never a duplicate.
        $again = InvoiceService::ensureForShipment($shipment->fresh());
        $this->assertSame($invoice->id, $again->id);
        $this->assertSame(1, Invoice::where('shipment_id', $shipment->id)->count());

        // Null rate_amount → 0 total, still a valid invoice.
        $freeInvoice = InvoiceService::ensureForShipment($this->shipmentFor($customer, ['rate_amount' => null]));
        $this->assertSame('0.00', (string) $freeInvoice->total);
        $this->assertSame(0.0, round($freeInvoice->items->sum(fn ($i) => (float) $i->amount), 2));
        $this->assertCount(1, $freeInvoice->items);
    }

    public function test_invoice_without_optional_extras_has_a_single_base_line(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, ['rate_amount' => 54.00]);

        $invoice = InvoiceService::ensureForShipment($shipment);

        $this->assertCount(1, $invoice->items);
        $this->assertSame('54.00', (string) $invoice->items->first()->amount);
        $this->assertSame('54.00', (string) $invoice->total);
    }

    public function test_invoice_status_is_paid_when_a_charged_capture_exists_else_unpaid(): void
    {
        $customer = $this->customer();

        $pendingShip = $this->shipmentFor($customer, ['rate_amount' => 50.00]);
        $this->captureFor($pendingShip, 'pending_manual', 50.00);
        $pendingInvoice = InvoiceService::ensureForShipment($pendingShip);
        $this->assertSame(Invoice::STATUS_UNPAID, $pendingInvoice->status);
        $this->assertNull($pendingInvoice->paid_at);

        $paidShip = $this->shipmentFor($customer, ['rate_amount' => 75.00]);
        $capture = $this->captureFor($paidShip, 'charged', 75.00);
        $paidInvoice = InvoiceService::ensureForShipment($paidShip);
        $this->assertSame(Invoice::STATUS_PAID, $paidInvoice->status);
        $this->assertTrue($paidInvoice->paid());
        $this->assertNotNull($paidInvoice->paid_at);
        $this->assertSame($capture->id, $paidInvoice->payment_capture_id);

        // A capture charged after the invoice was generated is synced on view.
        $lateShip = $this->shipmentFor($customer, ['rate_amount' => 60.00]);
        $lateInvoice = InvoiceService::ensureForShipment($lateShip);
        $this->assertFalse($lateInvoice->paid());
        $lateCapture = $this->captureFor($lateShip, 'charged', 60.00);

        $this->actingAs($customer)->get(route('billing.invoices.show', $lateInvoice))->assertOk();

        $lateInvoice->refresh();
        $this->assertTrue($lateInvoice->paid());
        $this->assertSame($lateCapture->id, $lateInvoice->payment_capture_id);
        $this->assertTrue(AuditLog::where('action', 'invoice.paid')->where('subject_id', $lateInvoice->id)->exists());
    }

    // ------------------------------------------------------------------ ownership

    public function test_customer_billing_pages_enforce_strict_ownership(): void
    {
        $alice = $this->customer('Alice Owner');
        $bob = $this->customer('Bob Other');
        $shipment = $this->shipmentFor($alice, ['rate_amount' => 42.00]);
        $invoice = InvoiceService::ensureForShipment($shipment);

        $this->actingAs($alice)->get(route('billing.index'))->assertOk()->assertSee($invoice->number);
        $this->actingAs($alice)->get(route('billing.invoices.show', $invoice))->assertOk()->assertSee($invoice->number);
        $this->actingAs($alice)->get(route('billing.invoices.pay', $invoice))->assertOk();

        // Other customers get 403 on view, pay form and pay POST — and nothing changes.
        $this->actingAs($bob)->get(route('billing.invoices.show', $invoice))->assertForbidden();
        $this->actingAs($bob)->get(route('billing.invoices.pay', $invoice))->assertForbidden();
        $this->actingAs($bob)->post(route('billing.invoices.pay.submit', $invoice), $this->cardPayload())->assertForbidden();
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);
        $this->assertSame(0, PaymentCapture::where('shipment_id', $shipment->id)->count());

        // Service-level guard too (used by non-HTTP callers).
        try {
            app(PaymentCaptureService::class)->captureInvoice($invoice, $this->cardPayload(), $bob, '127.0.0.1');
            $this->fail('A non-owner must not be able to pay an invoice through the service.');
        } catch (AuthorizationException) {
            // expected
        }
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);

        // Admin console is admin-only; the owner cannot reach it.
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.billing.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.billing.invoices.show', $invoice))->assertOk()->assertSee($invoice->number);
        $this->actingAs($alice)->get(route('admin.billing.index'))->assertForbidden();
        $this->actingAs($alice)->get(route('admin.billing.invoices.show', $invoice))->assertForbidden();
        $this->actingAs($alice)->get(route('admin.billing.cards'))->assertForbidden();
        $this->actingAs($alice)->post(route('admin.billing.generate'))->assertForbidden();
    }

    // ------------------------------------------------------------------ pay now

    public function test_pay_now_with_a_new_card_marks_paid_creates_a_linked_capture_and_audits(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, ['rate_amount' => 73.68]);
        $invoice = InvoiceService::ensureForShipment($shipment);

        $this->actingAs($customer)
            ->post(route('billing.invoices.pay.submit', $invoice), $this->cardPayload())
            ->assertRedirect(route('billing.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
        $this->assertNotNull($invoice->paid_at);
        $this->assertNotNull($invoice->payment_capture_id);

        $capture = PaymentCapture::findOrFail($invoice->payment_capture_id);
        $this->assertSame($shipment->id, $capture->shipment_id);
        $this->assertSame($customer->id, $capture->user_id);
        $this->assertSame('charged', $capture->status);
        $this->assertSame('73.68', (string) $capture->amount);
        $this->assertSame('Visa', $capture->brand);
        $this->assertSame('4242', $capture->last4);
        $this->assertNotNull($capture->processed_at);
        $this->assertNotSame(self::VISA, $capture->getRawOriginal('encrypted_number'));
        $this->assertSame(self::VISA, $capture->fullNumber());

        $this->assertTrue(AuditLog::where('action', 'invoice.paid')->where('subject_id', $invoice->id)->exists());
        $this->assertTrue(AuditLog::where('action', 'payment.card_captured')->where('subject_id', $invoice->id)->exists());
        // No audit row anywhere may contain the full PAN.
        $this->assertSame(0, AuditLog::where('details', 'like', '%' . self::VISA . '%')->count());

        // Re-submitting a paid invoice must not charge twice.
        $this->actingAs($customer)
            ->post(route('billing.invoices.pay.submit', $invoice), $this->cardPayload())
            ->assertRedirect(route('billing.invoices.show', $invoice));
        $this->assertSame(1, PaymentCapture::where('shipment_id', $shipment->id)->count());

        $this->actingAs($customer)->get(route('billing.invoices.show', $invoice))
            ->assertOk()
            ->assertSee(__('billing.invoice.paid_stamp'));
    }

    public function test_pay_now_uses_the_default_saved_card_when_no_new_card_is_entered(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, ['rate_amount' => 88.00]);
        $invoice = InvoiceService::ensureForShipment($shipment);
        $card = $this->savedCard($customer, self::VISA, true);

        $this->actingAs($customer)->get(route('billing.invoices.pay', $invoice))->assertOk()->assertSee('4242');

        $this->actingAs($customer)
            ->post(route('billing.invoices.pay.submit', $invoice), [])
            ->assertRedirect(route('billing.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
        $capture = PaymentCapture::findOrFail($invoice->payment_capture_id);
        $this->assertSame('4242', $capture->last4);
        $this->assertSame('Visa', $capture->brand);
        $this->assertSame('88.00', (string) $capture->amount);
        // Ciphertext is copied from the saved card; the stored PAN is never plaintext.
        $this->assertSame($card->getRawOriginal('pan_encrypted'), $capture->getRawOriginal('encrypted_number'));
        $this->assertSame(self::VISA, $capture->fullNumber());
        $this->assertNotNull($card->fresh()->last_used_at);
    }

    public function test_pay_now_without_a_card_or_default_fails_validation_and_changes_nothing(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, ['rate_amount' => 19.99]);
        $invoice = InvoiceService::ensureForShipment($shipment);

        $this->actingAs($customer)
            ->from(route('billing.invoices.pay', $invoice))
            ->post(route('billing.invoices.pay.submit', $invoice), [])
            ->assertRedirect(route('billing.invoices.pay', $invoice))
            ->assertSessionHasErrors('card_number');

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);
        $this->assertSame(0, PaymentCapture::count());
        $this->assertNull(session()->getOldInput('card_number'));
    }

    // ------------------------------------------------------------------ saved cards

    public function test_saved_card_add_default_delete_and_encrypted_storage(): void
    {
        $customer = $this->customer();
        $expYear = now()->year + 3;

        $this->actingAs($customer)->post(route('billing.cards.store'), [
            'holder_name' => 'Alice Test',
            'card_number' => self::VISA,
            'exp_month' => 12,
            'exp_year' => $expYear,
            'billing_zip' => '38118',
        ])->assertRedirect(route('billing.cards.index'));

        $card = SavedCard::where('user_id', $customer->id)->firstOrFail();
        $this->assertSame('visa', $card->brand);
        $this->assertSame('Visa', $card->brandLabel);
        $this->assertSame('visa', $card->brandClass);
        $this->assertSame('4242', $card->last4);
        $this->assertTrue($card->is_default);
        $this->assertStringContainsString('4242', $card->maskedNumber);
        $this->assertNotSame(self::VISA, $card->getRawOriginal('pan_encrypted'));
        $this->assertSame(self::VISA, Crypt::decryptString($card->getRawOriginal('pan_encrypted')));
        $this->assertSame(self::VISA, $card->fullNumber());

        // Ciphertext is hidden from serialization and no plaintext PAN leaks.
        $this->assertArrayNotHasKey('pan_encrypted', $card->toArray());
        $this->assertStringNotContainsString(self::VISA, json_encode($card->toArray()));
        $this->assertStringNotContainsString($card->getRawOriginal('pan_encrypted'), json_encode($card->toArray()));

        $this->assertTrue(AuditLog::where('action', 'saved_card.added')->where('subject_id', $card->id)->exists());
        $this->assertSame(0, AuditLog::where('details', 'like', '%' . self::VISA . '%')->count());

        // The cards page renders masked numbers only, never the stored PAN or ciphertext.
        $html = $this->actingAs($customer)->get(route('billing.cards.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString(self::VISA, $html);
        $this->assertStringNotContainsString($card->getRawOriginal('pan_encrypted'), $html);
        $this->assertStringContainsString('4242', $html);
        $this->assertStringContainsString('••••', $html);

        // Second card is not default; the first stays default.
        $this->actingAs($customer)->post(route('billing.cards.store'), [
            'holder_name' => 'Alice Test',
            'card_number' => self::MASTERCARD,
            'exp_month' => 12,
            'exp_year' => $expYear,
            'billing_zip' => '38118',
        ])->assertRedirect(route('billing.cards.index'));

        $second = SavedCard::where('user_id', $customer->id)->where('last4', '4444')->firstOrFail();
        $this->assertSame('mastercard', $second->brand);
        $this->assertFalse($second->is_default);
        $this->assertTrue($card->fresh()->is_default);

        // Switch default.
        $this->actingAs($customer)->post(route('billing.cards.default', $second))->assertRedirect(route('billing.cards.index'));
        $this->assertTrue($second->fresh()->is_default);
        $this->assertFalse($card->fresh()->is_default);
        $this->assertTrue(AuditLog::where('action', 'saved_card.default_changed')->where('subject_id', $second->id)->exists());

        // Another customer can neither default nor delete these cards.
        $other = $this->customer('Other Person');
        $this->actingAs($other)->post(route('billing.cards.default', $card))->assertForbidden();
        $this->actingAs($other)->delete(route('billing.cards.destroy', $card))->assertForbidden();
        $this->assertDatabaseHas('saved_cards', ['id' => $card->id]);

        // Deleting the default promotes the remaining card.
        $this->actingAs($customer)->delete(route('billing.cards.destroy', $second))->assertRedirect(route('billing.cards.index'));
        $this->assertDatabaseMissing('saved_cards', ['id' => $second->id]);
        $this->assertTrue(AuditLog::where('action', 'saved_card.removed')->where('subject_id', $second->id)->exists());
        $this->assertTrue($card->fresh()->is_default);
        $this->assertTrue(AuditLog::where('action', 'saved_card.default_changed')
            ->where('subject_id', $card->id)
            ->where('details', 'like', '%auto_promoted%')
            ->exists());

        $this->actingAs($customer)->delete(route('billing.cards.destroy', $card))->assertRedirect(route('billing.cards.index'));
        $this->assertSame(0, SavedCard::where('user_id', $customer->id)->count());
    }

    public function test_saved_card_validation_rejects_bad_luhn_and_expired_cards_without_flashing_the_pan(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)
            ->from(route('billing.cards.index'))
            ->post(route('billing.cards.store'), [
                'holder_name' => 'Alice Test',
                'card_number' => '4242424242424241', // fails Luhn
                'exp_month' => 12,
                'exp_year' => now()->year + 3,
                'billing_zip' => '38118',
            ])
            ->assertRedirect(route('billing.cards.index'))
            ->assertSessionHasErrors('card_number');
        $this->assertSame(0, SavedCard::count());
        $this->assertNull(session()->getOldInput('card_number'));

        // Past expiry: either the year is before the current year or the month is in the past.
        $pastMonth = now()->month > 1 ? now()->month - 1 : 12;
        $pastYear = now()->month > 1 ? now()->year : now()->year - 1;
        $expectedError = now()->month > 1 ? 'exp_month' : 'exp_year';

        $this->actingAs($customer)
            ->from(route('billing.cards.index'))
            ->post(route('billing.cards.store'), [
                'holder_name' => 'Alice Test',
                'card_number' => self::VISA,
                'exp_month' => $pastMonth,
                'exp_year' => $pastYear,
                'billing_zip' => '38118',
            ])
            ->assertRedirect(route('billing.cards.index'))
            ->assertSessionHasErrors($expectedError);
        $this->assertSame(0, SavedCard::count());
        $this->assertNull(session()->getOldInput('card_number'));

        // Required fields still fail cleanly.
        $this->actingAs($customer)
            ->from(route('billing.cards.index'))
            ->post(route('billing.cards.store'), [])
            ->assertRedirect(route('billing.cards.index'))
            ->assertSessionHasErrors(['holder_name', 'card_number', 'exp_month', 'exp_year', 'billing_zip']);
        $this->assertSame(0, SavedCard::count());
    }

    // ------------------------------------------------------------------ admin reveal + vault

    public function test_admin_and_officer_can_reveal_a_saved_card_with_audit_but_customers_cannot(): void
    {
        $customer = $this->customer();
        $card = $this->savedCard($customer, self::VISA, true);
        $admin = $this->admin();

        $response = $this->actingAs($admin)->postJson(route('admin.billing.cards.reveal', $card));
        $response->assertOk()
            ->assertJsonPath('number', self::VISA)
            ->assertJsonPath('brand', 'Visa')
            ->assertJsonPath('last4', '4242')
            ->assertJsonPath('exp', '12/' . substr((string) (now()->year + 3), -2));
        $this->assertStringContainsString('CVC', (string) $response->json('cvc_note'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $log = AuditLog::where('action', 'payment.card_revealed')->where('subject_id', $card->id)->firstOrFail();
        $details = $log->detailsArray();
        $this->assertSame($customer->id, $details['user_id']);
        $this->assertSame('4242', $details['last4']);
        $this->assertStringNotContainsString(self::VISA, (string) $log->details);

        // Customers (non-staff) are forbidden.
        $this->actingAs($customer)->postJson(route('admin.billing.cards.reveal', $card))->assertForbidden();

        // Officers are staff and may reveal through the same audited endpoint.
        $officer = User::factory()->create(['name' => 'Olivia Officer', 'role' => 'officer', 'is_active' => true]);
        $this->actingAs($officer)->postJson(route('admin.billing.cards.reveal', $card))
            ->assertOk()
            ->assertJsonPath('number', self::VISA);
        $this->assertSame(2, AuditLog::where('action', 'payment.card_revealed')->where('subject_id', $card->id)->count());

        // Vault page lists cards as masked virtual cards with reveal buttons — no PAN, no ciphertext.
        $html = $this->actingAs($admin)->get(route('admin.billing.cards'))->assertOk()->getContent();
        $this->assertStringNotContainsString(self::VISA, $html);
        $this->assertStringNotContainsString($card->getRawOriginal('pan_encrypted'), $html);
        $this->assertStringContainsString('4242', $html);
        $this->assertStringContainsString('vcard', $html);
        $this->assertStringContainsString('js-reveal', $html);

        // Customer lookup.
        $this->actingAs($admin)->get(route('admin.billing.cards', ['q' => $customer->email]))
            ->assertOk()
            ->assertSee($customer->name)
            ->assertSee('4242')
            ->assertDontSee(self::VISA);

        // Existing PaymentCapture data is shown as masked virtual cards on the vault page too.
        $shipment = $this->shipmentFor($customer, ['rate_amount' => 61.00]);
        $capture = $this->captureFor($shipment, 'charged', 61.00);
        $captureHtml = $this->actingAs($admin)->get(route('admin.billing.cards'))->assertOk()->getContent();
        $this->assertStringContainsString(__('billing.admin.recent_captures_title'), $captureHtml);
        $this->assertStringContainsString('4242', $captureHtml);
        $this->assertStringNotContainsString(self::VISA, $captureHtml);
        $this->assertStringContainsString(route('admin.payments.show', $capture), $captureHtml);
    }

    // ------------------------------------------------------------------ admin invoice editor

    public function test_admin_can_edit_invoice_items_and_totals_and_transition_statuses(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($customer, ['rate_amount' => 100.00]);
        $invoice = InvoiceService::ensureForShipment($shipment);
        $item = $invoice->items->first();

        // Change an existing line, add a line, add fees, notes and due date.
        $this->actingAs($admin)->put(route('admin.billing.invoices.update', $invoice), [
            'items' => [
                $item->id => ['description' => 'Adjusted base rate', 'qty' => 2, 'unit_amount' => 40],
            ],
            'new_items' => [
                ['description' => 'Handling fee', 'qty' => 1, 'unit_amount' => 5],
            ],
            'fees' => 2.50,
            'notes' => 'Adjusted by admin.',
            'due_date' => '2027-01-15',
        ])->assertRedirect(route('admin.billing.invoices.show', $invoice));

        $invoice->refresh()->load('items');
        $this->assertSame('85.00', (string) $invoice->subtotal);
        $this->assertSame('2.50', (string) $invoice->fees);
        $this->assertSame('87.50', (string) $invoice->total);
        $this->assertCount(2, $invoice->items);
        $this->assertSame('Adjusted base rate', $invoice->items[0]->description);
        $this->assertSame('80.00', (string) $invoice->items[0]->amount);
        $this->assertSame('2.00', (string) $invoice->items[0]->qty);
        $this->assertSame('40.00', (string) $invoice->items[0]->unit_amount);
        $this->assertSame('Handling fee', $invoice->items[1]->description);
        $this->assertSame('5.00', (string) $invoice->items[1]->amount);
        $this->assertSame('Adjusted by admin.', $invoice->notes);
        $this->assertSame('2027-01-15', $invoice->due_date->toDateString());

        $updatedLog = AuditLog::where('action', 'invoice.updated')->where('subject_id', $invoice->id)->firstOrFail();
        $updatedDetails = $updatedLog->detailsArray();
        $this->assertSame('100.00', $updatedDetails['before']['total']);
        $this->assertSame('87.50', $updatedDetails['after']['total']);
        $this->assertSame(1, $updatedDetails['items_created']);

        // Remove the added line and clear fees: subtotal/total recompute from the remaining item.
        $this->actingAs($admin)->put(route('admin.billing.invoices.update', $invoice), [
            'items' => [
                $item->id => ['description' => 'Adjusted base rate', 'qty' => 2, 'unit_amount' => 40],
            ],
            'remove_items' => [$invoice->items[1]->id],
            'fees' => 0,
            'notes' => 'Final.',
        ])->assertRedirect(route('admin.billing.invoices.show', $invoice));

        $invoice->refresh()->load('items');
        $this->assertCount(1, $invoice->items);
        $this->assertSame('80.00', (string) $invoice->subtotal);
        $this->assertSame('0.00', (string) $invoice->fees);
        $this->assertSame('80.00', (string) $invoice->total);

        // Mark paid (manual) — no capture exists, so paid_at is set and payment_capture_id stays null.
        $this->actingAs($admin)->post(route('admin.billing.invoices.mark-paid', $invoice))
            ->assertRedirect(route('admin.billing.invoices.show', $invoice));
        $invoice->refresh();
        $this->assertTrue($invoice->paid());
        $this->assertNotNull($invoice->paid_at);
        $this->assertNull($invoice->payment_capture_id);
        $this->assertTrue(AuditLog::where('action', 'invoice.paid')->where('subject_id', $invoice->id)->exists());

        // A paid invoice cannot be voided.
        $this->actingAs($admin)->post(route('admin.billing.invoices.void', $invoice), ['reason' => 'test'])
            ->assertSessionHas('error');
        $this->assertTrue($invoice->fresh()->isPaid());

        // Voiding an unpaid invoice is audited; a void invoice cannot be paid.
        $shipment2 = $this->shipmentFor($customer, ['rate_amount' => 20.00]);
        $invoice2 = InvoiceService::ensureForShipment($shipment2);
        $this->actingAs($admin)->post(route('admin.billing.invoices.void', $invoice2), ['reason' => 'Duplicate'])
            ->assertRedirect(route('admin.billing.invoices.show', $invoice2));
        $invoice2->refresh();
        $this->assertTrue($invoice2->isVoid());
        $this->assertTrue(AuditLog::where('action', 'invoice.voided')->where('subject_id', $invoice2->id)->exists());
        $voidLog = AuditLog::where('action', 'invoice.voided')->where('subject_id', $invoice2->id)->firstOrFail();
        $this->assertSame('Duplicate', $voidLog->detailsArray()['reason']);

        $this->actingAs($customer)
            ->post(route('billing.invoices.pay.submit', $invoice2), $this->cardPayload())
            ->assertRedirect(route('billing.invoices.show', $invoice2));
        $this->assertTrue($invoice2->fresh()->isVoid());
        $this->assertSame(0, PaymentCapture::where('shipment_id', $shipment2->id)->count());
    }

    public function test_admin_mark_paid_links_a_settling_capture_when_present(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($customer, ['rate_amount' => 45.00]);
        $invoice = InvoiceService::ensureForShipment($shipment);
        $capture = $this->captureFor($shipment, 'charged', 45.00);

        $this->actingAs($admin)->post(route('admin.billing.invoices.mark-paid', $invoice))
            ->assertRedirect(route('admin.billing.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertTrue($invoice->paid());
        $this->assertSame($capture->id, $invoice->payment_capture_id);
        $this->actingAs($admin)->get(route('admin.billing.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('4242')
            ->assertSee(route('admin.payments.show', $capture));
    }

    // ------------------------------------------------------------------ admin pages + generate

    public function test_admin_billing_console_pages_and_generate_missing_invoices(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, ['rate_amount' => 64.50]);

        $this->assertSame(1, InvoiceService::missingCount());

        $this->actingAs($admin)->get(route('admin.billing.index'))
            ->assertOk()
            ->assertSee(__('billing.admin.generate_missing'))
            ->assertSee(trans_choice('billing.admin.missing_notice', 1, ['count' => 1]));

        $this->actingAs($admin)->post(route('admin.billing.generate'))->assertRedirect();
        $this->assertSame(0, InvoiceService::missingCount());
        $invoice = Invoice::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertSame('64.50', (string) $invoice->total);
        $this->assertTrue(AuditLog::where('action', 'invoice.generated')->exists());

        $this->actingAs($admin)->get(route('admin.billing.index', ['q' => $invoice->number]))->assertOk()->assertSee($invoice->number);
        $this->actingAs($admin)->get(route('admin.billing.index', ['status' => 'unpaid']))->assertOk()->assertSee($invoice->number);
        $this->actingAs($admin)->get(route('admin.billing.index', ['status' => 'paid']))->assertOk()->assertDontSee($invoice->number);
        $this->actingAs($admin)->get(route('admin.billing.cards'))->assertOk();
        $this->actingAs($admin)->get(route('admin.billing.invoices.show', $invoice))->assertOk()->assertSee($invoice->number);
        $this->actingAs($admin)->get(route('admin.billing.statements', [
            'customer' => 'user:' . $customer->id,
            'month' => now()->format('Y-m'),
        ]))->assertOk()->assertSee($invoice->number)->assertSee($customer->email);

        // "Generate missing" with nothing missing reports cleanly.
        $this->actingAs($admin)->post(route('admin.billing.generate'))->assertRedirect()->assertSessionHas('success');

        $this->actingAs($customer)->get(route('admin.billing.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.billing.cards'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.billing.statements'))->assertForbidden();
    }

    // ------------------------------------------------------------------ statements + pay-all

    public function test_monthly_statement_lists_invoices_and_pay_all_creates_one_capture_per_invoice(): void
    {
        $customer = $this->customer('Statement Customer');
        $other = $this->customer('Someone Else');
        $month = now()->format('Y-m');

        $s1 = $this->shipmentFor($customer, ['rate_amount' => 40.00]);
        $s2 = $this->shipmentFor($customer, ['rate_amount' => 60.00]);
        $sOther = $this->shipmentFor($other, ['rate_amount' => 999.00]);

        // Viewing the statement lazily generates the month's invoices for this customer only.
        $this->actingAs($customer)->get(route('billing.statement', ['month' => $month]))
            ->assertOk()
            ->assertSee('$100.00');
        $inv1 = Invoice::where('shipment_id', $s1->id)->firstOrFail();
        $inv2 = Invoice::where('shipment_id', $s2->id)->firstOrFail();
        $this->assertSame(0, Invoice::where('shipment_id', $sOther->id)->count());

        $this->actingAs($customer)->get(route('billing.statement', ['month' => $month]))
            ->assertOk()
            ->assertSee($inv1->number)
            ->assertSee($inv2->number)
            ->assertSee($s1->tracking_number);

        // Another customer's statement does not include these invoices.
        $this->actingAs($other)->get(route('billing.statement', ['month' => $month]))
            ->assertOk()
            ->assertDontSee($inv1->number)
            ->assertDontSee($inv2->number);

        // Pay-all with the default saved card.
        $card = $this->savedCard($customer, self::VISA, true);

        $this->actingAs($customer)->get(route('billing.statement.pay', ['month' => $month]))
            ->assertOk()
            ->assertSee($inv1->number)
            ->assertSee($inv2->number);

        $this->actingAs($customer)->post(route('billing.statement.pay.submit', ['month' => $month]), [])
            ->assertRedirect(route('billing.statement', ['month' => $month]));

        $inv1->refresh();
        $inv2->refresh();
        $this->assertTrue($inv1->isPaid());
        $this->assertTrue($inv2->isPaid());

        $cap1 = PaymentCapture::where('shipment_id', $s1->id)->firstOrFail();
        $cap2 = PaymentCapture::where('shipment_id', $s2->id)->firstOrFail();
        $this->assertSame('40.00', (string) $cap1->amount);
        $this->assertSame('60.00', (string) $cap2->amount);
        $this->assertSame('charged', $cap1->status);
        $this->assertSame('charged', $cap2->status);
        $this->assertSame($cap1->id, $inv1->payment_capture_id);
        $this->assertSame($cap2->id, $inv2->payment_capture_id);
        $this->assertSame(2, AuditLog::where('action', 'invoice.paid')->where('subject_type', Invoice::class)->whereIn('subject_id', [$inv1->id, $inv2->id])->count());
        $this->assertNotNull($card->fresh()->last_used_at);

        // Statement now reads all paid; the pay page redirects away.
        $this->actingAs($customer)->get(route('billing.statement', ['month' => $month]))
            ->assertOk()
            ->assertSee(__('billing.statements.all_paid'));
        $this->actingAs($customer)->get(route('billing.statement.pay', ['month' => $month]))
            ->assertRedirect(route('billing.statement', ['month' => $month]));

        // Month-picker redirect and bad-month handling.
        $this->actingAs($customer)->get(route('billing.statement.current', ['month' => $month]))
            ->assertRedirect(route('billing.statement', ['month' => $month]));
        $this->actingAs($customer)->get('/portal/billing/statement/2026-13')->assertNotFound();
        $this->actingAs($customer)->get(route('billing.index'))->assertOk()->assertSee($inv1->number);
    }

    // ------------------------------------------------------------------ guest signed pay link

    public function test_guest_invoice_uses_a_signed_pay_link_and_marks_paid_on_success(): void
    {
        $shipment = $this->shipmentFor(null, [
            'guest_email' => 'guest@example.com',
            'sender_email' => 'guest@example.com',
            'rate_amount' => 55.00,
        ]);
        $invoice = InvoiceService::ensureForShipment($shipment);

        $this->assertTrue($invoice->isGuest());
        $this->assertSame('guest@example.com', $invoice->guest_email);
        $showUrl = $invoice->guestPayUrl();
        $this->assertNotNull($showUrl);

        // Unsigned requests are rejected; the signed page works and never contains a PAN.
        $this->get('/portal/billing/guest/invoice/' . $invoice->id . '/pay')->assertForbidden();
        $html = $this->get($showUrl)->assertOk()->assertSee($invoice->number)->getContent();
        $this->assertStringContainsString('card_number', $html);
        $this->assertStringNotContainsString(self::VISA, $html);

        // The POST target is separately signed.
        $submitUrl = URL::temporarySignedRoute('billing.guest.pay.submit', now()->addDay(), ['invoice' => $invoice->id]);
        $this->post($submitUrl, $this->cardPayload())->assertRedirect();

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
        $capture = PaymentCapture::findOrFail($invoice->payment_capture_id);
        $this->assertNull($capture->user_id);
        $this->assertSame('guest@example.com', $capture->guest_email);
        $this->assertSame('55.00', (string) $capture->amount);
        $this->assertSame('charged', $capture->status);
        $this->assertSame(self::VISA, $capture->fullNumber());
        $this->assertTrue(AuditLog::where('action', 'invoice.paid')->where('subject_id', $invoice->id)->exists());

        // The signed page now shows the paid state; re-posting does not charge again.
        $this->get(URL::temporarySignedRoute('billing.guest.pay.show', now()->addDay(), ['invoice' => $invoice->id]))
            ->assertOk()
            ->assertSee(__('billing.guest.paid_title'));
        $this->post($submitUrl, $this->cardPayload())->assertRedirect();
        $this->assertSame(1, PaymentCapture::where('shipment_id', $shipment->id)->count());

        // Account invoices are not exposed through the guest pay route, even with a signed URL.
        $customer = $this->customer();
        $accountInvoice = InvoiceService::ensureForShipment($this->shipmentFor($customer, ['rate_amount' => 10.00]));
        $this->get(URL::temporarySignedRoute('billing.guest.pay.show', now()->addDay(), ['invoice' => $accountInvoice->id]))
            ->assertNotFound();

        // Tampered signed URL is rejected.
        $this->get($showUrl . '&tamper=1')->assertForbidden();
    }

    // ------------------------------------------------------------------ shipping-wizard contract

    public function test_capture_saved_card_contract_charges_the_shipment_and_auto_pays_its_invoice(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, ['rate_amount' => 33.25]);
        $card = $this->savedCard($customer, self::MASTERCARD, true);

        $capture = app(PaymentCaptureService::class)->captureSavedCard($shipment, $card, $customer, '127.0.0.1');

        $this->assertSame('charged', $capture->status);
        $this->assertSame('33.25', (string) $capture->amount);
        $this->assertSame('Mastercard', $capture->brand);
        $this->assertSame('4444', $capture->last4);
        $this->assertSame($shipment->id, $capture->shipment_id);
        $this->assertSame($customer->id, $capture->user_id);
        $this->assertSame(self::MASTERCARD, $capture->fullNumber());
        $this->assertNotNull($card->fresh()->last_used_at);
        $this->assertTrue(AuditLog::where('action', 'payment.card_captured')->where('subject_id', $shipment->id)->exists());

        // Because the capture is charged, the lazily-created invoice is already paid.
        $invoice = InvoiceService::ensureForShipment($shipment);
        $this->assertTrue($invoice->paid());
        $this->assertSame($capture->id, $invoice->payment_capture_id);
    }

    public function test_capture_saved_card_contract_rejects_another_customers_card_and_expired_cards(): void
    {
        $customer = $this->customer();
        $other = $this->customer('Other Person');
        $shipment = $this->shipmentFor($customer, ['rate_amount' => 12.00]);
        $otherCard = $this->savedCard($other, self::VISA, true);

        try {
            app(PaymentCaptureService::class)->captureSavedCard($shipment, $otherCard, $customer, '127.0.0.1');
            $this->fail('A customer must not be able to charge another customer\'s saved card.');
        } catch (AuthorizationException) {
            // expected
        }
        $this->assertSame(0, PaymentCapture::where('shipment_id', $shipment->id)->count());

        $expired = $this->savedCard($customer, self::VISA, true, [
            'exp_month' => '01',
            'exp_year' => (string) (now()->year - 1),
        ]);
        try {
            app(PaymentCaptureService::class)->captureSavedCard($shipment, $expired, $customer, '127.0.0.1');
            $this->fail('An expired saved card must not be charged.');
        } catch (ValidationException) {
            // expected
        }
        $this->assertSame(0, PaymentCapture::where('shipment_id', $shipment->id)->count());

        $invoice = InvoiceService::ensureForShipment($shipment);
        try {
            app(PaymentCaptureService::class)->captureInvoiceWithSavedCard($invoice, $expired, $customer, '127.0.0.1');
            $this->fail('An expired saved card must not be charged for an invoice.');
        } catch (ValidationException) {
            // expected
        }
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);
    }
}
