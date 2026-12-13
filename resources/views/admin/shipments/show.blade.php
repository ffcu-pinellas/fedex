@extends('layouts.portal')
@section('title', 'Shipment ' . $shipment->tracking_number)
@section('content')
<h1 class="page">{{ $shipment->tracking_number }}</h1>
<p class="subtitle">{{ $shipment->service->name ?? '' }} · {{ $shipment->routeSummary() }} · <span class="badge">{{ $shipment->statusLabel() }}</span>
  <a href="/portal/track?number={{ urlencode($shipment->tracking_number) }}" target="_blank">Customer tracking view ↗</a></p>

<div class="frow">
  <div class="card">
    <h3 style="margin-top:0;color:var(--purple-dark)">From → To</h3>
    <p><b>Sender:</b> {{ $shipment->sender_name }}<br>{{ $shipment->sender_address }}<br>{{ $shipment->sender_city }}, {{ $shipment->sender_state }} {{ $shipment->sender_postal }} {{ $shipment->sender_country }}<br><span class="small">{{ $shipment->sender_email }} {{ $shipment->sender_phone }}</span></p>
    <p><b>Recipient:</b> {{ $shipment->recipient_name }}<br>{{ $shipment->recipient_address }}<br>{{ $shipment->recipient_city }}, {{ $shipment->recipient_state }} {{ $shipment->recipient_postal }} {{ $shipment->recipient_country }}<br><span class="small">{{ $shipment->recipient_email }} {{ $shipment->recipient_phone }}</span></p>
    <p class="small">Weight {{ $shipment->weight_kg }} kg · {{ $shipment->packages }} package(s) · {{ $shipment->length_cm }}×{{ $shipment->width_cm }}×{{ $shipment->height_cm }} cm<br>
    Rate: {{ $shipment->rate_amount ? '$' . number_format($shipment->rate_amount, 2) : '—' }} · Declared: {{ $shipment->declared_value ? '$' . number_format($shipment->declared_value, 2) : '—' }} · COD: {{ $shipment->cod_amount ? '$' . number_format($shipment->cod_amount, 2) : '—' }}<br>
    Est. delivery: {{ $shipment->estimated_delivery_at?->format('M j, Y') ?? '—' }} · Customer: {{ $shipment->user?->name ?? 'Guest' }} ({{ $shipment->user?->email ?? $shipment->sender_email ?? '—' }})</p>
    @if($shipment->notes)<p class="small">{{ $shipment->notes }}</p>@endif
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn sm" href="{{ route('admin.shipments.edit', $shipment) }}">Edit Shipment</a>
      <form method="POST" action="{{ route('admin.shipments.destroy', $shipment) }}" onsubmit="return confirm('Delete this shipment?')">
        @csrf @method('DELETE')<button class="btn sm danger" type="submit">Delete</button>
      </form>
    </div>
    <form method="POST" action="{{ route('admin.shipments.assign', $shipment) }}" style="margin-top:16px">
      @csrf
      <label class="f">Assign officer</label>
      <select name="officer_id">
        <option value="">— Unassigned —</option>
        @foreach($officers as $o)<option value="{{ $o->id }}" {{ $shipment->officer_id == $o->id ? 'selected' : '' }}>{{ $o->name }} ({{ ucwords(str_replace('_',' ',$o->role)) }})</option>@endforeach
      </select>
      <button class="btn sm light" style="margin-top:8px" type="submit">Assign</button>
    </form>
  </div>

  <div class="card">
    <h3 style="margin-top:0;color:var(--purple-dark)">Add Tracking Scan</h3>
    <form method="POST" action="{{ route('admin.events.store', $shipment) }}">
      @csrf
      <label class="f">Event type *</label>
      <select name="type" required>@foreach($eventTypes as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach</select>
      <label class="f">Facility / Location</label>
      <select name="location_id"><option value="">— Manual below —</option>
        @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->code }} — {{ $l->name }} ({{ $l->city }})</option>@endforeach
      </select>
      <div class="frow3">
        <div><label class="f">City</label><input type="text" name="city"></div>
        <div><label class="f">State</label><input type="text" name="state"></div>
        <div><label class="f">Facility code</label><input type="text" name="facility_code"></div>
      </div>
      <label class="f">Country</label><input type="text" name="country" value="US" maxlength="2">
      <label class="f">Event time</label><input type="datetime-local" name="event_at">
      <label class="f">Customer-visible remark</label><textarea name="remark_visible" rows="2"></textarea>
      <label class="f">Internal note (staff only)</label><textarea name="remark_internal" rows="2"></textarea>
      <button class="btn orange" style="margin-top:14px" type="submit">Post Scan</button>
    </form>
  </div>
</div>

<div class="card">
  <h3 style="margin-top:0;color:var(--purple-dark)">Tracking Timeline (customer view)</h3>
  <div class="timeline">
    @forelse($shipment->events as $e)
    <div class="ev">
      <div class="what">{{ $e->typeLabel() }}</div>
      <div class="when">{{ $e->event_at->format('M j, Y g:i A') }} · {{ $e->locationLabel() }} @if($e->scanner)· by {{ $e->scanner->name }}@endif</div>
      @if($e->remark_visible)<div>{{ $e->remark_visible }}</div>@endif
      @if($e->remark_internal)<div class="small">Internal: {{ $e->remark_internal }}</div>@endif
      <details class="editbox"><summary>Edit / delete scan</summary>
        <form method="POST" action="{{ route('admin.events.update', [$shipment, $e]) }}">
          @csrf @method('PUT')
          <label class="f">Type</label><select name="type">@foreach($eventTypes as $k => $lbl)<option value="{{ $k }}" {{ $e->type === $k ? 'selected' : '' }}>{{ $lbl }}</option>@endforeach</select>
          <div class="frow3">
            <div><label class="f">City</label><input type="text" name="city" value="{{ $e->city }}"></div>
            <div><label class="f">State</label><input type="text" name="state" value="{{ $e->state }}"></div>
            <div><label class="f">Facility</label><input type="text" name="facility_code" value="{{ $e->facility_code }}"></div>
          </div>
          <label class="f">Customer remark</label><textarea name="remark_visible" rows="2">{{ $e->remark_visible }}</textarea>
          <label class="f">Internal note</label><textarea name="remark_internal" rows="2">{{ $e->remark_internal }}</textarea>
          <label class="f">Event time</label><input type="datetime-local" name="event_at" value="{{ $e->event_at->format('Y-m-d\TH:i') }}">
          <button class="btn sm" style="margin-top:10px" type="submit">Save scan</button>
        </form>
        <form method="POST" action="{{ route('admin.events.destroy', [$shipment, $e]) }}" style="margin-top:8px" onsubmit="return confirm('Delete this scan?')">
          @csrf @method('DELETE')<button class="btn sm danger" type="submit">Delete scan</button>
        </form>
      </details>
    </div>
    @empty
    <p class="small">No scans yet.</p>
    @endforelse
  </div>
</div>
@endsection
