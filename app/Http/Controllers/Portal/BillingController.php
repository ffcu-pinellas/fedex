<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\SavedCard;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\PaymentCaptureService;
use App\Support\ClientIp;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * C4 customer billing + saved cards + guest signed pay links.
 *
 * Security notes:
 *  - every invoice/card lookup is scoped to the signed-in owner (403 otherwise);
 *  - card form input is never flashed back to the session and never logged;
 *  - full PANs are only handled inside SavedCard/Crypt or the reveal endpoint.
 */
class BillingController extends Controller
{
    // ------------------------------------------------------------------ customer: overview

    public function index(Request $request)
    {
        $user = $request->user();

        // Lazy generation: make sure every shipment on the account has an invoice
        // before rendering the overview, then settle any capture charged by ops.
        InvoiceService::ensureForUser($user);
        InvoiceService::syncForUser($user);

        $invoices = Invoice::with(['shipment', 'paymentCapture'])
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $paidTotal = round($invoices->filter(fn (Invoice $i) => $i->isPaid())->sum(fn (Invoice $i) => (float) $i->total), 2);
        $unpaidTotal = round($invoices->filter(fn (Invoice $i) => $i->isUnpaid())->sum(fn (Invoice $i) => (float) $i->total), 2);
        $unpaidCount = $invoices->filter(fn (Invoice $i) => $i->isUnpaid())->count();
        $overdueCount = $invoices->filter(fn (Invoice $i) => $i->isOverdue())->count();

        // Monthly statement cards, grouped by the shipment month the statement covers.
        $statementGroups = $invoices
            ->groupBy(function (Invoice $i) {
                $date = $i->shipment?->created_at ?? $i->created_at;

                return $date ? $date->format('Y-m') : now()->format('Y-m');
            })
            ->map(function ($rows, $month) {
                return [
                    'month' => $month,
                    'label' => InvoiceService::monthLabel($month),
                    'count' => $rows->count(),
                    'paid' => round($rows->filter(fn (Invoice $i) => $i->isPaid())->sum(fn (Invoice $i) => (float) $i->total), 2),
                    'unpaid' => round($rows->filter(fn (Invoice $i) => $i->isUnpaid())->sum(fn (Invoice $i) => (float) $i->total), 2),
                    'unpaid_count' => $rows->filter(fn (Invoice $i) => $i->isUnpaid())->count(),
                ];
            })
            ->sortKeysDesc()
            ->values();

        $cards = SavedCard::where('user_id', $user->id)
            ->orderByDesc('is_default')->orderByDesc('id')->get();

        return view('portal.billing.index', [
            'invoices' => $invoices,
            'paidTotal' => $paidTotal,
            'unpaidTotal' => $unpaidTotal,
            'unpaidCount' => $unpaidCount,
            'overdueCount' => $overdueCount,
            'statementGroups' => $statementGroups,
            'cards' => $cards,
        ]);
    }

    // ------------------------------------------------------------------ customer: invoice + pay

    public function showInvoice(Request $request, Invoice $invoice)
    {
        $this->authorizeOwner($request->user(), $invoice);

        InvoiceService::syncInvoice($invoice);
        $invoice->load(['items', 'shipment.service', 'paymentCapture', 'user']);

        $cards = SavedCard::where('user_id', $request->user()->id)
            ->orderByDesc('is_default')->orderByDesc('id')->get();

        return view('portal.billing.invoice', [
            'invoice' => $invoice,
            'cards' => $cards,
            'defaultCard' => $cards->first(fn (SavedCard $c) => $c->is_default),
        ]);
    }

    public function payForm(Request $request, Invoice $invoice)
    {
        $this->authorizeOwner($request->user(), $invoice);

        InvoiceService::syncInvoice($invoice);

        if ($invoice->isVoid()) {
            return redirect()->route('billing.invoices.show', $invoice)
                ->with('error', __('billing.flash.void_not_payable'));
        }
        if ($invoice->isPaid()) {
            return redirect()->route('billing.invoices.show', $invoice)
                ->with('success', __('billing.flash.already_paid'));
        }

        $invoice->load(['items', 'shipment.service', 'paymentCapture']);
        $cards = SavedCard::where('user_id', $request->user()->id)
            ->orderByDesc('is_default')->orderByDesc('id')->get();

        return view('portal.billing.pay', [
            'invoice' => $invoice,
            'cards' => $cards,
            'defaultCard' => $cards->first(fn (SavedCard $c) => $c->is_default),
        ]);
    }

