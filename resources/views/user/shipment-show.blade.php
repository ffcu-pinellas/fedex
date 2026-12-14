@extends('layouts.portal')
@section('title', 'Shipment ' . $shipment->tracking_number)
@section('content')
@php
    $hasPod = (bool) ($shipment->pod_photo_path || $shipment->pod_signature_path);
    $closedForChanges = in_array($shipment->status, ['delivered', 'cancelled', 'returned'], true);
    $locations = $locations ?? \App\Models\Location::where('is_active', true)->orderBy('name')->get();
@endphp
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
    <a class="btn orange sm" href="#delivery-change">{{ __('fedex.request_delivery_change') }}</a>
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
    <h2>{{ __('fedex.tracking_history') }}</h2>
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
    <h2>{{ __('fedex.shipment_details') }}</h2>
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

{{-- Proof of delivery (recommendation 2.3): thumbnails + authenticated view/download --}}
<div class="card" id="pod">
  <div class="card-title">
    <h2>{{ __('fedex.proof_of_delivery') }}</h2>
    @if($hasPod)
      <span class="badge green">{{ $shipment->pod_at?->format('M j, Y g:i A') ?? __('fedex.pod_captured') }}</span>
    @endif
  </div>
  @if($hasPod)
    <p class="small" style="margin-top:0">
      {{ __('fedex.pod_ready_hint') }}
      {{ __('fedex.pod_captured') }} {{ optional($shipment->pod_at)->format('M j, Y g:i A') }} {{ __('fedex.by') }} {{ $shipment->podBy?->name ?? __('fedex.our_team') }}.
    </p>
    <div class="pod-grid">
      @if($shipment->pod_photo_path)
        <figure class="pod-item">
          <a href="{{ route('user.shipments.pod', [$shipment, 'photo']) }}" target="_blank" rel="noopener" title="{{ __('fedex.pod_view_photo') }}">
            <img class="pod-thumb" src="{{ route('user.shipments.pod', [$shipment, 'photo']) }}" alt="{{ __('fedex.pod_photo_alt', ['tracking' => $shipment->tracking_number]) }}" loading="lazy">
          </a>
          <figcaption>
            <b>{{ __('fedex.pod_photo') }}</b>
            <div class="btn-group" style="margin-top:8px">
              <a class="btn sm light" href="{{ route('user.shipments.pod', [$shipment, 'photo']) }}" target="_blank" rel="noopener">{{ __('fedex.pod_view_photo') }}</a>
              <a class="btn sm light" href="{{ route('user.shipments.pod', ['shipment' => $shipment, 'kind' => 'photo', 'download' => 1]) }}">{{ __('fedex.pod_download_photo') }}</a>
            </div>
          </figcaption>
        </figure>
      @endif
      @if($shipment->pod_signature_path)
        <figure class="pod-item">
          <a href="{{ route('user.shipments.pod', [$shipment, 'signature']) }}" target="_blank" rel="noopener" title="{{ __('fedex.pod_view_signature') }}">
            <img class="pod-thumb pod-thumb-signature" src="{{ route('user.shipments.pod', [$shipment, 'signature']) }}" alt="{{ __('fedex.pod_signature_alt', ['tracking' => $shipment->tracking_number]) }}" loading="lazy">
          </a>
          <figcaption>
            <b>{{ __('fedex.pod_signature') }}</b>
            <div class="btn-group" style="margin-top:8px">
              <a class="btn sm light" href="{{ route('user.shipments.pod', [$shipment, 'signature']) }}" target="_blank" rel="noopener">{{ __('fedex.pod_view_signature') }}</a>
              <a class="btn sm light" href="{{ route('user.shipments.pod', ['shipment' => $shipment, 'kind' => 'signature', 'download' => 1]) }}">{{ __('fedex.pod_download_signature') }}</a>
            </div>
          </figcaption>
        </figure>
      @endif
    </div>
    <div class="notice info" style="margin:16px 0 0">
      <p class="small" style="margin:0 0 10px">{{ __('fedex.pod_dispute_hint') }}</p>
      <a class="btn sm light" href="{{ route('portal.claims.create', ['number' => $shipment->tracking_number]) }}">{{ __('fedex.pod_dispute') }}</a>
    </div>
  @elseif($shipment->status === 'delivered')
    <div class="empty-state" style="padding:22px 12px">
      <p class="small" style="margin:0">{{ __('fedex.pod_pending') }}</p>
    </div>
  @else
    <p class="small" style="margin:0">{{ __('fedex.pod_pending') }}</p>
  @endif
