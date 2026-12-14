@php
    /** @var \App\Models\Invoice $invoice */
    $shipment = $invoice->shipment;
    $shipmentRoute = $shipment ? trim((string) $shipment->sender_city) . ($shipment->sender_state ? ', ' . $shipment->sender_state : '') . ' → ' . trim((string) $shipment->recipient_city) . ($shipment->recipient_state ? ', ' . $shipment->recipient_state : '') : null;
    $fmtQty = fn ($q) => rtrim(rtrim(number_format((float) $q, 2, '.', ''), '0'), '.');
@endphp
<article class="inv-doc" id="invoice-doc" aria-label="{{ __('billing.invoice.document_title', ['number' => $invoice->number]) }}">
    <div class="inv-top">
        <div class="inv-brand">
            <img src="/portal-assets/fedex-logo.png" alt="FedEx" height="30">
            <div>
                <strong>FedEx</strong>
                <span>{{ __('billing.invoice.brand_sub') }}</span>
            </div>
        </div>
        <div class="inv-title">
            <h2>{{ __('billing.invoice.title') }}</h2>
            <div class="inv-no">{{ $invoice->number }}</div>
            <span class="badge {{ $invoice->statusColor() }}">{{ $invoice->statusLabel() }}</span>
            @if($invoice->isOverdue())
                <span class="badge red">{{ __('billing.invoice.overdue') }}</span>
            @endif
        </div>
    </div>

    <div class="inv-meta">
        <div>
            <span class="lbl">{{ __('billing.invoice.billed_to') }}</span>
            <strong>{{ $invoice->ownerName() }}</strong>
            <span>{{ $invoice->ownerEmail() ?: '—' }}</span>
            @if($invoice->isGuest())
                <span>{{ __('billing.invoice.guest_billing') }}</span>
            @endif
        </div>
        <div>
            <span class="lbl">{{ __('billing.invoice.shipment') }}</span>
            @if($shipment)
                <strong>{{ $shipment->tracking_number }}</strong>
                <span>{{ $shipment->service?->name ?? __('billing.common.shipping_service') }}</span>
                @if($shipmentRoute)<span>{{ $shipmentRoute }}</span>@endif
            @else
                <strong>—</strong>
            @endif
        </div>
        <div>
            <span class="lbl">{{ __('billing.invoice.invoice_date') }}</span>
            <strong>{{ ($invoice->created_at ?? now())->format('M j, Y') }}</strong>
            <span>{{ __('billing.invoice.due') }} {{ $invoice->due_date?->format('M j, Y') ?? '—' }}</span>
            @if($invoice->paid_at)
                <span>{{ __('billing.invoice.paid_on') }} {{ $invoice->paid_at->format('M j, Y') }}</span>
            @endif
        </div>
    </div>

    <div class="table-scroll">
        <table class="inv-table">
            <thead>
                <tr>
                    <th scope="col">{{ __('billing.invoice.description') }}</th>
                    <th scope="col" class="num">{{ __('billing.invoice.qty') }}</th>
                    <th scope="col" class="num">{{ __('billing.invoice.unit') }}</th>
                    <th scope="col" class="num">{{ __('billing.invoice.amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($invoice->items as $item)
                    <tr>
                        <td>{{ $item->description }}</td>
                        <td class="num">{{ $fmtQty($item->qty) }}</td>
                        <td class="num">${{ number_format((float) $item->unit_amount, 2) }}</td>
                        <td class="num">${{ number_format((float) $item->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">{{ __('billing.invoice.no_items') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="inv-totals">
        @if($invoice->isPaid())
            <div class="inv-paid-stamp" aria-hidden="true">{{ __('billing.invoice.paid_stamp') }}</div>
        @elseif($invoice->isVoid())
            <div class="inv-void-stamp" aria-hidden="true">{{ __('billing.invoice.void_stamp') }}</div>
        @endif
        <div class="inv-total-row"><span>{{ __('billing.invoice.subtotal') }}</span><span>${{ number_format((float) $invoice->subtotal, 2) }}</span></div>
        @if((float) $invoice->fees != 0.0)
            <div class="inv-total-row"><span>{{ __('billing.invoice.fees') }}</span><span>${{ number_format((float) $invoice->fees, 2) }}</span></div>
        @endif
        <div class="inv-total-row grand"><span>{{ __('billing.invoice.total') }} ({{ $invoice->currency }})</span><span>${{ number_format((float) $invoice->total, 2) }}</span></div>
    </div>

    @if($invoice->isPaid())
        <p class="small" style="text-align:right;margin:2px 0 0">
            {{ __('billing.invoice.settled_note') }}
            @if($invoice->paymentCapture)
                · {{ $invoice->paymentCapture->brand }} •••• {{ $invoice->paymentCapture->last4 }}
            @endif
            @if($invoice->paid_at) · {{ $invoice->paid_at->format('M j, Y g:i A') }}@endif
        </p>
    @endif

    @if($invoice->notes)
        <div class="inv-notes">
            <strong>{{ __('billing.invoice.notes') }}</strong>
            <p>{{ $invoice->notes }}</p>
        </div>
    @endif

    <div class="inv-foot">{{ __('billing.invoice.footer') }}</div>
</article>
