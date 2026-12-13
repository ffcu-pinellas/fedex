<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PaymentCapture;
use Illuminate\Http\Request;

class PaymentAdminController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->query('status', '');
        $payments = PaymentCapture::with(['user', 'shipment'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest()->paginate(20);
        $pendingTotal = (float) PaymentCapture::where('status', 'pending_manual')->sum('amount');
        return view('admin.payments.index', compact('payments', 'status', 'pendingTotal'));
    }

    public function show(PaymentCapture $payment)
    {
        $payment->loadMissing(['user', 'shipment.service']);
        return view('admin.payments.show', ['payment' => $payment]);
    }

    /** Mark manually charged / failed / rejected in the real payment provider. */
    public function update(Request $request, PaymentCapture $payment)
    {
        $data = $request->validate(['status' => ['required', 'in:charged,failed,rejected,pending_manual']]);
        $payment->fill($data);
        $payment->processed_by = $request->user()->id;
        $payment->processed_at = now();
        $payment->save();
        AuditLog::record('payment.manual_' . $data['status'], $payment->shipment, [
            'amount' => (string) $payment->amount,
            'brand' => $payment->brand,
            'last4' => $payment->last4,
        ], $request->user());
        return back()->with('success', 'Payment #' . $payment->id . ' marked ' . str_replace('_', ' ', $data['status']) . '.');
    }

    /** Reveal the full card number (super-admin only, audited). */
    public function reveal(Request $request, PaymentCapture $payment)
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only a Super-Admin can reveal full card numbers.');
        $number = $payment->fullNumber();
        abort_unless($number, 410, 'Card number unavailable.');
        AuditLog::record('payment.card_revealed', $payment->shipment, ['payment_id' => $payment->id, 'last4' => $payment->last4], $request->user());
        return response()->json([
            'number' => $number,
            'brand' => $payment->brand,
            'exp' => $payment->exp_month . '/' . substr((string) $payment->exp_year, -2),
            'name' => $payment->cardholder_name,
            'zip' => $payment->billing_zip,
        ]);
    }
}
