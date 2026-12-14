@extends('layouts.portal')
@section('title', 'Shipment ' . $shipment->tracking_number)
@push('styles')
<link rel="stylesheet" href="/portal-assets/delivery.css?v=20261214a">
@endpush
@section('content')
@php
  $podSigner = $shipment->podSignerName();
  $hasPodFiles = (bool) ($shipment->pod_photo_path || $shipment->pod_signature_path);
  $hasPodAny = $hasPodFiles || $podSigner || $shipment->pod_location || $shipment->pod_at || $shipment->delivered_at;
  $dcSvc = app(\App\Services\DeliveryChangeService::class);
  $dcRequests = \App\Models\DeliveryChangeRequest::with(['user', 'location'])->where('shipment_id', $shipment->id)->orderByDesc('id')->get();
  $pendingDc = $dcRequests->filter(fn ($r) => $r->status === 'pending')->count();
@endphp
<div class="page-head">
  <div>
    <a class="small" href="{{ route('admin.shipments.index') }}">← {{ __('ui.common.nav.shipments') }}</a>
    <h1 class="page" style="margin-top:6px">{{ $shipment->tracking_number }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ $shipment->service->name ?? '' }} · {{ $shipment->routeSummary() }} · <span class="badge {{ $shipment->statusColor() }}">{{ $shipment->statusLabel() }}</span></p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="/portal/track?number={{ urlencode($shipment->tracking_number) }}" target="_blank" rel="noopener">{{ __('ui.common.shared.customer_tracking_view') }}</a>
    <a class="btn light sm" href="{{ route('admin.shipments.edit', $shipment) }}">{{ __('ui.admin.shipments.edit_shipment') }}</a>
  </div>
</div>

<div class="card" id="documents" style="border:2px solid var(--purple-dark)">
  <h3 style="margin-top:0;color:var(--purple-dark)">Documents</h3>
  <p class="small" style="margin-top:-6px">Shipping label, receipt and one-page tracking summary for {{ $shipment->tracking_number }} — download or deliver them.</p>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn sm orange" href="{{ route('admin.shipments.documents.label', $shipment) }}">Download label PDF</a>
    <a class="btn sm orange" href="{{ route('admin.shipments.documents.receipt', $shipment) }}">Download receipt PDF</a>
    <a class="btn sm orange" href="{{ route('admin.shipments.documents.summary', $shipment) }}">Download tracking-summary PDF</a>
  </div>
  <div class="frow" style="margin-top:16px">
    <div>
      <h4 style="margin:0 0 6px;color:var(--purple-dark)">E-mail both PDFs to the customer</h4>
      <p class="small" style="margin:0 0 6px">Label + receipt + tracking summary are attached. Leave blank to use the shipment owner / guest e-mail.</p>
      <form method="POST" action="{{ route('admin.shipments.documents.email', $shipment) }}">
        @csrf
        <label class="f">Recipient e-mail</label>
        <input type="email" name="email" value="{{ $shipment->user?->email ?? $shipment->guest_email ?? $shipment->sender_email }}" placeholder="customer@example.com">
        <button class="btn sm" style="margin-top:8px" type="submit">Email both PDFs</button>
      </form>
    </div>
    <div>
      <h4 style="margin:0 0 6px;color:var(--purple-dark)">Send both PDFs to the Telegram ops chat</h4>
      <p class="small" style="margin:0 0 6px">Uploads label, receipt and tracking summary to the configured operations chat(s), captioned with the tracking number.</p>
      <form method="POST" action="{{ route('admin.shipments.documents.telegram', $shipment) }}">
        @csrf
        <button class="btn sm" type="submit">Send both PDFs to Telegram ops chat</button>
      </form>
    </div>
  </div>
</div>

