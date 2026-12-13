@extends('layouts.portal')
@section('title', 'Shipments')
@section('content')
<h1 class="page">Shipments</h1>
<p class="subtitle">All shipments. Status updates automatically from tracking scans.</p>
<div style="margin-bottom:16px"><a class="btn orange" href="{{ route('admin.shipments.create') }}">Create Shipment</a></div>

<form class="filters" method="GET" action="{{ route('admin.shipments.index') }}">
  <input type="text" name="q" value="{{ request('q') }}" placeholder="Tracking #, sender or recipient…">
  <select name="status"><option value="">All statuses</option>
    @foreach($statuses as $k => $lbl)<option value="{{ $k }}" {{ request('status') === $k ? 'selected' : '' }}>{{ $lbl }}</option>@endforeach
  </select>
  <select name="officer_id"><option value="">All officers</option>
    @foreach($officers as $o)<option value="{{ $o->id }}" {{ request('officer_id') == $o->id ? 'selected' : '' }}>{{ $o->name }}</option>@endforeach
  </select>
  <button class="btn sm" type="submit">Filter</button>
</form>

<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
  <tr><th>Tracking</th><th>Customer</th><th>Service</th><th>Route</th><th>Weight</th><th>Rate</th><th>Status</th><th>Officer</th><th></th></tr>
  @forelse($shipments as $s)
  <tr>
    <td><a href="{{ route('admin.shipments.show', $s) }}"><b>{{ $s->tracking_number }}</b></a></td>
    <td>{{ $s->user?->name ?? 'Guest' }}</td>
    <td>{{ $s->service->name ?? '—' }}</td>
    <td>{{ $s->routeSummary() }}</td>
    <td>{{ $s->weight_kg }} kg × {{ $s->packages }}</td>
    <td>{{ $s->rate_amount ? '$' . number_format($s->rate_amount, 2) : '—' }}</td>
    <td><span class="badge {{ $s->status === 'delivered' ? 'green' : ($s->status === 'exception' ? 'red' : ($s->status === 'cancelled' ? 'grey' : '')) }}">{{ $s->statusLabel() }}</span></td>
    <td>{{ $s->officer->name ?? 'Unassigned' }}</td>
    <td><a class="btn sm light" href="{{ route('admin.shipments.show', $s) }}">Manage</a></td>
  </tr>
  @empty
  <tr><td colspan="9">No shipments found.</td></tr>
  @endforelse
</table>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