    public function pay(Request $request, Invoice $invoice)
    {
        $user = $request->user();
        $this->authorizeOwner($user, $invoice);

        InvoiceService::syncInvoice($invoice);

        if ($invoice->isVoid()) {
            return redirect()->route('billing.invoices.show', $invoice)
                ->with('error', __('billing.flash.void_not_payable'));
        }
        if ($invoice->isPaid()) {
            return redirect()->route('billing.invoices.show', $invoice)
                ->with('success', __('billing.flash.already_paid'));
        }

        $ip = ClientIp::fromRequest($request);

        try {
            $payment = $this->resolvePayment($request, $user);
            $capture = $this->captureForInvoice($invoice, $payment, $user, $ip);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput($this->safeOldInput($request));
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('invoice pay failed', [
                'invoice_id' => $invoice->id,
                'error' => Str::limit((string) $e->getMessage(), 200),
            ]);

            return back()->withErrors(['payment' => __('billing.flash.pay_failed')])->withInput($this->safeOldInput($request));
        }

        return redirect()->route('billing.invoices.show', $invoice)->with('success', __('billing.flash.invoice_paid', [
            'number' => $invoice->number,
            'amount' => number_format((float) $capture->amount, 2),
        ]));
    }

    // ------------------------------------------------------------------ customer: statements

    /** Month-picker landing: /portal/billing/statement?month=YYYY-MM → canonical URL. */
    public function statementCurrent(Request $request)
    {
        $month = (string) $request->query('month', now()->format('Y-m'));
        if (InvoiceService::monthRange($month) === null) {
            $month = now()->format('Y-m');
        }

        return redirect()->route('billing.statement', ['month' => $month]);
    }

    public function statement(Request $request, string $month)
    {
        $month = $this->assertMonth($month);
        $user = $request->user();

        $statement = InvoiceService::statementForUser($user, $month);

        $months = InvoiceService::monthOptions(12);
        if (! isset($months[$month])) {
            $months = [$month => InvoiceService::monthLabel($month)] + $months;
        }

        $cards = SavedCard::where('user_id', $user->id)
            ->orderByDesc('is_default')->orderByDesc('id')->get();

        return view('portal.billing.statement', [
            'statement' => $statement,
            'months' => $months,
            'cards' => $cards,
            'defaultCard' => $cards->first(fn (SavedCard $c) => $c->is_default),
            'month' => $month,
        ]);
    }

    public function statementPayForm(Request $request, string $month)
    {
        $month = $this->assertMonth($month);
        $user = $request->user();

        $statement = InvoiceService::statementForUser($user, $month);
        if ($statement['unpaidInvoices']->isEmpty()) {
            return redirect()->route('billing.statement', ['month' => $month])
                ->with('success', __('billing.flash.nothing_to_pay'));
        }

        $cards = SavedCard::where('user_id', $user->id)
            ->orderByDesc('is_default')->orderByDesc('id')->get();

        return view('portal.billing.statement-pay', [
            'statement' => $statement,
            'month' => $month,
            'cards' => $cards,
            'defaultCard' => $cards->first(fn (SavedCard $c) => $c->is_default),
        ]);
    }

