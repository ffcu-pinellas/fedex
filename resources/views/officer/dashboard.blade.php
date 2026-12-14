@extends('layouts.portal')
@section('title', __('ui.staff.officer.officer_dashboard'))
@section('content')
<h1 class="page">{{ __('ui.staff.officer.officer_dashboard') }}</h1>
<p class="subtitle">Your assigned shipments{{ auth()->user()->isAdmin() ? ' (admin view: all shipments)' : '' }}.</p>
<div class="grid">
  <div class="kpi"><div class="num">{{ $assignedCount }}</div><div class="lbl">{{ __('ui.common.status.assigned') }}</div></div>
  <div class="kpi orange"><div class="num">{{ $inTransit }}</div><div class="lbl">{{ __('ui.common.status.in_transit_2') }}</div></div>
  <div class="kpi red"><div class="num">{{ $exceptions }}</div><div class="lbl">{{ __('ui.common.status.exceptions') }}</div></div>
  <div class="kpi green"><div class="num">{{ $deliveredToday }}</div><div class="lbl">{{ __('ui.staff.officer.delivered_today') }}</div></div>
</div>
<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
  <tr><th>{{ __('ui.common.fields.tracking') }}</th><th>Customer</th><th>Service</th><th>Route</th><th>Status</th><th></th></tr>
  @forelse($shipments as $s)
  <tr><td><b>{{ $s->tracking_number }}</b></td><td>{{ $s->user?->name ?? 'Guest' }}</td><td>{{ $s->service->name ?? '—' }}</td><td>{{ $s->routeSummary() }}</td><td><span class="badge">{{ $s->statusLabel() }}</span></td><td><a class="btn sm light" href="{{ route('officer.shipments.show', $s) }}">{{ __('ui.staff.officer.add_scan') }}</a></td></tr>
  @empty<tr><td colspan="6">{{ __('ui.staff.officer.no_shipments_assigned_to_you_yet') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
