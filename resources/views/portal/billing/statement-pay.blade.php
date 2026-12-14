@extends('layouts.portal')
@section('title', __('billing.statement.pay_page_title', ['month' => $statement['label']]))
@push('styles')
<link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
@endpush
@section('content')
@php
    $unpaid = $statement['unpaidInvoices'];
    $amount = (float) $statement['totals']['unpaid'];
@endphp

<div class="page-head">
    <div>
        <a class="small" href="{{ route('billing.statement', ['month' => $month]) }}">← {{ __('billing.statement.back', ['month' => $statement['label']]) }}</a>
        <h1 class="page" style="margin-top:6px">{{ __('billing.statement.pay_title') }}</h1>
        <p class="subtitle" style="margin-bottom:0">{{ __('billing.statement.pay_subtitle', ['month' => $statement['label'], 'count' => $unpaid->count(), 'amount' => number_format($amount, 2)]) }}</p>
    </div>
    <div class="actions">
        <span class="badge amber">{{ trans_choice('billing.statements.unpaid_count', $unpaid->count(), ['count' => $unpaid->count()]) }}</span>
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
            'action' => route('billing.statement.pay.submit', ['month' => $month]),
            'amount' => $amount,
            'cards' => $cards,
            'submitLabel' => __('billing.statement.pay_all_amount', ['amount' => number_format($amount, 2)]),
        ])
    </div>

    <aside class="pay-aside">
        <div class="card">
            <h2 style="margin-top:0">{{ __('billing.statement.pay_order_title') }}</h2>
            <ul class="pay-order">
                @foreach($unpaid as $invoice)
                    <li>
                        <span class="po-desc">
                            <strong>{{ $invoice->number }}</strong>
                            <span class="small" style="display:block">{{ $invoice->shipment?->tracking_number ?? '—' }} · {{ $invoice->due_date?->format('M j, Y') ?? '—' }}</span>
                        </span>
                        <span class="po-amt">${{ number_format((float) $invoice->total, 2) }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="pay-total-row"><span>{{ __('billing.pay.total_due') }}</span><span>${{ number_format($amount, 2) }}</span></div>
            <p class="small" style="margin-bottom:0">{{ __('billing.statement.pay_receipt_note') }}</p>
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
                · <a href="{{ route('billing.statement', ['month' => $month]) }}">{{ __('billing.statement.back', ['month' => $statement['label']]) }}</a>
            </p>
        </div>
    </aside>
</div>
@endsection
