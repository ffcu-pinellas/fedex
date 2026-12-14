@extends('layouts.portal')
@section('title', __('billing.admin.title'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
@endpush
@section('content')
<div class="page-head">
    <div>
        <h1 class="page">{{ __('billing.admin.title') }}</h1>
        <p class="subtitle" style="margin-bottom:0">{{ __('billing.admin.subtitle') }}</p>
    </div>
    <div class="actions">
        <a class="btn light" href="{{ route('admin.billing.statements') }}">{{ __('billing.nav.statements') }}</a>
        <a class="btn light" href="{{ route('admin.billing.cards') }}">{{ __('billing.admin.cards_title') }}</a>
        <form method="POST" action="{{ route('admin.billing.generate') }}" style="margin:0">
            @csrf
            <button class="btn orange" type="submit" @if($missingCount === 0) disabled @endif>
                {{ __('billing.admin.generate_missing') }}@if($missingCount > 0) ({{ $missingCount }})@endif
            </button>
        </form>
    </div>
</div>

<nav class="billing-subnav" aria-label="{{ __('billing.nav_label') }}">
    <a class="active" href="{{ route('admin.billing.index') }}" aria-current="page">{{ __('billing.nav.invoices') }}</a>
    <a href="{{ route('admin.billing.statements') }}">{{ __('billing.nav.statements') }}</a>
    <a href="{{ route('admin.billing.cards') }}">{{ __('billing.nav.cards') }}</a>
</nav>

@if($missingCount > 0)
    <div class="notice warn">
        {{ trans_choice('billing.admin.missing_notice', $missingCount, ['count' => $missingCount]) }}
    </div>
@endif

<div class="grid">
    <div class="kpi orange">
        <span class="lbl">{{ __('billing.kpi.unpaid') }}</span>
        <span class="num">${{ number_format($unpaidTotal, 2) }}</span>
        <span class="hint">{{ trans_choice('billing.admin.unpaid_hint', $unpaidCount, ['count' => $unpaidCount]) }}</span>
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
        <span class="lbl">{{ __('billing.admin.missing') }}</span>
        <span class="num">{{ $missingCount }}</span>
        <span class="hint">{{ __('billing.admin.missing_hint') }}</span>
    </div>
</div>

<form class="filters" method="GET" action="{{ route('admin.billing.index') }}">
    <div>
        <label class="f" for="billing-q">{{ __('billing.admin.search') }}</label>
        <input type="search" id="billing-q" name="q" value="{{ $q }}" placeholder="{{ __('billing.admin.search_ph') }}" style="min-width:240px">
    </div>
    <div>
        <label class="f" for="billing-status">{{ __('billing.invoices.status') }}</label>
        <select id="billing-status" name="status">
            <option value="">{{ __('billing.admin.all_statuses') }}</option>
            @foreach(\App\Models\Invoice::STATUSES as $value => $label)
                <option value="{{ $value }}" {{ $status === $value ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button class="btn" type="submit">{{ __('billing.admin.filter') }}</button>
    @if($q !== '' || $status !== '')
        <a class="btn light" href="{{ route('admin.billing.index') }}">{{ __('billing.admin.clear') }}</a>
    @endif
    <span class="small" style="margin-left:auto">{{ __('billing.admin.result_count', ['count' => $invoices->total()]) }}</span>
</form>

<div class="card flush">
    <div class="table-scroll">
        <table class="tbl">
            <thead>
                <tr>
                    <th scope="col">{{ __('billing.invoices.number') }}</th>
                    <th scope="col">{{ __('billing.admin.customer') }}</th>
                    <th scope="col">{{ __('billing.invoices.shipment') }}</th>
                    <th scope="col">{{ __('billing.invoices.amount') }}</th>
                    <th scope="col">{{ __('billing.invoices.status') }}</th>
                    <th scope="col">{{ __('billing.invoices.due') }}</th>
                    <th scope="col">{{ __('billing.admin.created') }}</th>
                    <th scope="col" class="actions"><span class="sr-only">{{ __('billing.common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse($invoices as $invoice)
                    <tr>
                        <td><a href="{{ route('admin.billing.invoices.show', $invoice) }}"><strong>{{ $invoice->number }}</strong></a></td>
                        <td>
                            @if($invoice->user)
                                {{ $invoice->user->name }}
                                <div class="small">{{ $invoice->user->email }}</div>
                            @else
                                {{ $invoice->guest_email ?: __('billing.common.guest_customer') }}
                                <div class="small"><span class="badge grey">{{ __('billing.common.guest') }}</span></div>
                            @endif
                        </td>
                        <td>
                            @if($invoice->shipment)
                                <a href="{{ route('admin.shipments.show', $invoice->shipment) }}">{{ $invoice->shipment->tracking_number }}</a>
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
                        <td class="small">{{ ($invoice->created_at ?? now())->format('M j, Y') }}</td>
                        <td class="actions">
                            <a class="btn sm light" href="{{ route('admin.billing.invoices.show', $invoice) }}">{{ __('billing.common.view') }}</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <h3>{{ __('billing.admin.empty_title') }}</h3>
                                <p>{{ __('billing.admin.empty_hint') }}</p>
                                @if($missingCount > 0)
                                    <form method="POST" action="{{ route('admin.billing.generate') }}" style="margin-top:12px">
                                        @csrf
                                        <button class="btn orange" type="submit">{{ __('billing.admin.generate_missing') }} ({{ $missingCount }})</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="pager">{{ $invoices->links() }}</div>
@endsection
