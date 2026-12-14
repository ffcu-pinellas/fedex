@extends('layouts.portal')
@section('title', __('ui.user.dashboard.my_dashboard'))
@section('content')
@php
  $hasShipAgain = \Illuminate\Support\Facades\Route::has('portal.ship.again');
  $shipCta = '/portal/ship';
@endphp

<div class="dash-hero">
  <div class="dash-hero__main">
    <span class="dash-eyebrow">{{ __('fedex.my_fedex') }}</span>
    <h1>{{ __('fedex.welcome') }}, {{ auth()->user()->name }}</h1>
    <p>{{ __('fedex.dashboard_subtitle') }}</p>
    <div class="dash-hero__actions">
      <a class="btn orange" href="{{ $shipCta }}">{{ __('fedex.ship_a_package') }}</a>
      <a class="btn light" href="/portal/track">{{ __('fedex.track_package') }}</a>
      <a class="btn light" href="/portal/user/shipments">{{ __('fedex.my_shipments') }}</a>
    </div>
  </div>
  <div class="dash-hero__card">
    <b>{{ __('dashboard.need_help_title') }}</b>
    <p>{{ __('dashboard.need_help_body') }}</p>
    <a href="/portal/support">{{ __('dashboard.visit_support') }} →</a>
  </div>
</div>

<div class="dash-stats">
  <a class="dash-stat dash-stat--orange" href="{{ route('user.shipments.index') }}">
    <span class="dash-stat__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7l9-4 9 4-9 4-9-4z"/><path d="M3 7v10l9 4 9-4V7"/><path d="M12 11v10"/></svg></span>
    <span class="dash-stat__body">
      <span class="dash-stat__lbl">{{ __('fedex.active_shipments') }}</span>
      <span class="dash-stat__num">{{ $activeCount }}</span>
      <span class="dash-stat__hint">{{ __('fedex.active_shipments_hint') }}</span>
    </span>
  </a>
  <a class="dash-stat dash-stat--green" href="{{ route('user.shipments.index') }}">
    <span class="dash-stat__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg></span>
    <span class="dash-stat__body">
      <span class="dash-stat__lbl">{{ __('fedex.delivered') }}</span>
      <span class="dash-stat__num">{{ $deliveredCount }}</span>
      <span class="dash-stat__hint">{{ __('fedex.delivered_hint') }}</span>
    </span>
  </a>
  <a class="dash-stat" href="{{ route('user.incoming') }}">
    <span class="dash-stat__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 21h16"/></svg></span>
    <span class="dash-stat__body">
      <span class="dash-stat__lbl">{{ __('fedex.incoming_shipments') }}</span>
      <span class="dash-stat__num">{{ $incomingCount }}</span>
      <span class="dash-stat__hint">{{ __('fedex.incoming_hint') }}</span>
    </span>
  </a>
</div>

