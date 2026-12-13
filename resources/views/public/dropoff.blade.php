@extends('layouts.public')
@section('title', 'Drop Off Packages | FedEx')
@section('content')
<div style="max-width:1000px;margin:0 auto;padding:10px 16px 24px;font-family:FedExSans,Arial,sans-serif">
  <div style="font-size:13px;color:#58595b;margin:6px 0 14px"><a href="/" style="color:#007ab7">FedEx Home</a> › Drop Off a Package</div>
  <h1 style="font-size:30px;font-weight:500;margin:0 0 8px">Drop Off Packages</h1>
  <p style="color:#58595b;max-width:700px">Pack your shipment, attach the label securely, and drop it at any FedEx location below. Keep your receipt until delivery is confirmed.</p>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin:22px 0">
    <div class="card"><b style="color:#ff6200">1.</b> <b>Pack it</b><p class="small">Use a sturdy box, cushion contents, and seal all edges with tape.</p></div>
    <div class="card"><b style="color:#ff6200">2.</b> <b>Label it</b><p class="small">Create your shipment online and print the label, or ask the counter to print it for you.</p></div>
    <div class="card"><b style="color:#ff6200">3.</b> <b>Drop it off</b><p class="small">Bring pre-labeled packages to any location below before the daily cutoff.</p></div>
    <div class="card"><b style="color:#ff6200">4.</b> <b>Track it</b><p class="small">Your tracking starts with the first scan. <a href="/portal/track" style="color:#007ab7">Track a package</a></p></div>
  </div>

  <form method="GET" action="/en-us/shipping/drop-off-package.html" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;max-width:640px">
    @csrf
    <div style="flex:1;min-width:240px"><label class="f">Search by city, state or ZIP</label><input type="text" name="q" value="{{ $q }}" placeholder="e.g. Memphis or 38118"></div>
    <button class="btn orange" type="submit">Find locations</button>
  </form>

  <h2 style="font-size:21px;font-weight:600;margin:26px 0 12px">FedEx locations ({{ $locations->count() }})</h2>
  @forelse($locations as $loc)
    <div style="border:1px solid #dfe0e8;border-radius:4px;background:#fff;padding:16px 20px;margin-bottom:12px">
      <b style="font-size:17px">{{ $loc->name }}</b> <span class="badge">{{ $loc->code }}</span>
      <div style="color:#58595b;margin-top:4px">{{ $loc->address }}<br>{{ $loc->city }}, {{ $loc->state }} {{ $loc->postal_code }} {{ $loc->country }}</div>
      @if($loc->phone)<div class="small" style="margin-top:4px">{{ $loc->phone }}</div>@endif
      @if($loc->hours)<div class="small" style="margin-top:2px">{{ $loc->hours }}</div>@endif
    </div>
  @empty
    <p>No locations match &ldquo;{{ $q }}&rdquo;. Try a nearby city or ZIP code.</p>
  @endforelse
  <p style="margin-top:18px"><a href="/portal/locations" style="color:#007ab7">See all locations &amp; hold-at-location options</a></p>
</div>
@endsection
