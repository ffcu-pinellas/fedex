@extends('layouts.portal')
@section('title', 'Shipment ' . $shipment->tracking_number)
@section('content')
<h1 class="page">{{ $shipment->tracking_number }}</h1>
<p class="subtitle">{{ $shipment->service->name ?? '' }} · {{ $shipment->routeSummary() }} · <span class="badge {{ $shipment->status === 'delivered' ? 'green' : '' }}">{{ $shipment->statusLabel() }}</span></p>

@if($shipment->isGuest())
<div class="flash-err">Guest shipment — manage delivery preferences below; track any time with this number.</div>
@endif

<div class="card">
  <p><b>Status:</b> {{ $shipment->statusLabel() }}<br>
  <b>Estimated delivery:</b> {{ $shipment->estimated_delivery_at?->format('M j, Y') ?? '—' }}<br>
  <b>Recipient:</b> {{ $shipment->recipient_name }}, {{ $shipment->recipient_address }}, {{ $shipment->recipient_city }}<br>
  @if((float) $shipment->cod_amount > 0)<b>COD due on delivery:</b> ${{ number_format($shipment->cod_amount, 2) }}<br>@endif
  @if($shipment->status === 'on_hold' && $shipment->holdLocation)<b>Held at:</b> {{ $shipment->holdLocation->name }}, {{ $shipment->holdLocation->city }}<br>@endif
  <b>Handling officer:</b> {{ $shipment->officer->name ?? 'Being assigned' }}</p>
  <div class="timeline">
    @forelse($shipment->events as $e)
    <div class="ev"><div class="what">{{ $e->typeLabel() }}</div><div class="when">{{ $e->event_at->format('M j, Y g:i A') }} · {{ $e->locationLabel() }}</div>
    @if($e->remark_visible)<div>{{ $e->remark_visible }}</div>@endif</div>
    @empty<p class="small">No scans yet — label has been created.</p>@endforelse
  </div>
</div>

@if($shipment->pod_photo_path || $shipment->pod_signature_path)
<div class="card">
  <h2 style="margin-top:0">Proof of delivery</h2>
  <p class="small">Captured {{ optional($shipment->pod_at)->format('M j, Y g:i A') }} by {{ $shipment->podBy?->name ?? 'our team' }}.</p>
  @if($shipment->pod_photo_path)
    <p><span class="small">Delivery photo on file (officer-visible).</span></p>
  @endif
  @if($shipment->pod_signature_path)
    <p><span class="small">Signature on file.</span></p>
  @endif
</div>
@endif

<div class="card">
  <h2 style="margin-top:0">Delivery preferences</h2>
  <form method="POST" action="{{ route('user.shipments.delivery', $shipment) }}">
    @csrf
    <label class="f">Delivery instructions</label>
    <textarea name="delivery_instructions" rows="2">{{ old('delivery_instructions', $shipment->delivery_instructions) }}</textarea>
    <label class="f"><input type="checkbox" name="remote_sign" value="1" {{ $shipment->remote_sign ? 'checked' : '' }}> Allow remote signature release (no signature needed)</label>
    <button class="btn sm" style="margin-top:10px">Save for this shipment</button>
  </form>

  @unless(in_array($shipment->status, ['delivered', 'cancelled', 'returned']))
  <form method="POST" action="{{ route('user.shipments.hold', $shipment) }}" style="margin-top:18px;border-top:1px solid #dfe0e8;padding-top:14px">
    @csrf
    <label class="f">Hold at a FedEx location (pickup)</label>
    <select name="location_id" required>
      <option value="">— choose a location —</option>
      @foreach(\App\Models\Location::where('is_active', true)->orderBy('name')->get() as $loc)
      <option value="{{ $loc->id }}" {{ $shipment->hold_location_id === $loc->id ? 'selected' : '' }}>{{ $loc->name }} — {{ $loc->city }}, {{ $loc->state }}</option>
      @endforeach
    </select>
    <button class="btn light sm" style="margin-top:10px" onclick="return confirm('Place this shipment on hold at the selected location?')">Place hold</button>
  </form>
  @endunless

  <form method="POST" action="{{ route('user.templates.store-from', $shipment) }}" style="margin-top:18px;border-top:1px solid #dfe0e8;padding-top:14px;display:flex;gap:10px;align-items:end;flex-wrap:wrap">
    @csrf
    <div style="flex:1;min-width:200px">
      <label class="f">Save as template / ship again</label>
      <input type="text" name="name" required placeholder="Template name">
    </div>
    <button class="btn light sm">Save template</button>
    <a class="btn light sm" href="{{ route('portal.ship.create', ['from' => $shipment->id]) }}">Ship again</a>
  </form>
</div>
@endsection
