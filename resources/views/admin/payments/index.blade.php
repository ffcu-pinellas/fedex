@extends('layouts.portal')
@section('title', __('ui.common.nav.payments'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.payments') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.payments_hint') }}</p>
  </div>
</div>

<div class="grid">
  <div class="kpi orange">
    <span class="lbl">{{ __('fedex.pending_manual_total') }}</span>
    <span class="num">${{ number_format($pendingTotal, 2) }}</span>
    <span class="hint">{{ __('fedex.pending_manual_hint') }}</span>
  </div>
</div>

<form class="filters" method="GET" action="{{ route('admin.payments.index') }}">
  <div>
    <label class="f" for="payment-filter">{{ __('fedex.status') }}</label>
    <select id="payment-filter" name="status">
      <option value="">{{ __('fedex.all_statuses') }}</option>
      @foreach(['pending_manual' => __('ui.common.status.pending_manual_charge'), 'charged' => __('ui.common.status.charged'), 'failed' => 'Failed', 'rejected' => __('ui.common.status.rejected')] as $v => $l)
        <option value="{{ $v }}" {{ $status === $v ? 'selected' : '' }}>{{ $l }}</option>
      @endforeach
    </select>
  </div>
  <button class="btn" type="submit">{{ __('fedex.filter') }}</button>
  @if($status !== '')
    <a class="btn light" href="{{ route('admin.payments.index') }}">{{ __('fedex.clear') }}</a>
  @endif
</form>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>#</th>
          <th>{{ __('fedex.shipment') }}</th>
          <th>{{ __('fedex.customer') }}</th>
          <th>{{ __('fedex.card') }}</th>
          <th>{{ __('fedex.amount') }}</th>
          <th>{{ __('fedex.status') }}</th>
          <th>{{ __('fedex.captured') }}</th>
          <th class="actions"></th>
        </tr>
      </thead>
      <tbody>
      @forelse($payments as $p)
        <tr>
          <td><b>#{{ $p->id }}</b></td>
          <td>
            @if($p->shipment)
              <a href="{{ route('admin.shipments.show', $p->shipment) }}">{{ $p->shipment->tracking_number }}</a>
            @else
              <span class="muted">—</span>
            @endif
          </td>
          <td>{{ $p->user->name ?? $p->guest_email ?? __('fedex.guest') }}</td>
          <td>{{ $p->brand }} •••• {{ $p->last4 }}<br><span class="small">{{ __('fedex.expires') }} {{ $p->exp_month }}/{{ substr((string) $p->exp_year, -2) }}</span></td>
          <td><b>${{ number_format($p->amount, 2) }}</b></td>
          <td><span class="badge {{ $p->statusColor() }}">{{ ucwords(str_replace('_',' ', $p->status)) }}</span></td>
          <td class="small">{{ $p->created_at->format('M j, g:i A') }}</td>
          <td class="actions"><a class="btn sm light" href="{{ route('admin.payments.show', $p) }}">{{ __('fedex.review') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="8">
          <div class="empty-state">
            <h3>{{ __('fedex.no_payments') }}</h3>
            <p>{{ __('fedex.no_payments_hint') }}</p>
          </div>
        </td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $payments->links() }}</div>
@endsection
