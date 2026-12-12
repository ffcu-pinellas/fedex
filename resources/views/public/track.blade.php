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
    @if(\App\Models\Setting::getValue('tracking_subscriptions_enabled', '1') === '1')
    <form method="POST" action="{{ route('portal.track.subscribe') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-top:18px;border-top:1px solid #dfe0e8;padding-top:16px">
      @csrf
      <input type="hidden" name="number" value="{{ $shipment->tracking_number }}">
      <div style="flex:1;min-width:220px">
        <label class="f">Email updates for this shipment</label>
        <input type="email" name="email" required placeholder="you@example.com" value="{{ auth()->user()->email ?? '' }}">
      </div>
      <button class="btn" type="submit">Subscribe</button>
    </form>
    @endif
  </div>
  @else
  <div class="trk-notfound">
    <div class="trk-icon" aria-hidden="true">!</div>
    <h1>No results found</h1>
    <p class="lead">We couldn&rsquo;t find tracking information for <b>{{ $number }}</b>.</p>
    @if($validation && !($validation['valid'] ?? false))
    <p>{{ $validation['reason'] ?? 'Please check the number and try again.' }}</p>
    @endif
    <div class="trk-tips">
      <h3>Please check the following</h3>
      <ul>
        <li>Re-enter the tracking number exactly as shown on your receipt or door tag — most FedEx numbers are 12, 15, 20, 22 or 34 digits (or DT plus 12 digits).</li>
        <li>Remove spaces and hyphens, and check no digits are missing.</li>
        <li>If a label was just created, tracking details appear after the first scan — please try again shortly.</li>
        <li>Confirm with the sender that the shipment was tendered to FedEx.</li>
      </ul>
    </div>
    <form class="trk-form" method="GET" action="/portal/track">
      <input type="text" name="number" value="{{ $number }}" placeholder="Tracking ID" aria-label="Tracking ID">
      <button class="btn orange" type="submit">Track</button>
    </form>
    <div class="trk-actions">
      <a class="btn light" href="/portal/support">Contact Customer Support</a>
      <a class="btn light" href="tel:+18004633339">1.800.GoFedEx (463.3339)</a>
    </div>
    <p class="small" style="margin-top:16px">Need help? <a href="/portal/support">Visit our Support page</a>.</p>
  </div>
  @endif
@else
  <div class="card"><p>Enter a tracking number above (12, 15, 20, 22 or 34 digits). Results are live from our shipment system — the same record our staff scans update.</p></div>
@endif
@endsection
