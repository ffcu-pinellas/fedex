@extends('layouts.portal')
@section('title', 'My Dashboard')
@section('content')
<h1 class="page">{{ __('fedex.welcome') }}, {{ auth()->user()->name }}</h1>
<p class="subtitle">{{ __('fedex.dashboard_subtitle') }}</p>
<div class="grid">
  <div class="kpi orange"><div class="num">{{ $activeCount }}</div><div class="lbl">{{ __('fedex.active_shipments') }}</div></div>
  <div class="kpi green"><div class="num">{{ $deliveredCount }}</div><div class="lbl">{{ __('fedex.delivered') }}</div></div>
  <div class="kpi"><div class="num">{{ $tickets->count() }}</div><div class="lbl">{{ __('fedex.recent_support') }}</div></div>
</div>
<div style="margin-bottom:18px"><a class="btn orange" href="{{ route('portal.ship.create') }}">{{ __('fedex.rate_ship_package') }}</a></div>
<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
  <tr><th>{{ __('fedex.tracking') }}</th><th>{{ __('fedex.service') }}</th><th>{{ __('fedex.route') }}</th><th>{{ __('fedex.status') }}</th><th>{{ __('fedex.est_delivery') }}</th><th></th></tr>
  @forelse($shipments as $s)
  <tr><td><b>{{ $s->tracking_number }}</b></td><td>{{ $s->service->name ?? '—' }}</td><td>{{ $s->routeSummary() }}</td><td><span class="badge {{ $s->status === 'delivered' ? 'green' : '' }}">{{ $s->statusLabel() }}</span></td><td>{{ $s->estimated_delivery_at?->format('M j, Y') ?? '—' }}</td><td><a class="btn sm light" href="{{ route('user.shipments.show', $s) }}">{{ __('fedex.view') }}</a></td></tr>
  @empty<tr><td colspan="6">{{ __('fedex.no_shipments') }} <a href="{{ route('portal.ship.create') }}">{{ __('fedex.create_first') }}</a>.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
