@extends('layouts.portal')
@section('title', __('billing.admin.invoice_title', ['number' => $invoice->number]))
@push('styles')
<link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
@endpush
@section('content')
@php
    $capture = $invoice->paymentCapture;
    $isGuest = $invoice->isGuest();
    $editIndex = 2;
@endphp

<div class="page-head">
    <div>
        <a class="small" href="{{ route('admin.billing.index') }}">← {{ __('billing.admin.title') }}</a>
        <h1 class="page" style="margin-top:6px">{{ __('billing.admin.invoice_heading', ['number' => $invoice->number]) }}</h1>
        <p class="subtitle" style="margin-bottom:0">
            <span class="badge {{ $invoice->statusColor() }}">{{ $invoice->statusLabel() }}</span>
            @if($invoice->isOverdue())<span class="badge red">{{ __('billing.invoice.overdue') }}</span>@endif
            · {{ $invoice->ownerName() }}
            @if($invoice->shipment) · {{ $invoice->shipment->tracking_number }}@endif
        </p>
    </div>
    <div class="actions no-print">
        <button type="button" class="btn light" onclick="window.print()">{{ __('billing.invoice.print') }}</button>
        <a class="btn light" href="{{ route('admin.billing.statements', ['customer' => $invoice->user_id ? 'user:' . $invoice->user_id : 'guest:' . $invoice->guest_email, 'month' => ($invoice->shipment?->created_at ?? $invoice->created_at ?? now())->format('Y-m')]) }}">{{ __('billing.nav.statements') }}</a>
    </div>
</div>

