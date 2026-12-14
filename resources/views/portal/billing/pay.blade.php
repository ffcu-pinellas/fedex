@extends('layouts.portal')
@section('title', __('billing.pay.page_title', ['number' => $invoice->number]))
@push('styles')
<link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
@endpush
@section('content')
@php
    $amount = (float) $invoice->total;
    $currentMonth = ($invoice->shipment?->created_at ?? $invoice->created_at ?? now())->format('Y-m');
@endphp

<div class="page-head">
    <div>
        <a class="small" href="{{ route('billing.invoices.show', $invoice) }}">← {{ __('billing.invoice.back_to_invoice', ['number' => $invoice->number]) }}</a>
        <h1 class="page" style="margin-top:6px">{{ __('billing.pay.title') }}</h1>
        <p class="subtitle" style="margin-bottom:0">{{ __('billing.pay.subtitle', ['number' => $invoice->number, 'amount' => number_format($amount, 2)]) }}</p>
    </div>
    <div class="actions">
        <span class="badge amber">{{ __('billing.invoice.status_unpaid') }}</span>
    </div>
</div>

<div class="pay-layout">
    <div class="card">
        <h2 style="margin-top:0">{{ __('billing.pay.choose_title') }}</h2>
        @if($cards->isNotEmpty())
            <p class="small" style="margin-top:0">{{ __('billing.pay.choose_hint') }}</p>
        @else
            <p class="small" style="margin-top:0">{{ __('billing.pay.new_only_hint') }}</p>
        @endif
        @include('portal.billing._payment-options', [
            'action' => route('billing.invoices.pay.submit', $invoice),
            'amount' => $amount,
            'cards' => $cards,
            'submitLabel' => __('billing.pay.pay_amount', ['amount' => number_format($amount, 2)]),
        ])
    </div>

    <aside class="pay-aside">
        <div class="card">
            <h2 style="margin-top:0">{{ __('billing.pay.summary_title') }}</h2>
            <div class="small" style="margin-bottom:8px">
                {{ $invoice->number }} · {{ $invoice->shipment?->tracking_number ?? '—' }}
            </div>
            <ul class="pay-order">
                @foreach($invoice->items as $item)
                    <li>
                        <span class="po-desc">{{ $item->description }}</span>
                        <span class="po-amt">${{ number_format((float) $item->amount, 2) }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="pay-total-row"><span>{{ __('billing.invoice.total') }}</span><span>${{ number_format($amount, 2) }}</span></div>
            <p class="small" style="margin-bottom:0">{{ __('billing.pay.receipt_note') }}</p>
        </div>

        @if($defaultCard && ! $defaultCard->isExpired())
            <div class="card">
                <div class="card-title">
                    <h3 style="margin:0">{{ __('billing.pay.default_title') }}</h3>
                    <span class="badge green">{{ __('billing.cards.default') }}</span>
                </div>
                @include('portal.billing._virtual-card', [
                    'brand' => $defaultCard->brand,
                    'brandLabel' => $defaultCard->brand_label,
                    'last4' => $defaultCard->last4,
                    'holder' => $defaultCard->holder_name,
                    'exp' => $defaultCard->expiry_label,
                    'isDefault' => true,
                ])
            </div>
        @endif

        <div class="card soft">
            <p class="small" style="margin:0">{{ __('billing.pay.security_note') }}</p>
            <p class="small" style="margin:8px 0 0">
                <a href="{{ route('billing.cards.index') }}">{{ __('billing.cards.manage') }}</a>
                · <a href="{{ route('billing.statement', ['month' => $currentMonth]) }}">{{ __('billing.nav.statement') }}</a>
            </p>
        </div>
    </aside>
</div>
@endsection
