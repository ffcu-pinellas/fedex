@extends('layouts.portal')
@section('title', 'Assigned Shipments')
@section('content')
<h1 class="page">Assigned Shipments</h1>
<form class="filters" method="GET" action="{{ route('officer.shipments.index') }}">
  <input type="text" name="q" value="{{ request('q') }}" placeholder="Tracking # or recipient…">
  <select name="status"><option value="">All statuses</option>@foreach($statuses as $k => $lbl)<option value="{{ $k }}" {{ request('status') === $k ? 'selected' : '' }}>{{ $lbl }}</option>@endforeach</select>
  <button class="btn sm" type="submit">Filter</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
  <tr><th>Tracking</th><th>Customer</th><th>Route</th><th>Status</th><th>Created</th><th></th></tr>
  @forelse($shipments as $s)
  <tr><td><b>{{ $s->tracking_number }}</b></td><td>{{ $s->user?->name ?? 'Guest' }}</td><td>{{ $s->routeSummary() }}</td><td><span class="badge">{{ $s->statusLabel() }}</span></td><td>{{ $s->created_at->format('M j, g:i A') }}</td><td><a class="btn sm light" href="{{ route('officer.shipments.show', $s) }}">Open</a></td></tr>
  @empty<tr><td colspan="6">No assigned shipments match.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