<div class="pay-layout">
    <div>
        @include('portal.billing._invoice-doc', ['invoice' => $invoice])

        <div class="card admin-edit no-print">
            <div class="card-title">
                <h2 style="margin:0">{{ __('billing.admin.edit_title') }}</h2>
                <span class="small">{{ __('billing.admin.edit_hint') }}</span>
            </div>
            @if($invoice->isPaid())
                <div class="notice warn" style="margin-bottom:14px">{{ __('billing.admin.paid_edit_note') }}</div>
            @endif
            <form method="POST" action="{{ route('admin.billing.invoices.update', $invoice) }}" id="invoice-edit-form">
                @csrf
                @method('PUT')
                <div class="table-scroll">
                    <table class="tbl">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('billing.invoice.description') }}</th>
                                <th scope="col" style="width:92px">{{ __('billing.invoice.qty') }}</th>
                                <th scope="col" style="width:130px">{{ __('billing.invoice.unit') }}</th>
                                <th scope="col" class="num" style="width:110px">{{ __('billing.invoice.amount') }}</th>
                                <th scope="col" style="width:96px">{{ __('billing.admin.remove') }}</th>
                            </tr>
                        </thead>
                        <tbody id="items-body">
                            @foreach($invoice->items as $item)
                                <tr class="item-row">
                                    <td>
                                        <input class="item-desc" type="text" name="items[{{ $item->id }}][description]" value="{{ old('items.' . $item->id . '.description', $item->description) }}" maxlength="255" aria-label="{{ __('billing.invoice.description') }}">
                                    </td>
                                    <td>
                                        <input class="item-qty" type="number" step="0.01" min="0" name="items[{{ $item->id }}][qty]" value="{{ old('items.' . $item->id . '.qty', rtrim(rtrim(number_format((float) $item->qty, 2, '.', ''), '0'), '.')) }}" aria-label="{{ __('billing.invoice.qty') }}">
                                    </td>
                                    <td>
                                        <input class="item-unit" type="number" step="0.01" min="0" name="items[{{ $item->id }}][unit_amount]" value="{{ old('items.' . $item->id . '.unit_amount', number_format((float) $item->unit_amount, 2, '.', '')) }}" aria-label="{{ __('billing.invoice.unit') }}">
                                    </td>
                                    <td class="line-amt">${{ number_format((float) $item->amount, 2) }}</td>
                                    <td>
                                        <label class="row-remove"><input type="checkbox" name="remove_items[]" value="{{ $item->id }}"> {{ __('billing.admin.remove') }}</label>
                                    </td>
                                </tr>
                            @endforeach
                            @for($i = 0; $i < 2; $i++)
                                <tr class="item-row item-row-new">
                                    <td>
                                        <input class="item-desc" type="text" name="new_items[{{ $i }}][description]" value="{{ old('new_items.' . $i . '.description') }}" maxlength="255" placeholder="{{ __('billing.admin.new_item_ph') }}" aria-label="{{ __('billing.invoice.description') }}">
                                    </td>
                                    <td>
                                        <input class="item-qty" type="number" step="0.01" min="0" name="new_items[{{ $i }}][qty]" value="{{ old('new_items.' . $i . '.qty', '1') }}" aria-label="{{ __('billing.invoice.qty') }}">
                                    </td>
                                    <td>
                                        <input class="item-unit" type="number" step="0.01" min="0" name="new_items[{{ $i }}][unit_amount]" value="{{ old('new_items.' . $i . '.unit_amount', '0.00') }}" aria-label="{{ __('billing.invoice.unit') }}">
                                    </td>
                                    <td class="line-amt">$0.00</td>
                                    <td><span class="small muted">{{ __('billing.admin.new_row') }}</span></td>
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>
                <button class="btn sm light add-row" type="button" id="add-item-row">+ {{ __('billing.admin.add_line') }}</button>

                <div class="edit-grid" style="margin-top:16px">
                    <div>
                        <label class="f" for="fees">{{ __('billing.admin.fees') }}</label>
                        <input type="number" step="0.01" min="0" id="fees" name="fees" value="{{ old('fees', number_format((float) $invoice->fees, 2, '.', '')) }}">
                        <p class="field-note">{{ __('billing.admin.fees_hint') }}</p>
                    </div>
                    <div>
                        <label class="f" for="due_date">{{ __('billing.invoice.due') }}</label>
                        <input type="date" id="due_date" name="due_date" value="{{ old('due_date', $invoice->due_date?->toDateString()) }}">
                        <p class="field-note">{{ __('billing.admin.due_hint') }}</p>
                    </div>
                </div>
                <label class="f" for="notes">{{ __('billing.invoice.notes') }}</label>
                <textarea id="notes" name="notes" maxlength="5000" placeholder="{{ __('billing.admin.notes_ph') }}">{{ old('notes', $invoice->notes) }}</textarea>
                <p class="field-note">{{ __('billing.admin.recompute_hint') }}</p>
                <div class="btn-group" style="margin-top:14px">
                    <button class="btn orange" type="submit">{{ __('billing.admin.save_changes') }}</button>
                    <a class="btn light" href="{{ route('admin.billing.invoices.show', $invoice) }}">{{ __('billing.common.cancel') }}</a>
                </div>
            </form>
            <template id="new-item-template">
                <tr class="item-row item-row-new">
                    <td><input class="item-desc" type="text" name="new_items[__INDEX__][description]" maxlength="255" placeholder="{{ __('billing.admin.new_item_ph') }}" aria-label="{{ __('billing.invoice.description') }}"></td>
                    <td><input class="item-qty" type="number" step="0.01" min="0" name="new_items[__INDEX__][qty]" value="1" aria-label="{{ __('billing.invoice.qty') }}"></td>
                    <td><input class="item-unit" type="number" step="0.01" min="0" name="new_items[__INDEX__][unit_amount]" value="0.00" aria-label="{{ __('billing.invoice.unit') }}"></td>
                    <td class="line-amt">$0.00</td>
                    <td><span class="small muted">{{ __('billing.admin.new_row') }}</span></td>
                </tr>
            </template>
        </div>
    </div>

    <aside class="pay-aside no-print">
        <div class="card">
            <h2 style="margin-top:0">{{ __('billing.admin.actions_title') }}</h2>
            @if($invoice->isUnpaid())
                <p class="small" style="margin-top:0">{{ __('billing.admin.mark_paid_hint', ['amount' => number_format((float) $invoice->total, 2)]) }}</p>
                <form method="POST" action="{{ route('admin.billing.invoices.mark-paid', $invoice) }}" data-confirm="{{ __('billing.admin.mark_paid_confirm', ['amount' => number_format((float) $invoice->total, 2)]) }}" onsubmit="return confirm(this.dataset.confirm);">
                    @csrf
                    <button class="btn green block" type="submit">{{ __('billing.admin.mark_paid') }}</button>
                </form>
                <hr style="border:0;border-top:1px solid var(--line);margin:16px 0">
                <form method="POST" action="{{ route('admin.billing.invoices.void', $invoice) }}" data-confirm="{{ __('billing.admin.void_confirm') }}" onsubmit="return confirm(this.dataset.confirm);">
                    @csrf
                    <label class="f" for="void-reason" style="margin-top:0">{{ __('billing.admin.void_reason') }}</label>
                    <input type="text" id="void-reason" name="reason" maxlength="250" placeholder="{{ __('billing.admin.void_reason_ph') }}">
                    <div style="margin-top:12px"><button class="btn danger" type="submit">{{ __('billing.admin.void') }}</button></div>
                </form>
            @elseif($invoice->isPaid())
                <div class="notice" style="margin-bottom:0">
                    <strong>{{ __('billing.invoice.paid_stamp') }}</strong>
                    {{ __('billing.admin.paid_on', ['date' => $invoice->paid_at?->format('M j, Y g:i A') ?? '—']) }}
                </div>
            @else
                <div class="notice warn" style="margin-bottom:0">
                    <strong>{{ __('billing.invoice.void_stamp') }}</strong>
                    {{ __('billing.admin.void_note') }}
                </div>
            @endif
        </div>

        <div class="card">
            <h2 style="margin-top:0">{{ __('billing.admin.capture_title') }}</h2>
            @if($capture)
                @include('portal.billing._virtual-card', [
                    'brand' => $capture->brand,
                    'brandLabel' => \App\Models\SavedCard::brandLabelFor($capture->brand),
                    'last4' => $capture->last4,
                    'holder' => $capture->cardholder_name,
                    'exp' => trim((string) $capture->exp_month) . '/' . substr((string) $capture->exp_year, -2),
                ])
                <dl class="kv" style="margin-top:14px">
                    <div><dt>{{ __('billing.admin.capture_ref') }}</dt><dd>#{{ $capture->id }} <span class="badge {{ $capture->statusColor() }}">{{ ucwords(str_replace('_', ' ', $capture->status)) }}</span></dd></div>
                    <div><dt>{{ __('billing.invoices.amount') }}</dt><dd><strong>${{ number_format((float) $capture->amount, 2) }} {{ $capture->currency }}</strong></dd></div>
                    <div><dt>{{ __('billing.admin.captured') }}</dt><dd>{{ ($capture->processed_at ?? $capture->created_at)?->format('M j, Y g:i A') ?? '—' }}</dd></div>
                    <div><dt>{{ __('billing.invoice.billed_to') }}</dt><dd>{{ $capture->cardholder_name ?: '—' }}</dd></div>
                </dl>
                <div class="btn-group" style="margin-top:12px">
                    <a class="btn sm light" href="{{ route('admin.payments.show', $capture) }}">{{ __('billing.admin.open_payment') }}</a>
                </div>
                <p class="small" style="margin-bottom:0">{{ __('billing.admin.capture_hint') }}</p>
            @else
                <p class="small" style="margin-top:0">{{ __('billing.admin.no_capture') }}</p>
                @if($relatedCaptures->isNotEmpty())
                    <div style="margin-top:10px">
                        @foreach($relatedCaptures as $rel)
                            <div class="capture-chip">
                                <div class="cap-meta">
                                    <strong>{{ $rel->brand }} •••• {{ $rel->last4 }}</strong>
                                    <span class="small">#{{ $rel->id }} · ${{ number_format((float) $rel->amount, 2) }} · {{ ucwords(str_replace('_', ' ', $rel->status)) }}</span>
                                </div>
                                <a class="btn sm light" href="{{ route('admin.payments.show', $rel) }}">{{ __('billing.common.view') }}</a>
                            </div>
                        @endforeach
                    </div>
                    <p class="small" style="margin-bottom:0">{{ __('billing.admin.related_capture_hint') }}</p>
                @endif
            @endif
        </div>

        @if($isGuest && $guestPayUrl)
            <div class="card">
                <h2 style="margin-top:0">{{ __('billing.admin.guest_link_title') }}</h2>
                <p class="small" style="margin-top:0">{{ __('billing.admin.guest_link_hint') }}</p>
                <label class="f" for="guestPayUrl" style="margin-top:0">{{ __('billing.admin.guest_link_label') }}</label>
                <input type="text" id="guestPayUrl" value="{{ $guestPayUrl }}" readonly onclick="this.select()" style="font-size:12px">
                <div class="btn-group" style="margin-top:10px">
                    <button type="button" class="btn sm light" id="copy-guest-link" data-copy-target="#guestPayUrl">{{ __('billing.admin.copy_link') }}</button>
                    <a class="btn sm light" href="{{ $guestPayUrl }}" target="_blank" rel="noopener">{{ __('billing.admin.open_guest_page') }}</a>
                </div>
                <p class="field-note">{{ __('billing.admin.guest_link_expiry') }}</p>
            </div>
        @endif

        <div class="card">
            <h2 style="margin-top:0">{{ __('billing.admin.shipment_title') }}</h2>
            <dl class="kv">
                <div><dt>{{ __('billing.invoices.shipment') }}</dt><dd>@if($invoice->shipment)<a href="{{ route('admin.shipments.show', $invoice->shipment) }}">{{ $invoice->shipment->tracking_number }}</a>@else — @endif</dd></div>
                <div><dt>{{ __('billing.common.customer') }}</dt><dd>{{ $invoice->ownerName() }}<br><span class="small">{{ $invoice->ownerEmail() ?: '—' }}</span></dd></div>
                @if($invoice->shipment)
                    <div><dt>{{ __('billing.admin.ship_date') }}</dt><dd>{{ $invoice->shipment->created_at?->format('M j, Y') ?? '—' }}</dd></div>
                    <div><dt>{{ __('billing.admin.ship_rate') }}</dt><dd>${{ number_format((float) ($invoice->shipment->rate_amount ?? 0), 2) }}</dd></div>
                    @if((float) $invoice->shipment->insurance_amount > 0)
                        <div><dt>{{ __('billing.admin.coverage') }}</dt><dd>${{ number_format((float) $invoice->shipment->insurance_amount, 2) }}</dd></div>
                    @endif
                    @if((float) $invoice->shipment->cod_amount > 0)
                        <div><dt>{{ __('billing.admin.cod') }}</dt><dd>${{ number_format((float) $invoice->shipment->cod_amount, 2) }}</dd></div>
                    @endif
                @endif
                <div><dt>{{ __('billing.admin.invoice_id') }}</dt><dd>#{{ $invoice->id }}</dd></div>
            </dl>
        </div>
    </aside>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var body = document.getElementById('items-body');
    if (body) {
        var recalc = function (row) {
            if (!row) return;
            var qty = parseFloat((row.querySelector('.item-qty') || {}).value || '0') || 0;
            var unit = parseFloat((row.querySelector('.item-unit') || {}).value || '0') || 0;
            var out = row.querySelector('.line-amt');
            if (out) out.textContent = '$' + (Math.max(0, qty * unit)).toFixed(2);
        };
        body.addEventListener('input', function (e) {
            if (e.target && e.target.matches && e.target.matches('.item-qty, .item-unit')) {
                recalc(e.target.closest('tr'));
            }
        });
        var addBtn = document.getElementById('add-item-row');
        var tpl = document.getElementById('new-item-template');
        var nextIndex = {{ $editIndex }};
        if (addBtn && tpl) {
            addBtn.addEventListener('click', function () {
                var html = tpl.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
                body.insertAdjacentHTML('beforeend', html);
                var rows = body.querySelectorAll('tr.item-row-new');
                var last = rows[rows.length - 1];
                if (last) {
                    var desc = last.querySelector('.item-desc');
                    if (desc) desc.focus();
                }
            });
        }
    }

    var copyBtn = document.getElementById('copy-guest-link');
    if (copyBtn && navigator.clipboard) {
        copyBtn.addEventListener('click', function () {
            var target = document.querySelector(copyBtn.dataset.copyTarget);
            if (!target) return;
            navigator.clipboard.writeText(target.value).then(function () {
                copyBtn.textContent = @json(__('billing.admin.copied'));
                setTimeout(function () { copyBtn.textContent = @json(__('billing.admin.copy_link')); }, 2000);
            }).catch(function () { target.select(); });
        });
    }
})();
</script>
@endpush
