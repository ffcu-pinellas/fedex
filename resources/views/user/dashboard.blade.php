@extends('layouts.portal')
@section('title', 'My Dashboard')
@section('content')
<h1 class="page">Welcome, {{ auth()->user()->name }}</h1>
<p class="subtitle">Your shipments, tracking and support requests.</p>
<div class="grid">
  <div class="kpi orange"><div class="num">{{ $activeCount }}</div><div class="lbl">Active Shipments</div></div>
  <div class="kpi green"><div class="num">{{ $deliveredCount }}</div><div class="lbl">Delivered</div></div>
  <div class="kpi"><div class="num">{{ $tickets->count() }}</div><div class="lbl">Recent Support Requests</div></div>
</div>
<div style="margin-bottom:18px"><a class="btn orange" href="{{ route('portal.ship.create') }}">Rate &amp; Ship a Package</a></div>
<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
  <tr><th>Tracking</th><th>Service</th><th>Route</th><th>Status</th><th>Est. Delivery</th><th></th></tr>
  @forelse($shipments as $s)
  <tr><td><b>{{ $s->tracking_number }}</b></td><td>{{ $s->service->name ?? '—' }}</td><td>{{ $s->routeSummary() }}</td><td><span class="badge {{ $s->status === 'delivered' ? 'green' : '' }}">{{ $s->statusLabel() }}</span></td><td>{{ $s->estimated_delivery_at?->format('M j, Y') ?? '—' }}</td><td><a class="btn sm light" href="{{ route('user.shipments.show', $s) }}">View</a></td></tr>
  @empty<tr><td colspan="6">No shipments yet. <a href="{{ route('portal.ship.create') }}">Create your first shipment</a>.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
