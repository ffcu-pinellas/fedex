@extends('layouts.portal')
@section('title', __('ui.user.dashboard.my_dashboard'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.welcome') }}, {{ auth()->user()->name }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.dashboard_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn orange" href="{{ route('portal.ship.create') }}">{{ __('fedex.rate_ship_package') }}</a>
    <a class="btn light" href="/portal/track">{{ __('fedex.tracking') }}</a>
    <a class="btn light" href="{{ route('portal.claims.create') }}">{{ __('fedex.file_new_claim') }}</a>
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
  <a class="kpi blue" href="{{ route('user.claims.index') }}">
    <span class="lbl">{{ __('fedex.claims_open') }}</span>
    <span class="num">{{ $openClaims }}</span>
    <span class="hint">{{ __('fedex.claims_open_hint') }}</span>
  </a>
  <a class="kpi" href="{{ route('portal.notifications.index') }}">
    <span class="lbl">{{ __('fedex.notifications') }}</span>
    <span class="num">{{ $unreadNotifications }}</span>
    <span class="hint">{{ __('fedex.unread_hint') }}</span>
  </a>
</div>

<div class="card">
  <div class="card-title">
    <h2 style="margin:0">{{ __('fedex.my_shipments') }}</h2>
    <a class="btn sm light" href="{{ route('user.shipments.index') }}">{{ __('fedex.view_all') }}</a>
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
          <th class="actions"></th>
        </tr>
      </thead>
      <tbody>
      @forelse($shipments as $s)
        <tr>
          <td><b>{{ $s->tracking_number }}</b></td>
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
            <p>{{ __('fedex.create_first') }} — {{ __('fedex.rate_ship_package') }}.</p>
            <a class="btn orange" href="{{ route('portal.ship.create') }}">{{ __('fedex.rate_ship_package') }}</a>
          </div>
        </td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="frow" style="align-items:start">
  <div class="card">
    <div class="card-title">
      <h2 style="margin:0">{{ __('fedex.recent_support') }}</h2>
      <a class="btn sm light" href="{{ route('user.tickets.index') }}">{{ __('fedex.view_all') }}</a>
    </div>
    <div class="table-scroll">
      <table class="tbl">
        <thead><tr><th>#</th><th>{{ __('fedex.subject') }}</th><th>{{ __('fedex.status') }}</th></tr></thead>
        <tbody>
        @forelse($tickets as $t)
          <tr>
            <td><a href="{{ route('user.tickets.show', $t) }}">#{{ $t->id }}</a></td>
            <td>{{ \Illuminate\Support\Str::limit($t->subject, 48) }}</td>
            <td><span class="badge {{ $t->status === 'closed' ? 'grey' : 'blue' }}">{{ ucwords(str_replace('_',' ', $t->status)) }}</span></td>
          </tr>
        @empty
          <tr><td colspan="3">{{ __('fedex.no_tickets') }} <a href="{{ route('user.tickets.create') }}">{{ __('fedex.new_ticket') }}</a></td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.quick_links') }}</h2>
    <div class="btn-group">
      <a class="btn light sm" href="{{ route('user.addresses.index') }}">{{ __('fedex.address_book') }}</a>
      <a class="btn light sm" href="{{ route('user.templates.index') }}">{{ __('fedex.shipment_templates') }}</a>
      <a class="btn light sm" href="{{ route('user.documents.index') }}">{{ __('fedex.my_documents') }}</a>
      <a class="btn light sm" href="{{ route('portal.account') }}">{{ __('fedex.my_account') }}</a>
      <a class="btn light sm" href="{{ route('portal.security') }}">{{ __('fedex.sign_in_security') }}</a>
    </div>
    <h3 class="section-title">{{ __('fedex.delivery_prefs_title') }}</h3>
    <p class="small" style="margin:0 0 10px">{{ __('fedex.delivery_prefs_hint') }}</p>
    <a class="btn sm" href="{{ route('portal.account') }}">{{ __('fedex.manage_delivery_prefs') }}</a>
  </div>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
