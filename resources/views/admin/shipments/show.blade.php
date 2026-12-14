@extends('layouts.portal')
@section('title', 'Shipment ' . $shipment->tracking_number)
@section('content')
<h1 class="page">{{ $shipment->tracking_number }}</h1>
<p class="subtitle">{{ $shipment->service->name ?? '' }} · {{ $shipment->routeSummary() }} · <span class="badge">{{ $shipment->statusLabel() }}</span>
  <a href="/portal/track?number={{ urlencode($shipment->tracking_number) }}" target="_blank">{{ __('ui.common.shared.customer_tracking_view') }}</a></p>

<div class="frow">
  <div class="card">
    <h3 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.admin.shipments.from_to') }}</h3>
    <p><b>{{ __('ui.common.shared.sender') }}</b> {{ $shipment->sender_name }}<br>{{ $shipment->sender_address }}<br>{{ $shipment->sender_city }}, {{ $shipment->sender_state }} {{ $shipment->sender_postal }} {{ $shipment->sender_country }}<br><span class="small">{{ $shipment->sender_email }} {{ $shipment->sender_phone }}</span></p>
    <p><b>{{ __('ui.common.shared.recipient') }}</b> {{ $shipment->recipient_name }}<br>{{ $shipment->recipient_address }}<br>{{ $shipment->recipient_city }}, {{ $shipment->recipient_state }} {{ $shipment->recipient_postal }} {{ $shipment->recipient_country }}<br><span class="small">{{ $shipment->recipient_email }} {{ $shipment->recipient_phone }}</span></p>
    <p class="small">Weight {{ $shipment->weight_kg }} kg · {{ $shipment->packages }} package(s) · {{ $shipment->length_cm }}×{{ $shipment->width_cm }}×{{ $shipment->height_cm }} cm<br>
    Rate: {{ $shipment->rate_amount ? '$' . number_format($shipment->rate_amount, 2) : '—' }} · Declared: {{ $shipment->declared_value ? '$' . number_format($shipment->declared_value, 2) : '—' }} · COD: {{ $shipment->cod_amount ? '$' . number_format($shipment->cod_amount, 2) : '—' }}<br>
    Est. delivery: {{ $shipment->estimated_delivery_at?->format('M j, Y') ?? '—' }} · Customer: {{ $shipment->user?->name ?? 'Guest' }} ({{ $shipment->user?->email ?? $shipment->sender_email ?? '—' }})</p>
    @if($shipment->notes)<p class="small">{{ $shipment->notes }}</p>@endif
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn sm" href="{{ route('admin.shipments.edit', $shipment) }}">{{ __('ui.admin.shipments.edit_shipment') }}</a>
      <form method="POST" action="{{ route('admin.shipments.destroy', $shipment) }}" onsubmit="return confirm('{{ __('ui.admin.shipments.delete_this_shipment') }}')">
        @csrf @method('DELETE')<button class="btn sm danger" type="submit">{{ __('ui.common.actions.delete') }}</button>
      </form>
    </div>
    <form method="POST" action="{{ route('admin.shipments.assign', $shipment) }}" style="margin-top:16px">
      @csrf
      <label class="f">{{ __('ui.admin.shipments.assign_officer') }}</label>
      <select name="officer_id">
        <option value="">— {{ __('ui.common.fields.unassigned') }}</option>
        @foreach($officers as $o)<option value="{{ $o->id }}" {{ $shipment->officer_id == $o->id ? 'selected' : '' }}>{{ $o->name }} ({{ ucwords(str_replace('_',' ',$o->role)) }})</option>@endforeach
      </select>
      <button class="btn sm light" style="margin-top:8px" type="submit">{{ __('ui.common.actions.assign') }}</button>
    </form>
  </div>

  <div class="card">
    <h3 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.admin.shipments.add_tracking_scan') }}</h3>
    <form method="POST" action="{{ route('admin.events.store', $shipment) }}">
      @csrf
      <label class="f">{{ __('ui.common.fields.event_type') }}</label>
      <select name="type" required>@foreach($eventTypes as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach</select>
      <label class="f">{{ __('ui.admin.shipments.facility_location') }}</label>
      <select name="location_id"><option value="">— {{ __('ui.common.shared.manual_below') }}</option>
        @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->code }} — {{ $l->name }} ({{ $l->city }})</option>@endforeach
      </select>
      <div class="frow3">
        <div><label class="f">{{ __('ui.common.fields.city_2') }}</label><input type="text" name="city"></div>
        <div><label class="f">{{ __('ui.common.fields.state') }}</label><input type="text" name="state"></div>
        <div><label class="f">{{ __('ui.common.shared.facility_code') }}</label><input type="text" name="facility_code"></div>
      </div>
      <label class="f">{{ __('ui.common.fields.country') }}</label><input type="text" name="country" value="US" maxlength="2">
      <label class="f">{{ __('ui.common.shared.event_time') }}</label><input type="datetime-local" name="event_at">
      <label class="f">{{ __('ui.common.shared.customer_visible_remark') }}</label><textarea name="remark_visible" rows="2"></textarea>
      <label class="f">{{ __('ui.admin.shipments.internal_note_staff_only') }}</label><textarea name="remark_internal" rows="2"></textarea>
      <button class="btn orange" style="margin-top:14px" type="submit">{{ __('ui.common.shared.post_scan') }}</button>
    </form>
  </div>