    public function statementPay(Request $request, string $month)
    {
        $month = $this->assertMonth($month);
        $user = $request->user();

        $statement = InvoiceService::statementForUser($user, $month);
        $unpaid = $statement['unpaidInvoices'];
        if ($unpaid->isEmpty()) {
            return redirect()->route('billing.statement', ['month' => $month])
                ->with('success', __('billing.flash.nothing_to_pay'));
        }

        $ip = ClientIp::fromRequest($request);

        try {
            $payment = $this->resolvePayment($request, $user);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput($this->safeOldInput($request));
        }

        $service = app(PaymentCaptureService::class);
        $paid = 0;
        $failed = 0;
        $paidTotal = 0.0;
        $lastError = null;

        foreach ($unpaid as $invoice) {
            $fresh = $invoice->fresh();
            if (! $fresh || ! $fresh->isUnpaid()) {
                continue;
            }
            try {
                $capture = $this->captureForInvoice($fresh, $payment, $user, $ip);
                $paid++;
                $paidTotal += (float) $capture->amount;
            } catch (ValidationException $e) {
                $failed++;
                $lastError = collect($e->errors())->flatten()->first() ?: $e->getMessage();
            } catch (AuthorizationException $e) {
                $failed++;
                $lastError = $e->getMessage();
            } catch (\Throwable $e) {
                $failed++;
                $lastError = __('billing.flash.pay_failed');
                Log::error('statement pay failed', [
                    'invoice_id' => $invoice->id,
                    'error' => Str::limit((string) $e->getMessage(), 200),
                ]);
            }
        }

        if ($paid > 0) {
            $redirect = redirect()->route('billing.statement', ['month' => $month])
                ->with('success', __('billing.flash.statement_paid', [
                    'count' => $paid,
                    'amount' => number_format($paidTotal, 2),
                ]));
            if ($failed > 0) {
                $redirect->with('error', __('billing.flash.statement_partial', ['count' => $failed, 'reason' => $lastError ?: '']));
            }

            return $redirect;
        }

        return back()->withErrors(['payment' => $lastError ?: __('billing.flash.pay_failed')])
            ->withInput($this->safeOldInput($request));
    }

    // ------------------------------------------------------------------ customer: saved cards

    public function cards(Request $request)
    {
        $user = $request->user();
        $cards = SavedCard::where('user_id', $user->id)
            ->orderByDesc('is_default')->orderByDesc('id')->get();

        return view('portal.billing.cards', ['cards' => $cards]);
    }

    public function storeCard(Request $request)
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'holder_name' => ['required', 'string', 'max:120'],
            'card_number' => ['required', 'string', 'max:30'],
            'exp_month' => ['required', 'integer', 'between:1,12'],
            'exp_year' => ['required', 'integer', 'between:' . now()->year . ',' . (now()->year + 20)],
            'billing_zip' => ['required', 'string', 'max:20'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($this->safeOldInput($request));
        }

        $digits = preg_replace('/\D/', '', (string) $request->input('card_number')) ?? '';
        if (! SavedCard::luhnOk($digits)) {
            return back()->withErrors(['card_number' => __('billing.cards.invalid_number')])
                ->withInput($this->safeOldInput($request));
        }

        $month = (int) $request->input('exp_month');
        $year = (int) $request->input('exp_year');
        $expEnd = Carbon::create($year, $month, 1)->endOfMonth();
        if ($expEnd->isPast()) {
            return back()->withErrors(['exp_month' => __('billing.cards.invalid_expiry')])
                ->withInput($this->safeOldInput($request));
        }

        $brand = SavedCard::detectBrand($digits);
        $last4 = substr($digits, -4);
        $wantDefault = $request->boolean('is_default');

        $card = DB::transaction(function () use ($user, $digits, $brand, $last4, $month, $year, $request, $wantDefault) {
            $existingCount = SavedCard::where('user_id', $user->id)->count();
            $makeDefault = $existingCount === 0 || $wantDefault;
            if ($makeDefault) {
                SavedCard::where('user_id', $user->id)->update(['is_default' => false]);
            }

            return SavedCard::create([
                'user_id' => $user->id,
                'brand' => $brand,
                'last4' => $last4,
                'exp_month' => sprintf('%02d', $month),
                'exp_year' => (string) $year,
                'holder_name' => trim((string) $request->input('holder_name')),
                'billing_zip' => trim((string) $request->input('billing_zip')),
                'pan_encrypted' => Crypt::encryptString($digits),
                'is_default' => $makeDefault,
            ]);
        });

        AuditLog::record('saved_card.added', $card, [
            'user_id' => $user->id,
            'card_id' => $card->id,
            'brand' => $card->brand,
            'last4' => $card->last4,
            'is_default' => $card->is_default,
        ], $user);

