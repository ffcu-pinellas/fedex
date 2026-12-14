@extends('layouts.portal')
@section('title', 'Shipment ' . $shipment->tracking_number)
@section('content')
<h1 class="page">{{ $shipment->tracking_number }}</h1>
<p class="subtitle">{{ $shipment->service->name ?? '' }} · {{ $shipment->routeSummary() }} · <span class="badge">{{ $shipment->statusLabel() }}</span> · {{ __('ui.common.shared.customer') }} {{ $shipment->user?->name ?? 'Guest' }}</p>

<div class="frow">
  <div class="card">
    <h3 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.staff.officer.shipment_details') }}</h3>
    <p><b>{{ __('ui.common.shared.sender') }}</b> {{ $shipment->sender_name }}, {{ $shipment->sender_city }}<br>
    <b>{{ __('ui.common.shared.recipient') }}</b> {{ $shipment->recipient_name }}, {{ $shipment->recipient_address }}, {{ $shipment->recipient_city }}, {{ $shipment->recipient_state }} {{ $shipment->recipient_postal }}<br>
    <span class="small">{{ $shipment->recipient_phone }} {{ $shipment->recipient_email }}</span></p>
    <p class="small">Weight {{ $shipment->weight_kg }} kg · {{ $shipment->packages }} pkg · Declared {{ $shipment->declared_value ? '$' . number_format($shipment->declared_value,2) : '—' }} · COD {{ $shipment->cod_amount ? '$' . number_format($shipment->cod_amount,2) : '—' }} · Rate {{ $shipment->rate_amount ? '$' . number_format($shipment->rate_amount,2) : '—' }}</p>
    @if($shipment->notes)<p class="small">{{ $shipment->notes }}</p>@endif
    <a class="btn sm light" href="/portal/track?number={{ urlencode($shipment->tracking_number) }}" target="_blank">{{ __('ui.common.shared.customer_tracking_view') }}</a>
  </div>

  <div class="card">
    <h3 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.staff.officer.post_a_scan') }}</h3>
    <form method="POST" action="{{ route('officer.events.store', $shipment) }}">
      @csrf
      <label class="f">{{ __('ui.common.fields.event_type') }}</label>
      <select name="type" required>@foreach($eventTypes as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach</select>
      <label class="f">{{ __('ui.common.shared.facility') }}</label>
      <select name="location_id"><option value="">— {{ __('ui.common.shared.manual_below') }}</option>@foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->code }} — {{ $l->name }} ({{ $l->city }})</option>@endforeach</select>
      <div class="frow3">
        <div><label class="f">{{ __('ui.common.fields.city_2') }}</label><input type="text" name="city"></div>
        <div><label class="f">{{ __('ui.common.fields.state') }}</label><input type="text" name="state"></div>
        <div><label class="f">{{ __('ui.common.shared.facility_code') }}</label><input type="text" name="facility_code"></div>
      </div>
      <label class="f">{{ __('ui.common.fields.country') }}</label><input type="text" name="country" value="US" maxlength="2">
      <label class="f">{{ __('ui.common.shared.event_time') }}</label><input type="datetime-local" name="event_at">
      <label class="f">{{ __('ui.common.shared.customer_visible_remark') }}</label><textarea name="remark_visible" rows="2"></textarea>
      <label class="f">{{ __('ui.common.shared.internal_note') }}</label><textarea name="remark_internal" rows="2"></textarea>
      <button class="btn orange" style="margin-top:14px" type="submit">{{ __('ui.common.shared.post_scan') }}</button>
    </form>
  </div>
</div>

<div class="card">
  <h3 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.staff.officer.timeline') }}</h3>
  <div class="timeline">
    @forelse($shipment->events as $e)
    <div class="ev"><div class="what">{{ $e->typeLabel() }}</div><div class="when">{{ $e->event_at->format('M j, Y g:i A') }} · {{ $e->locationLabel() }}</div>
    @if($e->remark_visible)<div>{{ $e->remark_visible }}</div>@endif
    @if($e->remark_internal)<div class="small">{{ __('ui.common.shared.internal') }} {{ $e->remark_internal }}</div>@endif</div>
    @empty<p class="small">{{ __('ui.common.shared.no_scans_yet') }}</p>@endforelse
  </div>
</div>
@endsection
