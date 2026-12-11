@extends('layouts.portal')
@section('title', 'My Shipments')
@section('content')
<h1 class="page">My Shipments</h1>
<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
  <tr><th>Tracking</th><th>Service</th><th>Route</th><th>Recipient</th><th>Status</th><th>Est. Delivery</th><th></th></tr>
  @forelse($shipments as $s)
  <tr><td><b>{{ $s->tracking_number }}</b></td><td>{{ $s->service->name ?? '—' }}</td><td>{{ $s->routeSummary() }}</td><td>{{ $s->recipient_name }}</td><td><span class="badge {{ $s->status === 'delivered' ? 'green' : '' }}">{{ $s->statusLabel() }}</span></td><td>{{ $s->estimated_delivery_at?->format('M j, Y') ?? '—' }}</td><td><a class="btn sm light" href="{{ route('user.shipments.show', $s) }}">View</a></td></tr>
  @empty<tr><td colspan="7">No shipments yet. <a href="{{ route('portal.ship.create') }}">Ship a package</a>.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