{{-- C3 — Proof of delivery: previews + admin editing (photo, signature, left with, signed by, dates) --}}
<div class="card" id="pod">
  <div class="card-title">
    <h3 style="margin:0;color:var(--purple-dark)">{{ __('fedex.proof_of_delivery') }}</h3>
    @if($hasPodAny)
      <span class="badge green">{{ $shipment->delivered_at?->format('M j, Y g:i A') ?? $shipment->pod_at?->format('M j, Y g:i A') ?? __('fedex.pod_captured') }}</span>
    @else
      <span class="badge grey">{{ __('delivery.pod.none_yet') }}</span>
    @endif
  </div>
  <p class="small" style="margin-top:0">{{ __('delivery.pod.admin_intro') }}</p>

  @if($hasPodAny)
    <dl class="kv pod-meta">
      @if($shipment->delivered_at)<div><dt>{{ __('delivery.pod.delivered_at') }}</dt><dd>{{ $shipment->delivered_at->format('M j, Y g:i A') }}</dd></div>@endif
      @if($shipment->pod_at)<div><dt>{{ __('delivery.pod.captured_at') }}</dt><dd>{{ $shipment->pod_at->format('M j, Y g:i A') }}</dd></div>@endif
      @if($podSigner)<div><dt>{{ __('delivery.pod.signed_by') }}</dt><dd><b>{{ $podSigner }}</b></dd></div>@endif
      @if($shipment->pod_location)<div><dt>{{ __('delivery.pod.left_with') }}</dt><dd><b>{{ $shipment->pod_location }}</b></dd></div>@endif
    </dl>
  @endif

  @if($hasPodFiles)
    <div class="pod-grid">
      @if($shipment->pod_photo_path)
        <figure class="pod-item">
          <a href="{{ route('user.shipments.pod', [$shipment, 'photo']) }}" target="_blank" rel="noopener">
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
          <a href="{{ route('user.shipments.pod', [$shipment, 'signature']) }}" target="_blank" rel="noopener">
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
  @endif

  <form method="POST" action="{{ route('admin.shipments.pod.update', $shipment) }}" enctype="multipart/form-data" class="pod-form">
    @csrf
    <div class="frow">
      <div>
        <label class="f" for="pod-photo">{{ __('delivery.pod.photo_label') }}</label>
        <input id="pod-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp">
        <p class="field-note">{{ __('delivery.pod.photo_hint') }}</p>
        @if($shipment->pod_photo_path)
          <label class="check-row" for="pod-remove-photo"><input id="pod-remove-photo" type="checkbox" name="remove_photo" value="1"> <span>{{ __('delivery.pod.remove_photo') }}</span></label>
        @endif
      </div>
      <div>
        <label class="f" for="pod-signature">{{ __('delivery.pod.signature_label') }}</label>
        <input id="pod-signature" type="file" name="signature" accept="image/jpeg,image/png,image/webp">
        <p class="field-note">{{ __('delivery.pod.signature_hint') }}</p>
        @if($shipment->pod_signature_path)
          <label class="check-row" for="pod-remove-signature"><input id="pod-remove-signature" type="checkbox" name="remove_signature" value="1"> <span>{{ __('delivery.pod.remove_signature') }}</span></label>
        @endif
      </div>
    </div>
    <div class="frow">
      <div>
        <label class="f" for="pod-location">{{ __('delivery.pod.left_with') }}</label>
        <input id="pod-location" type="text" name="pod_location" maxlength="255" value="{{ old('pod_location', $shipment->pod_location) }}" placeholder="{{ __('delivery.pod.location_placeholder') }}">
        <p class="field-note">{{ __('delivery.pod.location_hint') }}</p>
      </div>
      <div>
        <label class="f" for="pod-by">{{ __('delivery.pod.signed_by') }}</label>
        <input id="pod-by" type="text" name="pod_by" maxlength="255" value="{{ old('pod_by', $podSigner) }}" placeholder="{{ __('delivery.pod.signed_by_placeholder') }}">
        <p class="field-note">{{ __('delivery.pod.signed_by_hint') }}</p>
      </div>
    </div>
    <div class="frow">
      <div>
        <label class="f" for="pod-delivered-at">{{ __('delivery.pod.delivered_at') }}</label>
        <input id="pod-delivered-at" type="datetime-local" name="delivered_at" value="{{ old('delivered_at', $shipment->delivered_at?->format('Y-m-d\TH:i')) }}">
      </div>
      <div>
        <label class="f" for="pod-at">{{ __('delivery.pod.captured_at') }}</label>
        <input id="pod-at" type="datetime-local" name="pod_at" value="{{ old('pod_at', $shipment->pod_at?->format('Y-m-d\TH:i')) }}">
      </div>
    </div>
    <div class="btn-group" style="margin-top:12px">
      <button class="btn orange sm" type="submit">{{ __('delivery.pod.save') }}</button>
      <a class="btn light sm" href="/portal/track?number={{ rawurlencode($shipment->tracking_number) }}" target="_blank" rel="noopener">{{ __('delivery.pod.view_public') }}</a>
    </div>
    <p class="field-note">{{ __('delivery.pod.save_hint') }}</p>
  </form>
</div>

{{-- C1 — Delivery change requests for this shipment (review + link to the full queue) --}}
<div class="card" id="delivery-changes">
  <div class="card-title">
    <h3 style="margin:0;color:var(--purple-dark)">{{ __('delivery.admin.shipment_section_title') }}</h3>
    @if($pendingDc > 0)
      <span class="badge amber">{{ __('delivery.admin.pending_count', ['count' => $pendingDc]) }}</span>
    @endif
  </div>
  <p class="small" style="margin-top:0">{{ __('delivery.admin.shipment_section_intro') }}</p>
  @forelse($dcRequests as $r)
    <div class="dc-admin-row">
      <div>
        <div>
          <b>#{{ $r->id }} · {{ $r->summary() }}</b>
          <span class="badge {{ $r->statusColor() }}">{{ $r->statusLabel() }}</span>
        </div>
        <div class="small">
          {{ $r->user?->name ?? '—' }}@if($r->user?->email) ({{ $r->user->email }})@endif
          · {{ __('delivery.fee_label') }}: {{ $dcSvc->feeDisplay($r->fee) }}
          · {{ $r->created_at->format('M j, Y g:i A') }}
        </div>
        @if($r->note)<div class="small"><b>{{ __('delivery.your_note') }}</b> {{ $r->note }}</div>@endif
        @if($r->admin_note)<div class="small dc-admin-note"><b>{{ __('delivery.team_note') }}</b> {{ $r->admin_note }}</div>@endif
      </div>
      <div class="btn-group">
        <a class="btn light sm" href="{{ route('admin.delivery-changes.show', $r) }}">{{ $r->isPending() ? __('delivery.admin.review') : __('delivery.admin.view') }}</a>
      </div>
    </div>
  @empty
    <p class="small">{{ __('delivery.admin.shipment_section_empty') }}</p>
  @endforelse
  <div class="btn-group" style="margin-top:10px">
    <a class="btn light sm" href="{{ route('admin.delivery-changes.index', ['q' => $shipment->tracking_number, 'status' => 'all']) }}">{{ __('delivery.admin.open_queue_for_shipment') }}</a>
  </div>
</div>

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
