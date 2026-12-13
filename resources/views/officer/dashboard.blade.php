@extends('layouts.portal')
@section('title', 'Officer Dashboard')
@section('content')
<h1 class="page">Officer Dashboard</h1>
<p class="subtitle">Your assigned shipments{{ auth()->user()->isAdmin() ? ' (admin view: all shipments)' : '' }}.</p>
<div class="grid">
  <div class="kpi"><div class="num">{{ $assignedCount }}</div><div class="lbl">Assigned</div></div>
  <div class="kpi orange"><div class="num">{{ $inTransit }}</div><div class="lbl">In Transit</div></div>
  <div class="kpi red"><div class="num">{{ $exceptions }}</div><div class="lbl">Exceptions</div></div>
  <div class="kpi green"><div class="num">{{ $deliveredToday }}</div><div class="lbl">Delivered Today</div></div>
</div>
<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
  <tr><th>Tracking</th><th>Customer</th><th>Service</th><th>Route</th><th>Status</th><th></th></tr>
  @forelse($shipments as $s)
  <tr><td><b>{{ $s->tracking_number }}</b></td><td>{{ $s->user?->name ?? 'Guest' }}</td><td>{{ $s->service->name ?? '—' }}</td><td>{{ $s->routeSummary() }}</td><td><span class="badge">{{ $s->statusLabel() }}</span></td><td><a class="btn sm light" href="{{ route('officer.shipments.show', $s) }}">Add Scan</a></td></tr>
  @empty<tr><td colspan="6">No shipments assigned to you yet.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