<div class="dash-grid">
  <div class="dash-main">
    <div class="card flush" style="margin:0">
      <div class="card-pad">
        <div class="dash-panel-head">
          <h2>{{ __('fedex.recent_shipments') }}</h2>
          <a class="btn sm light" href="{{ route('user.shipments.index') }}">{{ __('fedex.view_all') }}</a>
        </div>
      </div>
      <div class="table-scroll">
        <table class="tbl">
          <thead>
            <tr>
              <th>{{ __('fedex.tracking') }}</th>
              <th>{{ __('fedex.route') }}</th>
              <th>{{ __('fedex.status') }}</th>
              <th>{{ __('fedex.est_delivery') }}</th>
              <th class="actions"><span class="sr-only">{{ __('fedex.action') }}</span></th>
            </tr>
          </thead>
          <tbody>
          @forelse($shipments as $s)
            <tr>
              <td>
                <a href="{{ route('user.shipments.show', $s) }}"><b class="mono">{{ $s->tracking_number }}</b></a>
                <span class="dash-incoming__meta">{{ $s->service->name ?? '' }}</span>
              </td>
              <td>{{ $s->routeSummary() }}</td>
              <td><span class="badge {{ $s->statusColor() }}">{{ $s->statusLabel() }}</span></td>
              <td>{{ $s->estimated_delivery_at?->format('M j, Y') ?? '—' }}</td>
              <td class="actions">
                <div class="btn-group" style="justify-content:flex-end">
                  <a class="btn sm light" href="/portal/track?number={{ rawurlencode($s->tracking_number) }}">{{ __('dashboard.track') }}</a>
                  @if($hasShipAgain)
                    <a class="btn sm light" href="{{ route('portal.ship.again', $s) }}">{{ __('dashboard.ship_again') }}</a>
                  @endif
                  <a class="btn sm light" href="{{ route('user.shipments.show', $s) }}">{{ __('fedex.view') }}</a>
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="5">
              <div class="empty-state">
                <h3>{{ __('dashboard.no_shipments_title') }}</h3>
                <p>{{ __('dashboard.no_shipments_body') }}</p>
                <a class="btn orange" href="{{ $shipCta }}">{{ __('fedex.ship_a_package') }}</a>
              </div>
            </td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
      @if($shipments->hasPages())
        <div class="card-pad" style="padding-top:0">{{ $shipments->links() }}</div>
      @endif
    </div>

    <div class="card" style="margin:0">
      <div class="dash-panel-head">
        <h2>{{ __('fedex.recent_support') }}</h2>
        <a class="btn sm light" href="{{ route('user.tickets.index') }}">{{ __('fedex.view_all') }}</a>
      </div>
      @if($tickets->isEmpty())
        <div class="empty-state" style="padding:14px 8px 8px">
          <p class="small" style="margin:0 0 10px">{{ __('fedex.no_tickets') }}</p>
          <a class="btn sm light" href="{{ route('user.tickets.create') }}">{{ __('fedex.new_ticket') }}</a>
        </div>
      @else
        <ul class="list">
          @foreach($tickets as $t)
            <li class="list-row">
              <div class="li-main">
                <a class="li-title" href="{{ route('user.tickets.show', $t) }}">#{{ $t->id }} · {{ \Illuminate\Support\Str::limit($t->subject, 60) }}</a>
                <span class="meta">{{ $t->created_at->format('M j, Y') }}</span>
              </div>
              <span class="badge {{ $t->status === 'closed' ? 'grey' : 'blue' }}">{{ ucwords(str_replace('_', ' ', $t->status)) }}</span>
            </li>
          @endforeach
        </ul>
      @endif
    </div>
  </div>

  <aside class="dash-side">
    <div class="card" style="margin:0">
      <div class="dash-panel-head">
        <h2>{{ __('dashboard.incoming_holds') }}</h2>
        <a class="btn sm light" href="{{ route('user.incoming') }}">{{ __('fedex.view_all') }}</a>
      </div>
      <p class="dash-muted" style="margin:0 0 6px">{{ __('dashboard.incoming_hint') }}</p>
      @forelse($incomingShipments as $in)
        <div class="dash-incoming__row">
          <div>
            <b class="mono">{{ $in->tracking_number }}</b>
            <span class="dash-incoming__meta">{{ $in->sender_city }}, {{ $in->sender_state }} → {{ $in->recipient_city }}, {{ $in->recipient_state }}</span>
          </div>
          <span class="badge {{ $in->statusColor() }}">{{ $in->statusLabel() }}</span>
        </div>
      @empty
        <p class="dash-muted" style="margin:0">{{ __('dashboard.no_incoming') }}</p>
      @endforelse
    </div>

    <div class="card" style="margin:0">
      <div class="dash-panel-head">
        <h2>{{ __('dashboard.billing_invoices') }}</h2>
        <a class="btn sm light" href="/portal/billing">{{ __('dashboard.view_billing') }}</a>
      </div>
      <p class="dash-muted" style="margin:0 0 8px">{{ __('dashboard.billing_hint') }}</p>
      <div class="dash-billing__row">
        <div>
          <span class="dash-billing__lbl">{{ __('dashboard.unpaid_invoices') }}</span>
          <div class="dash-billing__num">{{ $unpaidCount }}</div>
        </div>
        <div style="text-align:right">
          <span class="dash-billing__lbl">{{ __('dashboard.invoices_total') }}</span>
          <div class="dash-billing__num">${{ number_format($unpaidTotal, 2) }}</div>
        </div>
      </div>
      <div style="margin-top:10px"><a class="btn sm light" href="/portal/billing">{{ __('dashboard.manage_billing') }}</a></div>
    </div>

    <div class="card" style="margin:0">
      <div class="dash-panel-head"><h2>{{ __('dashboard.quick_access') }}</h2></div>
      <div class="dash-tiles">
        <a class="dash-tile" href="{{ route('user.addresses.index') }}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16v12H4z"/><path d="M4 8l8 5 8-5"/></svg>
          <span>{{ __('fedex.address_book') }}</span>
        </a>
        <a class="dash-tile" href="{{ route('user.templates.index') }}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h9l3 3v15H6z"/><path d="M9 12h6M9 16h6"/></svg>
          <span>{{ __('fedex.shipment_templates') }}</span>
        </a>
        <a class="dash-tile" href="{{ route('user.documents.index') }}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3h7l4 4v14H7z"/><path d="M14 3v5h5"/></svg>
          <span>{{ __('fedex.my_documents') }}</span>
        </a>
        <a class="dash-tile" href="{{ route('user.claims.index') }}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l9 4v5c0 4.5-3 7.5-9 9-6-1.5-9-4.5-9-9V7z"/><path d="M12 8v4"/><path d="M12 15h.01"/></svg>
          <span>{{ __('fedex.my_claims') }}</span>
        </a>
        <a class="dash-tile" href="{{ route('portal.notifications.index') }}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 10-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
          <span>{{ __('fedex.notifications') }}</span>
        </a>
        <a class="dash-tile" href="{{ route('portal.security') }}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
          <span>{{ __('fedex.sign_in_security') }}</span>
        </a>
        <a class="dash-tile" href="{{ route('portal.account') }}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/></svg>
          <span>{{ __('fedex.my_account') }}</span>
        </a>
        <a class="dash-tile" href="{{ route('user.tickets.index') }}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg>
          <span>{{ __('fedex.support_tickets') }}</span>
        </a>
      </div>
    </div>
  </aside>
</div>
@endsection
