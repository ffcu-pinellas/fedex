@php
    /** @var array $statement */
    $isAdmin = $isAdmin ?? false;
@endphp
<div class="table-scroll">
    <table class="tbl">
        <thead>
            <tr>
                <th scope="col">{{ __('billing.invoices.number') }}</th>
                <th scope="col">{{ __('billing.invoices.date') }}</th>
                <th scope="col">{{ __('billing.invoices.shipment') }}</th>
                <th scope="col">{{ __('billing.invoices.amount') }}</th>
                <th scope="col">{{ __('billing.invoices.status') }}</th>
                <th scope="col" class="actions"><span class="sr-only">{{ __('billing.common.actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse($statement['invoices'] as $invoice)
                @php
                    $invoiceUrl = $isAdmin ? route('admin.billing.invoices.show', $invoice) : route('billing.invoices.show', $invoice);
                    $rowDate = $invoice->shipment?->created_at ?? $invoice->created_at ?? now();
                @endphp
                <tr>
                    <td><a href="{{ $invoiceUrl }}"><strong>{{ $invoice->number }}</strong></a></td>
                    <td class="small">{{ $rowDate->format('M j, Y') }}</td>
                    <td>
                        @if($invoice->shipment)
                            {{ $invoice->shipment->tracking_number }}
                            <div class="small">{{ $invoice->shipment->service?->name ?? __('billing.common.shipping_service') }}</div>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td><span class="billing-amount">${{ number_format((float) $invoice->total, 2) }}</span></td>
                    <td>
                        <span class="badge {{ $invoice->statusColor() }}">{{ $invoice->statusLabel() }}</span>
                        @if($invoice->isOverdue())<span class="badge red">{{ __('billing.invoice.overdue') }}</span>@endif
                    </td>
                    <td class="actions">
                        <a class="btn sm light" href="{{ $invoiceUrl }}">{{ __('billing.common.view') }}</a>
                        @if(! $isAdmin && $invoice->isUnpaid())
                            <a class="btn sm orange" href="{{ route('billing.invoices.pay', $invoice) }}">{{ __('billing.common.pay_now') }}</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <div class="empty-state">
                            <h3>{{ __('billing.statements.no_invoices_title') }}</h3>
                            <p>{{ __('billing.statements.no_invoices_hint') }}</p>
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
