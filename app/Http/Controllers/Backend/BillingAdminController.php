<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\PaymentCapture;
use App\Models\SavedCard;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\PaymentCaptureService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * C4 admin billing console: invoice list/editor, monthly statements, missing
 * invoice generation, and the saved-card virtual card vault (audited reveal).
 */
class BillingAdminController extends Controller
{
    // ------------------------------------------------------------------ invoices

    public function index(Request $request)
    {
        // Keep invoice status in sync with captures charged in Admin → Payments.
        InvoiceService::syncAllUnpaid();

        $q = trim(str_replace(['%', '_'], ' ', (string) $request->query('q', '')));
        $status = (string) $request->query('status', '');
        $allowed = [Invoice::STATUS_UNPAID, Invoice::STATUS_PAID, Invoice::STATUS_VOID];

        $invoices = Invoice::with(['user', 'shipment', 'paymentCapture'])
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . $q . '%';
                $query->where(function ($w) use ($like, $q) {
                    $w->where('number', 'like', $like)
                        ->orWhere('guest_email', 'like', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))
                        ->orWhereHas('shipment', fn ($s) => $s->where('tracking_number', 'like', $like));
                    if (ctype_digit($q)) {
                        $w->orWhere('id', (int) $q);
                    }
                });
            })
            ->when(in_array($status, $allowed, true), fn ($query) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $paidTotal = round((float) Invoice::where('status', Invoice::STATUS_PAID)->sum('total'), 2);
        $unpaidTotal = round((float) Invoice::where('status', Invoice::STATUS_UNPAID)->sum('total'), 2);
        $voidTotal = round((float) Invoice::where('status', Invoice::STATUS_VOID)->sum('total'), 2);
        $overdueCount = Invoice::where('status', Invoice::STATUS_UNPAID)->whereNotNull('due_date')->whereDate('due_date', '<', today())->count();
        $missingCount = InvoiceService::missingCount();
        $unpaidCount = Invoice::where('status', Invoice::STATUS_UNPAID)->count();

        return view('admin.billing.index', [
            'invoices' => $invoices,
            'q' => $q,
            'status' => $status,
            'paidTotal' => $paidTotal,
            'unpaidTotal' => $unpaidTotal,
            'voidTotal' => $voidTotal,
            'overdueCount' => $overdueCount,
            'unpaidCount' => $unpaidCount,
            'missingCount' => $missingCount,
        ]);
    }

    public function generate(Request $request)
    {
        $created = InvoiceService::generateMissing();

        if ($created > 0) {
            AuditLog::record('invoice.generated', null, ['count' => $created], $request->user());
        }

        return back()->with('success', $created > 0
            ? __('billing.admin.generated', ['count' => $created])
            : __('billing.admin.nothing_to_generate'));
    }

    public function showInvoice(Invoice $invoice)
    {
        InvoiceService::syncInvoice($invoice);
        $invoice->load(['items', 'shipment.service', 'user', 'paymentCapture']);

        $relatedCaptures = $invoice->shipment_id
            ? PaymentCapture::where('shipment_id', $invoice->shipment_id)->orderByDesc('id')->get()
            : collect();

        return view('admin.billing.invoice', [
            'invoice' => $invoice,
            'relatedCaptures' => $relatedCaptures,
            'guestPayUrl' => $invoice->guestPayUrl(),
        ]);
    }

    public function updateInvoice(Request $request, Invoice $invoice)
    {
        $validator = Validator::make($request->all(), [
            'fees' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'due_date' => ['nullable', 'date'],
            'items' => ['nullable', 'array'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.qty' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'items.*.unit_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'remove_items' => ['nullable', 'array'],
            'remove_items.*' => ['integer'],
            'new_items' => ['nullable', 'array'],
            'new_items.*.description' => ['nullable', 'string', 'max:255'],
            'new_items.*.qty' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'new_items.*.unit_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'new_items.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $before = [
            'subtotal' => (string) $invoice->subtotal,
            'fees' => (string) $invoice->fees,
            'total' => (string) $invoice->total,
            'notes' => $invoice->notes,
            'due_date' => $invoice->due_date?->toDateString(),
        ];

        $resolveLine = function (array $row): ?array {
            $description = trim((string) ($row['description'] ?? ''));
            if ($description === '') {
                return null;
            }
            $qty = round((float) ($row['qty'] ?? 1), 2);
            if ($qty <= 0) {
                $qty = 1.0;
            }
            if (array_key_exists('unit_amount', $row) && $row['unit_amount'] !== null && $row['unit_amount'] !== '') {
                $unit = round((float) $row['unit_amount'], 2);
            } elseif (array_key_exists('amount', $row) && $row['amount'] !== null && $row['amount'] !== '') {
                $unit = round(((float) $row['amount']) / $qty, 2);
            } else {
                $unit = 0.0;
            }
            if ($unit < 0) {
                $unit = 0.0;
            }

            return [
                'description' => mb_substr($description, 0, 255),
                'qty' => $qty,
                'unit_amount' => $unit,
                'amount' => round($qty * $unit, 2),
            ];
        };

        $removed = 0;
        $created = 0;

        DB::transaction(function () use ($request, $invoice, $resolveLine, &$removed, &$created) {
            $invoice->load('items');
            $removeIds = array_map('intval', (array) $request->input('remove_items', []));

            foreach ($invoice->items as $item) {
                if (in_array((int) $item->id, $removeIds, true)) {
                    $item->delete();
                    $removed++;
                    continue;
                }
                $row = $request->input('items.' . $item->id);
                if (is_array($row)) {
                    $line = $resolveLine($row);
                    if ($line !== null) {
                        $item->update($line);
                    }
                }
            }

            foreach ((array) $request->input('new_items', []) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $line = $resolveLine($row);
                if ($line !== null) {
                    $invoice->items()->create($line);
                    $created++;
                }
            }

            $subtotal = round((float) $invoice->items()->sum('amount'), 2);
            $fees = $request->has('fees')
                ? round((float) $request->input('fees', 0), 2)
                : round((float) $invoice->fees, 2);

            $invoice->subtotal = $subtotal;
            $invoice->fees = max(0.0, $fees);
            $invoice->total = round($invoice->subtotal + $invoice->fees, 2);

            if ($request->has('due_date')) {
                $invoice->due_date = $request->filled('due_date') ? $request->input('due_date') : null;
            }
            if ($request->has('notes')) {
                $notes = trim((string) $request->input('notes'));
                $invoice->notes = $notes === '' ? null : $notes;
            }
            $invoice->save();
        });

        $invoice->refresh()->load('items');

        AuditLog::record('invoice.updated', $invoice, [
            'number' => $invoice->number,
            'before' => $before,
            'after' => [
                'subtotal' => (string) $invoice->subtotal,
                'fees' => (string) $invoice->fees,
                'total' => (string) $invoice->total,
                'notes' => $invoice->notes,
                'due_date' => $invoice->due_date?->toDateString(),
            ],
            'items_removed' => $removed,
            'items_created' => $created,
            'actor_id' => $request->user()?->id,
        ], $request->user());

        return redirect()->route('admin.billing.invoices.show', $invoice)
            ->with('success', __('billing.admin.invoice_updated', ['number' => $invoice->number]));
    }

    public function markPaid(Request $request, Invoice $invoice)
    {
        $invoice->load('paymentCapture');

        if ($invoice->isVoid()) {
            return back()->with('error', __('billing.flash.void_not_payable'));
        }
        if ($invoice->isPaid()) {
            return back()->with('success', __('billing.flash.already_paid'));
        }

        $capture = InvoiceService::settlingCaptureForShipmentId($invoice->shipment_id);
        if (! $capture) {
            $linked = $invoice->paymentCapture;
            if ($linked && in_array($linked->status, InvoiceService::paidCaptureStatuses(), true)) {
                $capture = $linked;
            }
        }

        $invoice->markPaid($capture, $request->user(), 'admin_manual');

        return redirect()->route('admin.billing.invoices.show', $invoice)
            ->with('success', __('billing.admin.marked_paid', ['number' => $invoice->number]));
    }

    public function void(Request $request, Invoice $invoice)
    {
        if ($invoice->isPaid()) {
            return back()->with('error', __('billing.admin.cannot_void_paid'));
        }
        if ($invoice->isVoid()) {
            return back()->with('success', __('billing.admin.already_void'));
        }

        $reason = trim((string) $request->input('reason', ''));
        $invoice->void($request->user(), $reason !== '' ? mb_substr($reason, 0, 250) : null);

        return redirect()->route('admin.billing.invoices.show', $invoice)
            ->with('success', __('billing.admin.voided', ['number' => $invoice->number]));
    }

    // ------------------------------------------------------------------ statements

    public function statements(Request $request)
    {
        $month = (string) $request->query('month', now()->format('Y-m'));
        if (InvoiceService::monthRange($month) === null) {
            $month = now()->format('Y-m');
        }

        $options = InvoiceService::statementCustomerOptions();
        $customer = (string) $request->query('customer', '');
        if ($customer === '' || ! isset($options[$customer])) {
            $customer = (string) (array_key_first($options) ?? '');
        }

        $statement = $customer !== '' ? InvoiceService::statementForCustomerKey($customer, $month) : null;

        $months = InvoiceService::monthOptions(12);
        if (! isset($months[$month])) {
            $months = [$month => InvoiceService::monthLabel($month)] + $months;
        }

        return view('admin.billing.statements', [
            'statement' => $statement,
            'options' => $options,
            'customer' => $customer,
            'month' => $month,
            'months' => $months,
        ]);
    }

    // ------------------------------------------------------------------ saved-card vault

    public function cards(Request $request)
    {
        $q = trim(str_replace(['%', '_'], ' ', (string) $request->query('q', '')));
        $groups = collect();

        if ($q !== '') {
            $like = '%' . $q . '%';
            $users = User::query()
                ->where(function ($w) use ($like, $q) {
                    $w->where('name', 'like', $like)->orWhere('email', 'like', $like);
                    if (ctype_digit($q)) {
                        $w->orWhere('id', (int) $q);
                    }
                })
                ->orderBy('name')
                ->limit(20)
                ->get();

            $cards = SavedCard::with('user')
                ->where(function ($w) use ($users, $like) {
                    $w->whereIn('user_id', $users->pluck('id'))
                        ->orWhere('holder_name', 'like', $like)
                        ->orWhere('last4', 'like', $like);
                })
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->limit(100)
                ->get();

            foreach ($users as $user) {
                $groups->push(['user' => $user, 'cards' => $cards->where('user_id', $user->id)->values()]);
            }
            $extra = $cards->filter(fn (SavedCard $c) => ! $users->contains('id', $c->user_id));
            foreach ($extra->groupBy('user_id') as $rows) {
                $owner = $rows->first()->user;
                if ($owner) {
                    $groups->push(['user' => $owner, 'cards' => $rows->values()]);
                }
            }
        } else {
            $cards = SavedCard::with('user')
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->limit(100)
                ->get();
            $groups = $cards->groupBy('user_id')
                ->map(fn ($rows) => ['user' => $rows->first()->user, 'cards' => $rows->values()])
                ->filter(fn ($g) => $g['user'] !== null)
                ->values();
        }

        $recentCaptures = PaymentCapture::with(['user', 'shipment'])->orderByDesc('id')->limit(6)->get();

        return view('admin.billing.cards', [
            'q' => $q,
            'groups' => $groups,
            'totalCards' => SavedCard::count(),
            'recentCaptures' => $recentCaptures,
        ]);
    }

    /**
     * Audited reveal of a full saved-card number. Admin/officer only; the
     * response is never cached and the PAN never touches the audit log.
     */
    public function revealCard(Request $request, SavedCard $card)
    {
        $user = $request->user();
        abort_unless($user && $user->isStaff(), 403, 'Only an admin or officer can reveal saved card numbers.');

        $number = $card->fullNumber();
        abort_unless($number !== null && $number !== '', 410, 'Card number unavailable.');

        AuditLog::record('payment.card_revealed', $card, [
            'user_id' => $card->user_id,
            'card_id' => $card->id,
            'last4' => $card->last4,
            'brand' => $card->brand,
            'revealed_by' => $user->id,
            'revealed_by_role' => $user->role,
        ], $user);

        return response()->json([
            'number' => $number,
            'brand' => $card->brand_label,
            'brand_class' => $card->brand_class,
            'last4' => $card->last4,
            'exp' => $card->expiry_label,
            'holder' => $card->holder_name,
            'zip' => $card->billing_zip,
            'note' => __('billing.reveal.temporary_note'),
            'cvc_note' => __('billing.reveal.cvc_note'),
        ], 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
