@extends('layouts.portal')
@section('title', __('ui.user.dashboard.my_dashboard'))
@section('content')
<div class="page-head">
  <div>
    <span class="eyebrow">{{ __('fedex.my_fedex') }}</span>
    <h1 class="page">{{ __('fedex.welcome') }}, {{ auth()->user()->name }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.dashboard_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn orange" href="{{ route('portal.ship.create') }}">{{ __('fedex.ship_a_package') }}</a>
    <a class="btn light" href="/portal/track">{{ __('fedex.track_package') }}</a>
  </div>
</div>

<div class="grid">
  <a class="kpi orange" href="{{ route('user.shipments.index') }}">
    <span class="lbl">{{ __('fedex.active_shipments') }}</span>
    <span class="num">{{ $activeCount }}</span>
    <span class="hint">{{ __('fedex.active_shipments_hint') }}</span>
  </a>
  <a class="kpi green" href="{{ route('user.shipments.index') }}">
    <span class="lbl">{{ __('fedex.delivered') }}</span>
    <span class="num">{{ $deliveredCount }}</span>
    <span class="hint">{{ __('fedex.delivered_hint') }}</span>
  </a>
  <a class="kpi" href="{{ route('user.incoming') }}">
    <span class="lbl">{{ __('fedex.incoming_shipments') }}</span>
    <span class="num">{{ $incomingCount }}</span>
    <span class="hint">{{ __('fedex.incoming_hint') }}</span>
  </a>
</div>

<div class="card flush">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('fedex.recent_shipments') }}</h2>
      <a class="btn sm light" href="{{ route('user.shipments.index') }}">{{ __('fedex.view_all') }}</a>
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('fedex.tracking') }}</th>
          <th>{{ __('fedex.service') }}</th>
          <th>{{ __('fedex.route') }}</th>
          <th>{{ __('fedex.status') }}</th>
          <th>{{ __('fedex.est_delivery') }}</th>
          <th class="actions"><span class="sr-only">{{ __('fedex.action') }}</span></th>
        </tr>
      </thead>
      <tbody>
      @forelse($shipments as $s)
        <tr>
          <td><b class="mono">{{ $s->tracking_number }}</b></td>
          <td>{{ $s->service->name ?? '—' }}</td>
          <td>{{ $s->routeSummary() }}</td>
          <td><span class="badge {{ $s->statusColor() }}">{{ $s->statusLabel() }}</span></td>
          <td>{{ $s->estimated_delivery_at?->format('M j, Y') ?? '—' }}</td>
          <td class="actions"><a class="btn sm light" href="{{ route('user.shipments.show', $s) }}">{{ __('fedex.view') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="6">
          <div class="empty-state">
            <h3>{{ __('fedex.no_shipments') }}</h3>
            <p>{{ __('fedex.create_first') }}.</p>
            <a class="btn orange" href="{{ route('portal.ship.create') }}">{{ __('fedex.ship_a_package') }}</a>
          </div>
        </td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $shipments->links() }}</div>

<div class="frow" style="align-items:start">
  <div class="card">
    <div class="card-title">
      <h2>{{ __('fedex.recent_support') }}</h2>
      <a class="btn sm light" href="{{ route('user.tickets.index') }}">{{ __('fedex.view_all') }}</a>
    </div>
    @if($tickets->isEmpty())
      <div class="empty-state" style="padding:18px 8px 10px">
        <p class="small" style="margin:0 0 12px">{{ __('fedex.no_tickets') }}</p>
        <a class="btn sm light" href="{{ route('user.tickets.create') }}">{{ __('fedex.new_ticket') }}</a>
      </div>
    @else
      <ul class="list">
        @foreach($tickets as $t)
          <li class="list-row">
            <div class="li-main">
              <a class="li-title" href="{{ route('user.tickets.show', $t) }}">#{{ $t->id }} · {{ \Illuminate\Support\Str::limit($t->subject, 52) }}</a>
              <span class="meta">{{ $t->created_at->format('M j, Y') }}</span>
            </div>
            <span class="badge {{ $t->status === 'closed' ? 'grey' : 'blue' }}">{{ ucwords(str_replace('_', ' ', $t->status)) }}</span>
          </li>
        @endforeach
      </ul>
    @endif
  </div>

  <div class="card">
    <div class="card-title">
      <h2>{{ __('fedex.quick_links') }}</h2>
    </div>
    <div class="quick-links">
      <a class="quick-link" href="{{ route('user.addresses.index') }}">{{ __('fedex.address_book') }}</a>
      <a class="quick-link" href="{{ route('user.templates.index') }}">{{ __('fedex.shipment_templates') }}</a>
      <a class="quick-link" href="{{ route('user.documents.index') }}">{{ __('fedex.my_documents') }}</a>
      <a class="quick-link" href="{{ route('portal.account') }}">{{ __('fedex.my_account') }}</a>
      <a class="quick-link" href="{{ route('portal.security') }}">{{ __('fedex.sign_in_security') }}</a>
      <a class="quick-link" href="{{ route('user.claims.index') }}">{{ __('fedex.my_claims') }}</a>
      <a class="quick-link" href="{{ route('user.tickets.index') }}">{{ __('fedex.support_tickets') }}</a>
    </div>
  </div>
</div>
@endsection
