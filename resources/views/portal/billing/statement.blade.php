@extends('layouts.portal')
@section('title', __('billing.statement.page_title', ['month' => $statement['label']]))
@push('styles')
<link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
@endpush
@section('content')
@php
    $totals = $statement['totals'];
    $unpaidCount = $totals['unpaid_count'];
    $allPaid = $unpaidCount === 0 && $totals['count'] > 0;
@endphp

<div class="page-head">
    <div>
        <a class="small" href="{{ route('billing.index') }}">← {{ __('billing.title') }}</a>
        <h1 class="page" style="margin-top:6px">{{ __('billing.statement.heading', ['month' => $statement['label']]) }}</h1>
        <p class="subtitle" style="margin-bottom:0">{{ __('billing.statement.subtitle') }}</p>
    </div>
    <div class="actions no-print">
        <button type="button" class="btn light" onclick="window.print()">{{ __('billing.statement.print') }}</button>
        @if($unpaidCount > 0)
            <a class="btn orange" href="{{ route('billing.statement.pay', ['month' => $month]) }}">{{ __('billing.statements.pay_unpaid') }}</a>
        @endif
    </div>
</div>

<nav class="billing-subnav no-print" aria-label="{{ __('billing.nav_label') }}">
    <a href="{{ route('billing.index') }}">{{ __('billing.nav.overview') }}</a>
    <a href="{{ route('billing.cards.index') }}">{{ __('billing.nav.cards') }}</a>
    <a class="active" href="{{ route('billing.statement', ['month' => $month]) }}" aria-current="page">{{ __('billing.nav.statement') }}</a>
</nav>

<form class="filters no-print" method="GET" action="{{ route('billing.statement.current') }}">
    <div>
        <label class="f" for="statement-month">{{ __('billing.statement.pick_month') }}</label>
        <select id="statement-month" name="month" onchange="this.form.submit()">
            @foreach($months as $value => $label)
                <option value="{{ $value }}" {{ $value === $month ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button class="btn light" type="submit">{{ __('billing.statement.go') }}</button>
    <span class="small" style="margin-left:auto">{{ __('billing.statement.month_note') }}</span>
</form>

<div class="statement-summary">
    <div class="ss-item">
        <span class="lbl">{{ __('billing.statements.total_billed') }}</span>
        <span class="val">${{ number_format($totals['total'], 2) }}</span>
    </div>
    <div class="ss-item paid">
        <span class="lbl">{{ __('billing.statements.paid') }}</span>
        <span class="val">${{ number_format($totals['paid'], 2) }}</span>
    </div>
    <div class="ss-item unpaid">
        <span class="lbl">{{ __('billing.statements.unpaid') }}</span>
        <span class="val">${{ number_format($totals['unpaid'], 2) }}</span>
    </div>
    <div class="ss-item">
        <span class="lbl">{{ __('billing.statements.invoices') }}</span>
        <span class="val">{{ $totals['count'] }}</span>
    </div>
    <div class="ss-spacer"></div>
    @if($unpaidCount > 0)
        <a class="btn orange no-print" href="{{ route('billing.statement.pay', ['month' => $month]) }}">{{ __('billing.statements.pay_all', ['amount' => number_format($totals['unpaid'], 2)]) }}</a>
    @elseif($allPaid)
        <span class="badge green">{{ __('billing.statements.all_paid') }}</span>
    @endif
</div>

@if($totals['void_count'] > 0)
    <div class="notice no-print">{{ __('billing.statements.void_note', ['count' => $totals['void_count'], 'amount' => number_format($totals['void'], 2)]) }}</div>
@endif

<div class="card flush">
    <div class="card-pad" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <h2 style="margin:0">{{ __('billing.statement.list_title', ['month' => $statement['label']]) }}</h2>
        <span class="small">{{ $statement['customer_name'] }} · {{ $statement['customer_email'] }}</span>
    </div>
    @include('portal.billing._statement-list', ['statement' => $statement, 'isAdmin' => false])
</div>

@if($unpaidCount > 0)
    <div class="card no-print">
        <div class="card-title">
            <h2 style="margin:0">{{ __('billing.statement.pay_card_title') }}</h2>
            <span class="badge amber">{{ trans_choice('billing.statements.unpaid_count', $unpaidCount, ['count' => $unpaidCount]) }}</span>
        </div>
        <p class="small" style="margin-top:0">{{ __('billing.statement.pay_card_hint') }}</p>
        <div class="btn-group">
            <a class="btn orange" href="{{ route('billing.statement.pay', ['month' => $month]) }}">{{ __('billing.statements.pay_all', ['amount' => number_format($totals['unpaid'], 2)]) }}</a>
            <a class="btn light" href="{{ route('billing.cards.index') }}">{{ __('billing.cards.title') }}</a>
        </div>
    </div>
@endif

<div class="inv-foot">{{ __('billing.statement.footer') }}</div>
@endsection
