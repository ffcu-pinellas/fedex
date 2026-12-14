@extends('layouts.portal')
@section('title', __('billing.title'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
@endpush
@section('content')
@php
    $currentMonth = now()->format('Y-m');
    $defaultCard = $cards->first(fn ($c) => $c->is_default && ! $c->isExpired()) ?? $cards->first(fn ($c) => ! $c->isExpired());
    $hasStatementForCurrent = $statementGroups->contains('month', $currentMonth);
@endphp

<div class="page-head">
    <div>
        <h1 class="page">{{ __('billing.title') }}</h1>
        <p class="subtitle" style="margin-bottom:0">{{ __('billing.subtitle') }}</p>
    </div>
    <div class="actions">
        <a class="btn light" href="{{ route('billing.cards.index') }}">{{ __('billing.cards.title') }}</a>
        <a class="btn" href="{{ route('billing.statement', ['month' => $currentMonth]) }}">{{ __('billing.statement.view_current') }}</a>
    </div>
</div>

<nav class="billing-subnav" aria-label="{{ __('billing.nav_label') }}">
    <a class="active" href="{{ route('billing.index') }}" aria-current="page">{{ __('billing.nav.overview') }}</a>
    <a href="{{ route('billing.cards.index') }}">{{ __('billing.nav.cards') }}</a>
    <a href="{{ route('billing.statement', ['month' => $currentMonth]) }}">{{ __('billing.nav.statement') }}</a>
</nav>

<div class="grid">
    <div class="kpi orange">
        <span class="lbl">{{ __('billing.kpi.unpaid') }}</span>
        <span class="num">${{ number_format($unpaidTotal, 2) }}</span>
        <span class="hint">{{ trans_choice('billing.kpi.unpaid_hint', $unpaidCount, ['count' => $unpaidCount]) }}</span>
    </div>
    <div class="kpi green">
        <span class="lbl">{{ __('billing.kpi.paid') }}</span>
        <span class="num">${{ number_format($paidTotal, 2) }}</span>
        <span class="hint">{{ __('billing.kpi.paid_hint') }}</span>
    </div>
    <div class="kpi {{ $overdueCount > 0 ? 'red' : 'blue' }}">
        <span class="lbl">{{ __('billing.kpi.overdue') }}</span>
        <span class="num">{{ $overdueCount }}</span>
        <span class="hint">{{ __('billing.kpi.overdue_hint') }}</span>
    </div>
    <div class="kpi">
        <span class="lbl">{{ __('billing.kpi.cards') }}</span>
        <span class="num">{{ $cards->count() }}</span>
        <span class="hint">{{ __('billing.kpi.cards_hint') }}</span>
    </div>
</div>

@if($unpaidCount > 0)
    <div class="notice warn">
        <strong>{{ trans_choice('billing.notice.owe', $unpaidCount, ['count' => $unpaidCount, 'amount' => number_format($unpaidTotal, 2)]) }}</strong>
        {{ __('billing.notice.owe_hint') }}
    </div>
@endif

<div class="card flush">
    <div class="card-pad" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <h2 style="margin:0">{{ __('billing.invoices.title') }}</h2>
        <span class="small">{{ __('billing.invoices.count', ['count' => $invoices->count()]) }}</span>
    </div>
    <div class="table-scroll">
        <table class="tbl">
            <thead>
                <tr>
                    <th scope="col">{{ __('billing.invoices.number') }}</th>
                    <th scope="col">{{ __('billing.invoices.date') }}</th>
                    <th scope="col">{{ __('billing.invoices.shipment') }}</th>
                    <th scope="col">{{ __('billing.invoices.amount') }}</th>
                    <th scope="col">{{ __('billing.invoices.status') }}</th>
                    <th scope="col">{{ __('billing.invoices.due') }}</th>
                    <th scope="col" class="actions"><span class="sr-only">{{ __('billing.common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse($invoices as $invoice)
                    <tr>
                        <td><a href="{{ route('billing.invoices.show', $invoice) }}"><strong>{{ $invoice->number }}</strong></a></td>
                        <td class="small">{{ ($invoice->created_at ?? now())->format('M j, Y') }}</td>
                        <td>
                            @if($invoice->shipment)
                                <a href="{{ route('billing.invoices.show', $invoice) }}">{{ $invoice->shipment->tracking_number }}</a>
                                <div class="small">{{ $invoice->shipment->service?->name }}</div>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td><span class="billing-amount">${{ number_format((float) $invoice->total, 2) }}</span></td>
                        <td>
                            <span class="badge {{ $invoice->statusColor() }}">{{ $invoice->statusLabel() }}</span>
                            @if($invoice->isOverdue())<span class="badge red">{{ __('billing.invoice.overdue') }}</span>@endif
                        </td>
                        <td class="small">{{ $invoice->due_date?->format('M j, Y') ?? '—' }}</td>
                        <td class="actions">
                            <a class="btn sm light" href="{{ route('billing.invoices.show', $invoice) }}">{{ __('billing.common.view') }}</a>
                            @if($invoice->isUnpaid())
                                <a class="btn sm orange" href="{{ route('billing.invoices.pay', $invoice) }}">{{ __('billing.common.pay_now') }}</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <h3>{{ __('billing.invoices.empty_title') }}</h3>
                                <p>{{ __('billing.invoices.empty_hint') }}</p>
                                <a class="btn" href="{{ route('portal.ship.create') }}">{{ __('billing.invoices.empty_cta') }}</a>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<h2 class="section-title">{{ __('billing.statements.title') }}</h2>
@if($statementGroups->isEmpty())
    <div class="card">
        <div class="empty-state" style="padding:24px">
            <h3>{{ __('billing.statements.empty_title') }}</h3>
            <p>{{ __('billing.statements.empty_hint') }}</p>
            <a class="btn light" href="{{ route('billing.statement', ['month' => $currentMonth]) }}">{{ __('billing.statement.view_current') }}</a>
        </div>
    </div>
@else
    <div class="cards-grid">
        @foreach($statementGroups as $group)
            <div class="card" style="margin:0">
                <div class="card-title">
                    <h3 style="margin:0">{{ $group['label'] }}</h3>
                    <span class="badge {{ $group['unpaid_count'] > 0 ? 'amber' : 'green' }}">{{ trans_choice('billing.statements.invoice_count', $group['count'], ['count' => $group['count']]) }}</span>
                </div>
                <dl class="kv" style="grid-template-columns:1fr auto;gap:6px 12px">
                    <dt>{{ __('billing.statements.paid') }}</dt>
                    <dd style="text-align:right">${{ number_format($group['paid'], 2) }}</dd>
                    <dt>{{ __('billing.statements.unpaid') }}</dt>
                    <dd style="text-align:right">${{ number_format($group['unpaid'], 2) }}</dd>
                </dl>
                <div class="btn-group" style="margin-top:14px">
                    <a class="btn sm light" href="{{ route('billing.statement', ['month' => $group['month']]) }}">{{ __('billing.statements.view') }}</a>
                    @if($group['unpaid_count'] > 0)
                        <a class="btn sm orange" href="{{ route('billing.statement.pay', ['month' => $group['month']]) }}">{{ __('billing.statements.pay_unpaid') }}</a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif

<h2 class="section-title">{{ __('billing.cards.short_title') }}</h2>
<div class="card">
    <div class="pay-layout" style="align-items:center">
        <div>
            @if($defaultCard)
                <p style="margin-top:0"><strong>{{ __('billing.cards.ready_title') }}</strong></p>
                <p class="small">{{ __('billing.cards.ready_hint', ['brand' => $defaultCard->brand_label, 'last4' => $defaultCard->last4]) }}</p>
                <p class="small">{{ __('billing.cards.use_note') }}</p>
                <div class="btn-group">
                    <a class="btn sm" href="{{ route('billing.cards.index') }}">{{ __('billing.cards.manage') }}</a>
                    <a class="btn sm light" href="{{ route('billing.statement', ['month' => $currentMonth]) }}">{{ __('billing.statement.view_current') }}</a>
                </div>
            @else
                <p style="margin-top:0"><strong>{{ __('billing.cards.none_title') }}</strong></p>
                <p class="small">{{ __('billing.cards.none_hint') }}</p>
                <p class="small">{{ __('billing.cards.use_note') }}</p>
                <div class="btn-group">
                    <a class="btn sm" href="{{ route('billing.cards.index') }}">{{ __('billing.cards.add_cta') }}</a>
                </div>
            @endif
        </div>
        <div class="card-visual-wrap">
            @if($defaultCard)
                @include('portal.billing._virtual-card', [
                    'brand' => $defaultCard->brand,
                    'brandLabel' => $defaultCard->brand_label,
                    'last4' => $defaultCard->last4,
                    'holder' => $defaultCard->holder_name,
                    'exp' => $defaultCard->expiry_label,
                    'isDefault' => $defaultCard->is_default,
                ])
            @endif
        </div>
    </div>
</div>
@endsection