        if ($card->is_default && SavedCard::where('user_id', $user->id)->count() > 1) {
            AuditLog::record('saved_card.default_changed', $card, [
                'user_id' => $user->id,
                'card_id' => $card->id,
                'brand' => $card->brand,
                'last4' => $card->last4,
                'reason' => 'added_as_default',
            ], $user);
        }

        return redirect()->route('billing.cards.index')->with('success', __('billing.flash.card_added', [
            'brand' => $card->brand_label,
            'last4' => $card->last4,
        ]));
    }

    public function setDefaultCard(Request $request, SavedCard $card)
    {
        $user = $request->user();
        abort_unless((int) $card->user_id === (int) $user->id, 403, 'You can only manage your own saved cards.');

        DB::transaction(function () use ($user, $card) {
            SavedCard::where('user_id', $user->id)->where('id', '!=', $card->id)->update(['is_default' => false]);
            $card->forceFill(['is_default' => true])->save();
        });

        AuditLog::record('saved_card.default_changed', $card, [
            'user_id' => $user->id,
            'card_id' => $card->id,
            'brand' => $card->brand,
            'last4' => $card->last4,
            'reason' => 'customer_selected',
        ], $user);

        return redirect()->route('billing.cards.index')->with('success', __('billing.flash.default_changed', [
            'brand' => $card->brand_label,
            'last4' => $card->last4,
        ]));
    }

    public function destroyCard(Request $request, SavedCard $card)
    {
        $user = $request->user();
        abort_unless((int) $card->user_id === (int) $user->id, 403, 'You can only manage your own saved cards.');

        $wasDefault = (bool) $card->is_default;
        $meta = ['user_id' => $user->id, 'card_id' => $card->id, 'brand' => $card->brand, 'last4' => $card->last4];

        $promoted = DB::transaction(function () use ($user, $card, $wasDefault) {
            $card->delete();
            if (! $wasDefault) {
                return null;
            }
            $next = SavedCard::where('user_id', $user->id)->orderByDesc('id')->first();
            if ($next) {
                $next->forceFill(['is_default' => true])->save();

                return $next;
            }

            return null;
        });

        AuditLog::record('saved_card.removed', $card, $meta, $user);

        if ($promoted) {
            AuditLog::record('saved_card.default_changed', $promoted, [
                'user_id' => $user->id,
                'card_id' => $promoted->id,
                'brand' => $promoted->brand,
                'last4' => $promoted->last4,
                'reason' => 'auto_promoted',
            ], $user);
        }

        return redirect()->route('billing.cards.index')->with('success', __('billing.flash.card_removed', [
            'brand' => $card->brand_label,
            'last4' => $card->last4,
        ]));
    }

    // ------------------------------------------------------------------ guest signed pay links

    public function guestPayShow(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->isGuest(), 404);
        abort_if($invoice->isVoid(), 404);

        InvoiceService::syncInvoice($invoice);
        $invoice->load(['items', 'shipment.service', 'paymentCapture']);

        $submitUrl = URL::temporarySignedRoute('billing.guest.pay.submit', now()->addDays(7), ['invoice' => $invoice->id]);

        return view('portal.billing.guest-pay', [
            'invoice' => $invoice,
            'submitUrl' => $submitUrl,
        ]);
    }

    public function guestPaySubmit(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->isGuest(), 404);
        abort_if($invoice->isVoid(), 404);

        $showUrl = URL::temporarySignedRoute('billing.guest.pay.show', now()->addDays(7), ['invoice' => $invoice->id]);

        InvoiceService::syncInvoice($invoice);

        if ($invoice->isPaid()) {
            return redirect()->to($showUrl)->with('success', __('billing.flash.already_paid'));
        }

        $validator = Validator::make($request->all(), [
            'card_number' => ['required', 'string', 'max:30'],
            'card_exp' => ['required', 'string', 'max:10'],
            'card_cvc' => ['required', 'string', 'max:6'],
            'card_name' => ['required', 'string', 'max:120'],
            'card_zip' => ['nullable', 'string', 'max:20'],
        ]);
        if ($validator->fails()) {
            return redirect()->to($showUrl)->withErrors($validator)->withInput($this->safeOldInput($request));
        }

        try {
            $capture = app(PaymentCaptureService::class)->captureInvoice(
                $invoice,
                $request->only(['card_number', 'card_exp', 'card_cvc', 'card_name', 'card_zip']),
                null,
                ClientIp::fromRequest($request),
            );
        } catch (ValidationException $e) {
            return redirect()->to($showUrl)->withErrors($e->errors())->withInput($this->safeOldInput($request));
        } catch (\Throwable $e) {
            Log::error('guest invoice pay failed', [
                'invoice_id' => $invoice->id,
                'error' => Str::limit((string) $e->getMessage(), 200),
            ]);

            return redirect()->to($showUrl)->with('error', __('billing.flash.pay_failed'));
        }

        return redirect()->to($showUrl)->with('success', __('billing.flash.invoice_paid', [
            'number' => $invoice->number,
            'amount' => number_format((float) $capture->amount, 2),
        ]));
    }

    // ------------------------------------------------------------------ internals

    private function authorizeOwner(?User $user, Invoice $invoice): void
    {
        abort_unless($user && $invoice->user_id !== null && (int) $invoice->user_id === (int) $user->id, 403, 'You can only access your own invoices.');
    }

    private function assertMonth(string $month): string
    {
        abort_unless(InvoiceService::monthRange($month) !== null, 404);

        return $month;
    }

    /**
     * Remove raw card fields before flashing old input back to the session.
     *
     * @return array<string, mixed>
     */
    private function safeOldInput(Request $request): array
    {
        return $request->except(['card_number', 'card_cvc', '_token', '_method']);
    }

    /**
     * Decide how to pay: an explicit saved card, a new card from the form, or
     * (when neither is posted) the customer's default saved card.
     *
     * @return array{type: string, card: ?SavedCard, data: array<string, mixed>}
     *
     * @throws ValidationException
     */
    private function resolvePayment(Request $request, User $user): array
    {
        $choice = (string) $request->input('payment_choice', '');
        $savedId = null;

        if (str_starts_with($choice, 'saved:')) {
            $savedId = (int) substr($choice, 6);
        } elseif ($request->filled('saved_card_id')) {
            $savedId = (int) $request->input('saved_card_id');
        }

        $forceNew = $choice === 'new';
        $hasNewCard = trim((string) $request->input('card_number', '')) !== '';

        if (! $forceNew && $savedId !== null) {
            $card = SavedCard::where('user_id', $user->id)->find($savedId);
            if (! $card) {
                throw ValidationException::withMessages(['saved_card_id' => __('billing.pay.card_unavailable')]);
            }

            return ['type' => 'saved', 'card' => $card, 'data' => []];
        }

        if ($forceNew || $hasNewCard) {
            if (! $hasNewCard) {
                throw ValidationException::withMessages(['card_number' => __('billing.pay.card_required')]);
            }
            $validator = Validator::make($request->all(), [
                'card_number' => ['required', 'string', 'max:30'],
                'card_exp' => ['required', 'string', 'max:10'],
                'card_cvc' => ['required', 'string', 'max:6'],
                'card_name' => ['required', 'string', 'max:120'],
                'card_zip' => ['nullable', 'string', 'max:20'],
            ]);
            if ($validator->fails()) {
                throw new ValidationException($validator);
            }

            return [
                'type' => 'new',
                'card' => null,
                'data' => $request->only(['card_number', 'card_exp', 'card_cvc', 'card_name', 'card_zip']),
            ];
        }

        $default = SavedCard::defaultFor($user->id);
        if ($default) {
            return ['type' => 'saved', 'card' => $default, 'data' => []];
        }

        throw ValidationException::withMessages(['card_number' => __('billing.pay.card_required')]);
    }

    /**
     * @param  array{type: string, card: ?SavedCard, data: array<string, mixed>}  $payment
     */
    private function captureForInvoice(Invoice $invoice, array $payment, User $user, ?string $ip)
    {
        $service = app(PaymentCaptureService::class);

        if ($payment['type'] === 'saved' && $payment['card'] instanceof SavedCard) {
            return $service->captureInvoiceWithSavedCard($invoice, $payment['card'], $user, $ip);
        }

        return $service->captureInvoice($invoice, $payment['data'], $user, $ip);
    }
}
