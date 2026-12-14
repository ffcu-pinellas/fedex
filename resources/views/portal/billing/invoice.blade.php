@extends('layouts.portal')
@section('title', __('billing.invoice.page_title', ['number' => $invoice->number]))
@push('styles')
<link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
@endpush
@section('content')
@php
    $currentMonth = ($invoice->shipment?->created_at ?? $invoice->created_at ?? now())->format('Y-m');
    $capture = $invoice->paymentCapture;
    $defaultCard = $defaultCard ?? null;
@endphp

<div class="page-head">
    <div>
        <a class="small" href="{{ route('billing.index') }}">← {{ __('billing.title') }}</a>
        <h1 class="page" style="margin-top:6px">{{ __('billing.invoice.heading', ['number' => $invoice->number]) }}</h1>
        <p class="subtitle" style="margin-bottom:0">
            <span class="badge {{ $invoice->statusColor() }}">{{ $invoice->statusLabel() }}</span>
            @if($invoice->isOverdue())<span class="badge red">{{ __('billing.invoice.overdue') }}</span>@endif
            @if($invoice->shipment) · {{ __('billing.invoices.shipment') }} {{ $invoice->shipment->tracking_number }}@endif
        </p>
    </div>
    <div class="actions no-print">
        <button type="button" class="btn light" onclick="window.print()">{{ __('billing.invoice.print') }}</button>
        @if($invoice->isUnpaid())
            <a class="btn orange" href="{{ route('billing.invoices.pay', $invoice) }}">{{ __('billing.common.pay_now') }}</a>
        @endif
    </div>
</div>

<nav class="billing-subnav no-print" aria-label="{{ __('billing.nav_label') }}">
    <a href="{{ route('billing.index') }}">{{ __('billing.nav.overview') }}</a>
    <a href="{{ route('billing.cards.index') }}">{{ __('billing.nav.cards') }}</a>
    <a href="{{ route('billing.statement', ['month' => $currentMonth]) }}">{{ __('billing.nav.statement') }}</a>
</nav>

<div class="pay-layout">
    <div>
        @include('portal.billing._invoice-doc', ['invoice' => $invoice])
    </div>

    <aside class="pay-aside no-print">
        <div class="card">
            <h2 style="margin-top:0">{{ __('billing.invoice.payment_title') }}</h2>
            @if($invoice->isPaid())
                <p class="small" style="margin-top:0">{{ __('billing.invoice.paid_thanks') }}</p>
                <dl class="kv">
                    <div><dt>{{ __('billing.invoice.status') }}</dt><dd><span class="badge green">{{ __('billing.invoice.paid_stamp') }}</span></dd></div>
                    <div><dt>{{ __('billing.invoice.paid_on') }}</dt><dd>{{ $invoice->paid_at?->format('M j, Y g:i A') ?? '—' }}</dd></div>
                    @if($capture)
                        <div><dt>{{ __('billing.invoice.card') }}</dt><dd>{{ $capture->brand }} •••• {{ $capture->last4 }}</dd></div>
                        <div><dt>{{ __('billing.invoice.capture_ref') }}</dt><dd>#{{ $capture->id }} · {{ ucwords(str_replace('_', ' ', $capture->status)) }}</dd></div>
                    @endif
                </dl>
            @elseif($invoice->isVoid())
                <div class="notice warn" style="margin-bottom:0">{{ __('billing.flash.void_not_payable') }}</div>
            @else
                <p class="small" style="margin-top:0">{{ __('billing.invoice.pay_hint', ['amount' => number_format((float) $invoice->total, 2)]) }}</p>
                @if($defaultCard && ! $defaultCard->isExpired())
                    <div class="small" style="margin-bottom:10px">
                        {{ __('billing.pay.default_ready', ['brand' => $defaultCard->brand_label, 'last4' => $defaultCard->last4]) }}
                    </div>
                @elseif($cards->isEmpty())
                    <div class="small" style="margin-bottom:10px">{{ __('billing.pay.no_saved_hint') }}</div>
                @endif
                <div class="btn-group">
                    <a class="btn orange" href="{{ route('billing.invoices.pay', $invoice) }}">{{ __('billing.pay.pay_amount', ['amount' => number_format((float) $invoice->total, 2)]) }}</a>
                    <a class="btn light" href="{{ route('billing.cards.index') }}">{{ __('billing.cards.title') }}</a>
                </div>
            @endif
        </div>

        <div class="card">
            <h2 style="margin-top:0">{{ __('billing.invoice.more_title') }}</h2>
            <div class="btn-group">
                @if($invoice->shipment)
                    <a class="btn sm light" href="{{ route('billing.statement', ['month' => $currentMonth]) }}">{{ __('billing.invoice.view_statement') }}</a>
                @endif
                <a class="btn sm light" href="{{ route('billing.index') }}">{{ __('billing.invoice.all_invoices') }}</a>
            </div>
            <p class="small" style="margin-bottom:0">{{ __('billing.invoice.help') }}</p>
        </div>
    </aside>
</div>
@endsection
