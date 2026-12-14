@extends('layouts.portal')
@section('title', __('billing.admin.statements_title'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
@endpush
@section('content')
<div class="page-head">
    <div>
        <a class="small" href="{{ route('admin.billing.index') }}">← {{ __('billing.admin.title') }}</a>
        <h1 class="page" style="margin-top:6px">{{ __('billing.admin.statements_title') }}</h1>
        <p class="subtitle" style="margin-bottom:0">{{ __('billing.admin.statements_subtitle') }}</p>
    </div>
    <div class="actions no-print">
        @if($statement)
            <button type="button" class="btn light" onclick="window.print()">{{ __('billing.statement.print') }}</button>
        @endif
        <a class="btn light" href="{{ route('admin.billing.cards') }}">{{ __('billing.admin.cards_title') }}</a>
    </div>
</div>

<nav class="billing-subnav no-print" aria-label="{{ __('billing.nav_label') }}">
    <a href="{{ route('admin.billing.index') }}">{{ __('billing.nav.invoices') }}</a>
    <a class="active" href="{{ route('admin.billing.statements') }}" aria-current="page">{{ __('billing.nav.statements') }}</a>
    <a href="{{ route('admin.billing.cards') }}">{{ __('billing.nav.cards') }}</a>
</nav>

@if(count($options) === 0)
    <div class="card">
        <div class="empty-state">
            <h3>{{ __('billing.admin.statements_empty_title') }}</h3>
            <p>{{ __('billing.admin.statements_empty_hint') }}</p>
            <form method="POST" action="{{ route('admin.billing.generate') }}" style="margin-top:12px">
                @csrf
                <button class="btn orange" type="submit">{{ __('billing.admin.generate_missing') }}</button>
            </form>
        </div>
    </div>
@else
    <form class="filters no-print" method="GET" action="{{ route('admin.billing.statements') }}">
        <div>
            <label class="f" for="st-customer">{{ __('billing.admin.statements_customer') }}</label>
            <select id="st-customer" name="customer" style="min-width:280px">
                @foreach($options as $key => $label)
                    <option value="{{ $key }}" {{ $key === $customer ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="f" for="st-month">{{ __('billing.statement.pick_month') }}</label>
            <select id="st-month" name="month">
                @foreach($months as $value => $label)
                    <option value="{{ $value }}" {{ $value === $month ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn" type="submit">{{ __('billing.statement.go') }}</button>
        <span class="small" style="margin-left:auto">{{ __('billing.statement.month_note') }}</span>
    </form>

    @if($statement)
        @php $totals = $statement['totals']; @endphp
        <div class="statement-summary">
            <div class="ss-item">
                <span class="lbl">{{ __('billing.admin.statements_customer') }}</span>
                <span class="val" style="font-size:15px">{{ $statement['customer_name'] }}</span>
            </div>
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
            <span class="badge {{ $totals['unpaid_count'] > 0 ? 'amber' : 'green' }}">{{ $totals['unpaid_count'] > 0 ? __('billing.statements.with_unpaid') : __('billing.statements.all_paid') }}</span>
        </div>

        @if($totals['void_count'] > 0)
            <div class="notice">{{ __('billing.statements.void_note', ['count' => $totals['void_count'], 'amount' => number_format($totals['void'], 2)]) }}</div>
        @endif

        <div class="card flush">
            <div class="card-pad" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
                <h2 style="margin:0">{{ __('billing.statement.list_title', ['month' => $statement['label']]) }}</h2>
                <span class="small">{{ $statement['customer_email'] }} · {{ $statement['customer_key'] }}</span>
            </div>
            @include('portal.billing._statement-list', ['statement' => $statement, 'isAdmin' => true])
        </div>

        <div class="inv-foot">{{ __('billing.admin.statements_foot', ['month' => $statement['label']]) }}</div>
    @endif
@endif
@endsection