</div>

<div class="card">
  <h3 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.admin.shipments.tracking_timeline_customer_view') }}</h3>
  <div class="timeline">
    @forelse($shipment->events as $e)
    <div class="ev">
      <div class="what">{{ $e->typeLabel() }}</div>
      <div class="when">{{ $e->event_at->format('M j, Y g:i A') }} · {{ $e->locationLabel() }} @if($e->scanner)· by {{ $e->scanner->name }}@endif</div>
      @if($e->remark_visible)<div>{{ $e->remark_visible }}</div>@endif
      @if($e->remark_internal)<div class="small">{{ __('ui.common.shared.internal') }} {{ $e->remark_internal }}</div>@endif
      <details class="editbox"><summary>{{ __('ui.admin.shipments.edit_delete_scan') }}</summary>
        <form method="POST" action="{{ route('admin.events.update', [$shipment, $e]) }}">
          @csrf @method('PUT')
          <label class="f">Type</label><select name="type">@foreach($eventTypes as $k => $lbl)<option value="{{ $k }}" {{ $e->type === $k ? 'selected' : '' }}>{{ $lbl }}</option>@endforeach</select>
          <div class="frow3">
            <div><label class="f">{{ __('ui.common.fields.city_2') }}</label><input type="text" name="city" value="{{ $e->city }}"></div>
            <div><label class="f">{{ __('ui.common.fields.state') }}</label><input type="text" name="state" value="{{ $e->state }}"></div>
            <div><label class="f">{{ __('ui.common.shared.facility') }}</label><input type="text" name="facility_code" value="{{ $e->facility_code }}"></div>
          </div>
          <label class="f">{{ __('ui.admin.shipments.customer_remark') }}</label><textarea name="remark_visible" rows="2">{{ $e->remark_visible }}</textarea>
          <label class="f">{{ __('ui.common.shared.internal_note') }}</label><textarea name="remark_internal" rows="2">{{ $e->remark_internal }}</textarea>
          <label class="f">{{ __('ui.common.shared.event_time') }}</label><input type="datetime-local" name="event_at" value="{{ $e->event_at->format('Y-m-d\TH:i') }}">
          <button class="btn sm" style="margin-top:10px" type="submit">{{ __('ui.common.actions.save_scan') }}</button>
        </form>
        <form method="POST" action="{{ route('admin.events.destroy', [$shipment, $e]) }}" style="margin-top:8px" onsubmit="return confirm('{{ __('ui.admin.shipments.delete_this_scan') }}')">
          @csrf @method('DELETE')<button class="btn sm danger" type="submit">{{ __('ui.admin.shipments.delete_scan') }}</button>
        </form>
      </details>
    </div>
    @empty
    <p class="small">{{ __('ui.common.shared.no_scans_yet') }}</p>
    @endforelse
  </div>
</div>
@endsection
