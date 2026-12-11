@extends('layouts.portal')
@section('title', 'Shipment ' . $shipment->tracking_number)
@section('content')
<h1 class="page">{{ $shipment->tracking_number }}</h1>
<p class="subtitle">{{ $shipment->service->name ?? '' }} · {{ $shipment->routeSummary() }} · <span class="badge {{ $shipment->status === 'delivered' ? 'green' : '' }}">{{ $shipment->statusLabel() }}</span></p>
<div class="card">
  <p><b>Status:</b> {{ $shipment->statusLabel() }}<br>
  <b>Estimated delivery:</b> {{ $shipment->estimated_delivery_at?->format('M j, Y') ?? '—' }}<br>
  <b>Recipient:</b> {{ $shipment->recipient_name }}, {{ $shipment->recipient_address }}, {{ $shipment->recipient_city }}<br>
  <b>Handling officer:</b> {{ $shipment->officer->name ?? 'Being assigned' }}</p>
  <div class="timeline">
    @forelse($shipment->events as $e)
    <div class="ev"><div class="what">{{ $e->typeLabel() }}</div><div class="when">{{ $e->event_at->format('M j, Y g:i A') }} · {{ $e->locationLabel() }}</div>
    @if($e->remark_visible)<div>{{ $e->remark_visible }}</div>@endif</div>
    @empty<p class="small">No scans yet — label has been created.</p>@endforelse
  </div>
</div>
@endsection
