@extends('layouts.portal')
@section('title', 'Shipment ' . $shipment->tracking_number)
@section('content')
<div class="page-head">
  <div>
    <a class="small" href="{{ route('user.shipments.index') }}">← {{ __('fedex.my_shipments') }}</a>
    <h1 class="page" style="margin-top:6px">{{ $shipment->tracking_number }}</h1>
    <p class="subtitle" style="margin-bottom:0">
      {{ $shipment->service->name ?? '' }} · {{ $shipment->routeSummary() }} ·
      <span class="badge {{ $shipment->statusColor() }}">{{ $shipment->statusLabel() }}</span>
    </p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="/portal/track?number={{ rawurlencode($shipment->tracking_number) }}">{{ __('fedex.track_package') }}</a>
    <a class="btn light sm" href="{{ route('portal.shipments.label', $shipment) }}">{{ __('fedex.print_label') }}</a>
    <a class="btn light sm" href="{{ route('portal.shipments.receipt', $shipment) }}">{{ __('fedex.receipt') }}</a>
    <a class="btn light sm" href="{{ route('portal.claims.create', ['number' => $shipment->tracking_number]) }}">{{ __('fedex.file_new_claim') }}</a>
  </div>
</div>

@if($shipment->isGuest())
  <div class="flash-info" role="status">{{ __('fedex.guest_shipment_note') }}</div>
@endif

<div class="frow" style="align-items:start">
  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.tracking_history') }}</h2>
    <div class="timeline">
      @forelse($shipment->events->sortByDesc('event_at') as $e)
        <div class="ev">
          <div class="what">{{ $e->typeLabel() }}</div>
          <div class="when">{{ $e->event_at->format('M j, Y g:i A') }} · {{ $e->locationLabel() }}</div>
          @if($e->remark_visible)<div class="where">{{ $e->remark_visible }}</div>@endif
        </div>
      @empty
        <p class="small">{{ __('fedex.no_scans') }}</p>
      @endforelse
    </div>
  </div>

  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.shipment_details') }}</h2>
    <dl class="kv">
      <div><dt>{{ __('fedex.status') }}</dt><dd><span class="badge {{ $shipment->statusColor() }}">{{ $shipment->statusLabel() }}</span></dd></div>
      <div><dt>{{ __('fedex.est_delivery') }}</dt><dd>{{ $shipment->estimated_delivery_at?->format('M j, Y') ?? '—' }}</dd></div>
      <div><dt>{{ __('fedex.recipient') }}</dt><dd>{{ $shipment->recipient_name }}<br>{{ $shipment->recipient_address }}<br>{{ $shipment->recipient_city }}, {{ $shipment->recipient_state }} {{ $shipment->recipient_postal }}</dd></div>
      <div><dt>{{ __('fedex.sender') }}</dt><dd>{{ $shipment->sender_name }}<br>{{ $shipment->sender_city }}, {{ $shipment->sender_state }}</dd></div>
      @if((float) $shipment->weight_kg > 0)
      <div><dt>{{ __('fedex.weight') }}</dt><dd>{{ $shipment->weight_kg }} kg · {{ $shipment->packages }} {{ __('fedex.packages') }}</dd></div>
      @endif
      @if((float) $shipment->cod_amount > 0)
      <div><dt>{{ __('fedex.cod') }}</dt><dd>${{ number_format($shipment->cod_amount, 2) }}</dd></div>
      @endif
      @if($shipment->status === 'on_hold' && $shipment->holdLocation)
      <div><dt>{{ __('fedex.held_at') }}</dt><dd>{{ $shipment->holdLocation->name }}, {{ $shipment->holdLocation->city }}</dd></div>
      @endif
      <div><dt>{{ __('fedex.officer') }}</dt><dd>{{ $shipment->officer->name ?? __('fedex.being_assigned') }}</dd></div>
    </dl>
  </div>
</div>

@if($shipment->pod_photo_path || $shipment->pod_signature_path)
<div class="card">
  <h2 style="margin-top:0">{{ __('fedex.proof_of_delivery') }}</h2>
  <p class="small">{{ __('fedex.pod_captured') }} {{ optional($shipment->pod_at)->format('M j, Y g:i A') }} {{ __('fedex.by') }} {{ $shipment->podBy?->name ?? __('fedex.our_team') }}.</p>
  <div class="btn-group">
    @if($shipment->pod_photo_path)<span class="badge green">{{ __('fedex.photo_on_file') }}</span>@endif
    @if($shipment->pod_signature_path)<span class="badge green">{{ __('fedex.signature_on_file') }}</span>@endif
  </div>
</div>
@endif

<div class="card">
  <h2 style="margin-top:0">{{ __('fedex.delivery_preferences') }}</h2>
  <form method="POST" action="{{ route('user.shipments.delivery', $shipment) }}">
    @csrf
    <label class="f" for="ship-delivery-instructions">{{ __('fedex.delivery_instructions') }}</label>
    <textarea id="ship-delivery-instructions" name="delivery_instructions" rows="2">{{ old('delivery_instructions', $shipment->delivery_instructions) }}</textarea>
    <label class="f" for="ship-remote-sign" style="display:flex;align-items:center;gap:9px;margin-top:14px;font-weight:500">
      <input id="ship-remote-sign" type="checkbox" name="remote_sign" value="1" {{ $shipment->remote_sign ? 'checked' : '' }}>
      <span>{{ __('fedex.remote_sign_shipment') }}</span>
    </label>
    <button class="btn sm" style="margin-top:12px" type="submit">{{ __('fedex.save_for_shipment') }}</button>
  </form>

  @unless(in_array($shipment->status, ['delivered', 'cancelled', 'returned']))
  <hr>
  <form method="POST" action="{{ route('user.shipments.hold', $shipment) }}" data-confirm="Place this shipment on hold at the selected location?">
    @csrf
    <label class="f" for="hold-location">{{ __('fedex.hold_at_location') }}</label>
    <select id="hold-location" name="location_id" required>
      <option value="">{{ __('fedex.choose_location') }}</option>
      @foreach(\App\Models\Location::where('is_active', true)->orderBy('name')->get() as $loc)
        <option value="{{ $loc->id }}" {{ $shipment->hold_location_id === $loc->id ? 'selected' : '' }}>{{ $loc->name }} — {{ $loc->city }}, {{ $loc->state }}</option>
      @endforeach
    </select>
    <button class="btn light sm" style="margin-top:12px" type="submit">{{ __('fedex.place_hold') }}</button>
  </form>
  @endunless
</div>

<div class="card">
  <h2 style="margin-top:0">{{ __('fedex.ship_again') }}</h2>
  <div class="frow" style="align-items:end">
    <form method="POST" action="{{ route('user.templates.store-from', $shipment) }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;grid-column:1/-1">
      @csrf
      <div style="flex:1;min-width:220px">
        <label class="f" for="template-name">{{ __('fedex.save_as_template') }}</label>
        <input id="template-name" type="text" name="name" required placeholder="{{ __('fedex.template_name_placeholder') }}">
      </div>
      <button class="btn light sm" type="submit">{{ __('fedex.save_template') }}</button>
      <a class="btn light sm" href="{{ route('portal.ship.create', ['from' => $shipment->id]) }}">{{ __('fedex.ship_again') }}</a>
    </form>
  </div>
</div>
@endsection