</div>

{{-- Delivery change (recommendations 2.2 partial): instructions + remote signature + hold + reschedule note --}}
<div class="card" id="delivery-change">
  <div class="card-title">
    <h2>{{ __('fedex.delivery_change_title') }}</h2>
    <span class="badge {{ $closedForChanges ? 'grey' : 'blue' }}">{{ $shipment->statusLabel() }}</span>
  </div>
  <p class="small" style="margin-top:0">{{ __('fedex.delivery_change_intro') }}</p>

  @if($closedForChanges)
    <div class="notice warn" style="margin-bottom:0">
      {{ __('fedex.delivery_change_closed', ['status' => strtolower($shipment->statusLabel())]) }}
    </div>
  @else
    <form method="POST" action="{{ route('user.shipments.delivery', $shipment) }}">
      @csrf
      <label class="f" for="ship-delivery-instructions">{{ __('fedex.delivery_change_instructions') }}</label>
      <textarea id="ship-delivery-instructions" name="delivery_instructions" rows="3" maxlength="1000" placeholder="{{ __('fedex.instructions_placeholder') }}">{{ old('delivery_instructions', $shipment->delivery_instructions) }}</textarea>
      <p class="field-note">{{ __('fedex.delivery_change_instructions_help') }}</p>

      <label class="check-row" for="ship-remote-sign" style="margin-top:14px">
        <input id="ship-remote-sign" type="checkbox" name="remote_sign" value="1" {{ old('remote_sign', $shipment->remote_sign) ? 'checked' : '' }}>
        <span>{{ __('fedex.delivery_change_signature') }}</span>
      </label>
      <p class="field-note" style="margin-left:27px">{{ __('fedex.delivery_change_signature_help') }}</p>

      <div class="btn-group" style="margin-top:14px">
        <button class="btn orange sm" type="submit">{{ __('fedex.save_for_shipment') }}</button>
      </div>
    </form>

    <hr>

    <h3 class="section-title" style="margin-top:0">{{ __('fedex.delivery_change_hold') }}</h3>
    <form method="POST" action="{{ route('user.shipments.hold', $shipment) }}" data-confirm="{{ __('fedex.hold_confirm') }}">
      @csrf
      <label class="f" for="hold-location">{{ __('fedex.hold_at_location') }}</label>
      <select id="hold-location" name="location_id" required>
        <option value="">{{ __('fedex.choose_location') }}</option>
        @foreach($locations as $loc)
          <option value="{{ $loc->id }}" {{ $shipment->hold_location_id === $loc->id ? 'selected' : '' }}>{{ $loc->name }} — {{ $loc->city }}, {{ $loc->state }}</option>
        @endforeach
      </select>
      <p class="field-note">{{ __('fedex.delivery_change_hold_note') }}</p>
      <div class="btn-group" style="margin-top:12px">
        <button class="btn light sm" type="submit">{{ __('fedex.place_hold') }}</button>
      </div>
    </form>

    <div class="notice info" style="margin:18px 0 0">
      <p class="small" style="margin:0 0 10px">{{ __('fedex.delivery_change_reschedule') }}</p>
      <a class="btn sm light" href="{{ route('portal.support.page') }}">{{ __('fedex.delivery_change_reschedule_cta') }}</a>
    </div>
  @endif
</div>

<div class="card">
  <h2>{{ __('fedex.ship_again') }}</h2>
  <form method="POST" action="{{ route('user.templates.store-from', $shipment) }}">
    @csrf
    <div class="frow" style="align-items:end">
      <div>
        <label class="f" for="template-name">{{ __('fedex.save_as_template') }}</label>
        <input id="template-name" type="text" name="name" required maxlength="120" placeholder="{{ __('fedex.template_name_placeholder') }}">
      </div>
      <div class="btn-group">
        <button class="btn light sm" type="submit">{{ __('fedex.save_template') }}</button>
        <a class="btn light sm" href="{{ route('portal.ship.create', ['from' => $shipment->id]) }}">{{ __('fedex.ship_again') }}</a>
      </div>
    </div>
  </form>
</div>
@endsection
