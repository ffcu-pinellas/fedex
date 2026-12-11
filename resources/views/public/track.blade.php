@extends('layouts.public')
@section('title', 'Track a Package | FedEx')
@section('hero')
<div class="public-hero">
  <h1>Track Your Shipment</h1>
  <form method="GET" action="/portal/track">
    <input type="text" name="number" value="{{ $number }}" placeholder="Tracking ID" aria-label="Tracking ID">
    <button class="btn orange" type="submit">Track</button>
  </form>
</div>
@endsection
@section('content')
@if($searched)
  @if($shipment)
  <div class="card">
    <h2 style="margin-top:0;color:var(--purple-dark)">{{ $shipment->tracking_number }}
      <span class="badge {{ $shipment->status === 'delivered' ? 'green' : ($shipment->status === 'exception' ? 'red' : '') }}">{{ $shipment->statusLabel() }}</span></h2>
    <p>{{ $shipment->service->name ?? '' }} · {{ $shipment->routeSummary() }}<br>
    <span class="small">Estimated delivery: {{ $shipment->estimated_delivery_at?->format('M j, Y') ?? '—' }} · Recipient: {{ $shipment->recipient_name }}</span></p>
    <div class="timeline">
      @forelse($shipment->events as $e)
      <div class="ev"><div class="what">{{ $e->typeLabel() }}</div><div class="when">{{ $e->event_at->format('M j, Y g:i A') }} · {{ $e->locationLabel() }}</div>
      @if($e->remark_visible)<div>{{ $e->remark_visible }}</div>@endif</div>
      @empty<p class="small">Label created — waiting for first scan.</p>@endforelse
    </div>
  </div>
  @else
  <div class="card">
    <h2 style="margin-top:0;color:var(--red)">Tracking number not found</h2>
    <p>We could not find <b>{{ $number }}</b>.</p>
    @if($validation && !($validation['valid'] ?? false))
    <p>{{ $validation['reason'] ?? 'Please check the number and try again.' }}</p>
    @else
    <p>Please check the number and try again. If you just created the shipment, wait a moment and retry.</p>
    @endif
    <p class="small">Tips: most FedEx tracking numbers are 12, 15, 20, 22 or 34 digits (or DT plus 12 digits on a door tag). Letters other than a DT prefix, extra spaces, or a missing digit will not match.</p>
    <p>Need help? <a href="/portal/support">Contact support</a>.</p>
  </div>
  @endif
@else
  <div class="card"><p>Enter a tracking number above (12, 15, 20, 22 or 34 digits). Results are live from our shipment system — the same record our staff scans update.</p></div>
@endif
@endsection
