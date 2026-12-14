@extends('layouts.portal')
@section('title', 'Shipment ' . $shipment->tracking_number)
@push('styles')
<link rel="stylesheet" href="/portal-assets/delivery.css?v=20261214a">
@endpush
@section('content')
@php
    $svc = $svc ?? app(\App\Services\DeliveryChangeService::class);
    $hasPodFiles = (bool) ($shipment->pod_photo_path || $shipment->pod_signature_path);
    $podSigner = $shipment->podSignerName();
    $hasPodMeta = (bool) ($podSigner || $shipment->pod_location);
    $hasPod = $hasPodFiles || $hasPodMeta;
    $closedForChanges = $svc->isClosed($shipment);
    $locations = $locations ?? \App\Models\Location::where('is_active', true)->orderBy('name')->get();
    $dcSettings = $svc->settings();
    $dcOptions = $svc->optionsFor($shipment, auth()->user());
    $dcRequests = \App\Models\DeliveryChangeRequest::with(['location', 'reviewer'])
        ->where('shipment_id', $shipment->id)->orderByDesc('id')->get();
    $dcPlanId = (int) session('delivery_plan_id', 0);
    $dcHighlight = $dcPlanId ? $dcRequests->firstWhere('id', $dcPlanId) : null;
    $dcLatest = $dcHighlight
        ?: ($dcRequests->first(fn ($r) => $r->isPending()) ?: $dcRequests->first(fn ($r) => $r->isApproved()) ?: $dcRequests->first());
    $dcAnyAvailable = collect($dcOptions)->contains(fn ($o) => $o['available']);
    $dcSelected = old('type');
    $selectedOpt = $dcSelected ? collect($dcOptions)->firstWhere('type', $dcSelected) : null;
    if (! $selectedOpt || ! $selectedOpt['available']) {
        $dcSelected = optional(collect($dcOptions)->firstWhere('available', true))['type'] ?? '';
    }
    $minDate = \Carbon\Carbon::today()->addDay()->toDateString();
    $holdLocation = $shipment->holdLocation;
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
      @if($shipment->status === 'on_hold' && $holdLocation)
      <div><dt>{{ __('fedex.held_at') }}</dt><dd>{{ $holdLocation->name }}, {{ $holdLocation->city }} @if($holdLocation->hours)<br><span class="small">{{ __('delivery.plan.hours') }}: {{ $holdLocation->hours }}</span>@endif</dd></div>
      @endif
      <div><dt>{{ __('fedex.officer') }}</dt><dd>{{ $shipment->officer->name ?? __('fedex.being_assigned') }}</dd></div>
    </dl>
  </div>
</div>

{{-- Proof of delivery: thumbnails + authenticated view/download, plus admin-recorded signer/location --}}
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
      {{ __('fedex.pod_captured') }} {{ optional($shipment->pod_at)->format('M j, Y g:i A') }} {{ __('fedex.by') }} {{ $podSigner ?? __('fedex.our_team') }}.
    </p>
    @if($hasPodMeta)
      <dl class="kv pod-meta">
        @if($podSigner)<div><dt>{{ __('delivery.pod.signed_by') }}</dt><dd><b>{{ $podSigner }}</b></dd></div>@endif
        @if($shipment->pod_location)<div><dt>{{ __('delivery.pod.left_with') }}</dt><dd><b>{{ $shipment->pod_location }}</b></dd></div>@endif
        @if($shipment->delivered_at)<div><dt>{{ __('delivery.pod.delivered_at') }}</dt><dd>{{ $shipment->delivered_at->format('M j, Y g:i A') }}</dd></div>@endif
      </dl>
    @endif
    @if($hasPodFiles)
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
    @else
      <p class="small">{{ __('delivery.pod.no_files_hint') }}</p>
    @endif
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

{{-- C1 — Delivery changes: plan card, option picker with live summary, request timeline --}}
<div class="card dc-card" id="delivery-change">
  <div class="card-title">
    <h2>{{ __('fedex.delivery_change_title') }}</h2>
    <span class="badge {{ $closedForChanges ? 'grey' : 'blue' }}">{{ $shipment->statusLabel() }}</span>
  </div>
  <p class="small" style="margin-top:0">{{ __('fedex.delivery_change_intro') }}</p>

  {{-- "Your delivery plan" card: current plan + the request just submitted + latest status --}}
  <div class="dc-plan" id="delivery-plan">
    <div class="dc-plan-head">
      <h3>{{ __('delivery.plan.title') }}</h3>
      @if($dcLatest)
        <span class="badge {{ $dcLatest->statusColor() }}">{{ $dcLatest->statusLabel() }}</span>
      @endif
    </div>

    @if($dcHighlight && $dcHighlight->id === $dcPlanId)
      <div class="dc-confirm" role="status">
        <b>{{ $dcHighlight->isApproved() ? __('delivery.plan.confirmed_approved') : __('delivery.plan.confirmed_pending') }}</b>
        {{ __('delivery.plan.confirmed_detail', ['summary' => $dcHighlight->summary(), 'fee' => $svc->feeDisplay($dcHighlight->fee)]) }}
      </div>
    @endif

    @if($dcLatest)
      <div class="dc-plan-latest">
        <div class="small"><b>{{ __('delivery.plan.latest_request') }} #{{ $dcLatest->id }}</b> — {{ $dcLatest->summary() }}</div>
        <div class="small">{{ __('delivery.fee_label') }}: <b>{{ $svc->feeDisplay($dcLatest->fee) }}</b> · {{ __('delivery.plan.status') }}: <b>{{ $dcLatest->statusLabel() }}</b></div>
        @if($dcLatest->isPending())
          <p class="small dc-plan-hint">{{ __('delivery.plan.pending_hint') }}</p>
        @elseif($dcLatest->isApproved())
          <p class="small dc-plan-hint">{{ __('delivery.plan.approved_hint') }}</p>
        @elseif($dcLatest->status === 'declined')
          <p class="small dc-plan-hint">{{ __('delivery.plan.declined_hint') }} @if($dcLatest->admin_note){{ $dcLatest->admin_note }}@endif</p>
        @endif
      </div>
    @endif

    <dl class="kv dc-current">
      <div><dt>{{ __('delivery.plan.eta') }}</dt><dd>{{ $shipment->estimated_delivery_at?->format('M j, Y') ?? '—' }}</dd></div>
      @if($holdLocation || $shipment->status === 'on_hold' || $shipment->hold_reason)
        <div>
          <dt>{{ __('delivery.plan.hold') }}</dt>
          <dd>
            @if($holdLocation)
              {{ $holdLocation->name }} — {{ $holdLocation->city }}, {{ $holdLocation->state }}
              @if($holdLocation->hours)<br><span class="small">{{ __('delivery.plan.hours') }}: {{ $holdLocation->hours }}</span>@endif
            @else
              {{ __('delivery.plan.on_hold') }}
            @endif
            @if($shipment->hold_reason)<br><span class="small">{{ $shipment->hold_reason }}</span>@endif
          </dd>
        </div>
      @endif
      @if($shipment->delivery_instructions)
        <div><dt>{{ __('delivery.plan.instructions') }}</dt><dd>{!! nl2br(e($shipment->delivery_instructions)) !!}</dd></div>
      @endif
      <div>
        <dt>{{ __('delivery.plan.signature') }}</dt>
        <dd>{{ $shipment->remote_sign ? __('delivery.plan.signature_released') : __('delivery.plan.signature_required') }}</dd>
      </div>
    </dl>
    @if($dcRequests->isEmpty())
      <p class="small" style="margin:8px 0 0">{{ __('delivery.plan.none') }}</p>
    @endif
  </div>

  @if($closedForChanges)
    <div class="notice warn" style="margin-bottom:0">
      {{ __('fedex.delivery_change_closed', ['status' => strtolower($shipment->statusLabel())]) }}
    </div>
  @elseif(! $dcSettings['enabled'])
    <div class="notice warn" style="margin-bottom:0">{{ __('delivery.disabled') }}</div>
  @elseif(! $dcAnyAvailable)
    <div class="notice warn" style="margin-bottom:0">{{ __('delivery.none_available') }}</div>
  @else
    <form method="POST" action="{{ route('user.shipments.delivery-change.store', $shipment) }}" class="dc-form" data-dc-form novalidate>
      @csrf
      <fieldset class="dc-options">
        <legend class="dc-legend">{{ __('delivery.choose') }}</legend>
        @foreach($dcOptions as $opt)
          <div class="dc-option {{ $opt['available'] ? '' : 'is-unavailable' }} {{ $dcSelected === $opt['type'] ? 'is-selected' : '' }}" data-dc-option="{{ $opt['type'] }}">
            <label class="dc-option-head" for="dc-type-{{ $opt['type'] }}">
              <input id="dc-type-{{ $opt['type'] }}" type="radio" name="type" value="{{ $opt['type'] }}"
                     data-dc-radio data-fee="{{ number_format($opt['fee'], 2, '.', '') }}"
                     {{ $dcSelected === $opt['type'] ? 'checked' : '' }} {{ $opt['available'] ? '' : 'disabled' }} required>
              <span class="dc-option-body">
                <span class="dc-option-title">
                  {{ $opt['label'] }}
                  <span class="dc-fee {{ $opt['fee'] > 0 ? 'is-paid' : '' }}">{{ $opt['fee_display'] }}</span>
                  @if(! $opt['available'])<span class="badge grey">{{ __('delivery.unavailable_badge') }}</span>@endif
                </span>
                <span class="dc-option-help">{{ $opt['help'] }}</span>
                <span class="dc-option-note {{ $opt['available'] ? '' : 'is-warn' }}">{{ $opt['note'] }}</span>
              </span>
            </label>

            @if($opt['available'])
              <div class="dc-fields" data-dc-fields="{{ $opt['type'] }}" @if($dcSelected !== $opt['type']) hidden @endif>
                @switch($opt['type'])
                  @case('reschedule')
                    <label class="f" for="dc-reschedule-date">{{ __('delivery.fields.reschedule_date') }}</label>
                    <input id="dc-reschedule-date" type="date" name="reschedule_date" min="{{ $minDate }}" value="{{ old('reschedule_date', old('requested_for')) }}">
                    <p class="field-note">{{ __('delivery.fields.date_hint', ['date' => $minDate]) }}</p>
                    @break

                  @case('hold_location')
                    <label class="f" for="dc-hold-location">{{ __('delivery.fields.location') }}</label>
                    <select id="dc-hold-location" name="hold_location_id">
                      <option value="">{{ __('delivery.fields.choose_location') }}</option>
                      @foreach($locations as $loc)
                        <option value="{{ $loc->id }}" {{ (string) old('hold_location_id', old('location_id')) === (string) $loc->id ? 'selected' : '' }}>{{ $loc->name }} — {{ $loc->city }}, {{ $loc->state }}@if($loc->hours) · {{ $loc->hours }}@endif</option>
                      @endforeach
                    </select>
                    <p class="field-note">{{ __('delivery.fields.location_hint') }}</p>
                    @break

                  @case('hold_until')
                    <label class="f" for="dc-hold-until-date">{{ __('delivery.fields.hold_until_date') }}</label>
                    <input id="dc-hold-until-date" type="date" name="hold_until_date" min="{{ $minDate }}" value="{{ old('hold_until_date', old('requested_for')) }}">
                    <p class="field-note">{{ __('delivery.fields.date_hint', ['date' => $minDate]) }}</p>
                    <label class="f" for="dc-hold-until-location" style="margin-top:10px">{{ __('delivery.fields.location_optional') }}</label>
                    <select id="dc-hold-until-location" name="hold_until_location_id">
                      <option value="">{{ __('delivery.fields.choose_location') }}</option>
                      @foreach($locations as $loc)
                        <option value="{{ $loc->id }}" {{ (string) old('hold_until_location_id') === (string) $loc->id ? 'selected' : '' }}>{{ $loc->name }} — {{ $loc->city }}, {{ $loc->state }}@if($loc->hours) · {{ $loc->hours }}@endif</option>
                      @endforeach
                    </select>
                    <p class="field-note">{{ __('delivery.fields.hold_until_location_hint') }}</p>
                    @break

                  @case('neighbour')
                    <div class="frow2">
                      <div>
                        <label class="f" for="dc-neighbour-name">{{ __('delivery.fields.neighbour_name') }}</label>
                        <input id="dc-neighbour-name" type="text" name="neighbour_name" maxlength="120" autocomplete="off" value="{{ old('neighbour_name') }}">
                      </div>
                      <div>
                        <label class="f" for="dc-neighbour-address">{{ __('delivery.fields.neighbour_address') }}</label>
                        <input id="dc-neighbour-address" type="text" name="neighbour_address" maxlength="255" autocomplete="off" placeholder="{{ __('delivery.fields.neighbour_address_placeholder') }}" value="{{ old('neighbour_address') }}">
                      </div>
                    </div>
                    <p class="field-note">{{ __('delivery.fields.neighbour_hint') }}</p>
                    @break

                  @case('safe_place')
                    <label class="f" for="dc-safe-place">{{ __('delivery.fields.safe_place') }}</label>
                    <textarea id="dc-safe-place" name="safe_place" rows="2" maxlength="500" placeholder="{{ __('delivery.fields.safe_place_placeholder') }}">{{ old('safe_place') }}</textarea>
                    <p class="field-note">{{ __('delivery.fields.safe_place_hint') }}</p>
                    @break

                  @case('release_signature')
                    <p class="field-note" style="margin-top:0">{{ __('delivery.fields.release_signature_hint') }}</p>
                    @break
                @endswitch
              </div>
            @endif
          </div>
        @endforeach
      </fieldset>

      <label class="f" for="dc-note" style="margin-top:12px">{{ __('delivery.fields.note') }}</label>
      <textarea id="dc-note" name="note" rows="2" maxlength="1000" placeholder="{{ __('delivery.fields.note_placeholder') }}">{{ old('note') }}</textarea>
      <p class="field-note">{{ $dcSettings['cutoff_note'] ? __('delivery.cutoff', ['note' => $dcSettings['cutoff_note']]) : '' }}</p>

      <div class="dc-summary" data-dc-summary aria-live="polite">
        <div class="dc-summary-title">{{ __('delivery.summary_title') }}</div>
        <p class="dc-summary-line" data-dc-summary-text>{{ __('delivery.summary_placeholder') }}</p>
        <p class="dc-summary-meta" data-dc-summary-meta></p>
      </div>

      <div class="btn-group" style="margin-top:14px">
        <button class="btn orange" type="submit" data-dc-submit>{{ __('delivery.submit') }}</button>
      </div>
      <p class="field-note">{{ __('delivery.submit_note') }}</p>
    </form>
  @endif

  {{-- Pending (and recent) requests with a simple 3-step timeline --}}
  @if($dcRequests->isNotEmpty())
    <hr>
    <h3 class="section-title" style="margin-top:0">{{ __('delivery.requests_title') }}</h3>
    <div class="dc-requests">
      @foreach($dcRequests as $r)
        <div class="dc-request {{ $r->status }} {{ $r->isPending() ? 'is-pending' : '' }}">
          <div class="dc-request-head">
            <b>{{ $r->summary() }}</b>
            <span class="badge {{ $r->statusColor() }}">{{ $r->statusLabel() }}</span>
          </div>
          <div class="dc-request-meta small">
            #{{ $r->id }} · {{ __('delivery.requested_on', ['date' => $r->created_at->format('M j, Y g:i A')]) }}
            · {{ __('delivery.fee_label') }}: <b>{{ $svc->feeDisplay($r->fee) }}</b>
          </div>
          <ol class="dc-steps">
            <li class="done">
              <span>{{ __('delivery.steps.requested') }}</span>
              <small>{{ $r->created_at->format('M j, g:i A') }}</small>
            </li>
            <li class="{{ $r->isPending() ? 'current' : 'done' }}">
              <span>{{ __('delivery.steps.review') }}</span>
              <small>{{ $r->isPending() ? __('delivery.steps.waiting') : ($r->reviewed_at?->format('M j, g:i A') ?? '—') }}</small>
            </li>
            <li class="{{ $r->isApproved() ? 'done' : ($r->status === 'declined' ? 'failed' : '') }}">
              <span>{{ $r->isApproved() ? __('delivery.steps.applied') : ($r->status === 'declined' ? __('delivery.steps.declined') : __('delivery.steps.decision')) }}</span>
              <small>{{ $r->isApproved() ? ($r->applied_at?->format('M j, g:i A') ?? '—') : ($r->status === 'declined' ? ($r->reviewed_at?->format('M j, g:i A') ?? '—') : __('delivery.steps.waiting')) }}</small>
            </li>
          </ol>
          @if($r->note)<div class="small dc-note-line"><b>{{ __('delivery.your_note') }}</b> {{ $r->note }}</div>@endif
          @if($r->admin_note)<div class="small dc-admin-note"><b>{{ __('delivery.team_note') }}</b> {{ $r->admin_note }}</div>@endif
        </div>
      @endforeach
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

@push('scripts')
<script>
(function () {
  var form = document.querySelector('[data-dc-form]');
  if (!form) { return; }
  var radios = Array.prototype.slice.call(form.querySelectorAll('[data-dc-radio]'));
  var fieldsets = Array.prototype.slice.call(form.querySelectorAll('[data-dc-fields]'));
  var textEl = form.querySelector('[data-dc-summary-text]');
  var metaEl = form.querySelector('[data-dc-summary-meta]');
  var T = {
    placeholder: @json(__('delivery.summary_placeholder')),
    reschedule: @json(__('delivery.js.reschedule')),
    rescheduleChoose: @json(__('delivery.js.reschedule_choose')),
    holdLocation: @json(__('delivery.js.hold_location')),
    holdLocationChoose: @json(__('delivery.js.hold_location_choose')),
    holdUntil: @json(__('delivery.js.hold_until')),
    holdUntilAt: @json(__('delivery.js.hold_until_at')),
    holdUntilChoose: @json(__('delivery.js.hold_until_choose')),
    neighbour: @json(__('delivery.js.neighbour')),
    neighbourChoose: @json(__('delivery.js.neighbour_choose')),
    safePlace: @json(__('delivery.js.safe_place')),
    safePlaceChoose: @json(__('delivery.js.safe_place_choose')),
    releaseSignature: @json(__('delivery.js.release_signature')),
    fee: @json(__('delivery.js.fee')),
    free: @json(__('delivery.js.free')),
    hint: @json($dcSettings['require_approval'] ? __('delivery.js.review_hint') : __('delivery.js.auto_hint'))
  };

  function field(name) { return form.querySelector('[name="' + name + '"]'); }
  function val(name) { var el = field(name); return el ? String(el.value || '').trim() : ''; }
  function selText(name) {
    var el = field(name);
    if (!el || !el.value) { return ''; }
    return el.options && el.selectedIndex >= 0 ? String(el.options[el.selectedIndex].text || '').trim() : '';
  }
  function fmtDate(v) {
    if (!v) { return ''; }
    try {
      var d = new Date(v + 'T00:00:00');
      return isNaN(d.getTime()) ? v : d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    } catch (e) { return v; }
  }
  function selected() { return radios.filter(function (r) { return r.checked; })[0] || null; }
  function summarize() {
    var r = selected();
    if (!r) { textEl.textContent = T.placeholder; metaEl.textContent = ''; return; }
    var type = r.value, line = '';
    if (type === 'reschedule') {
      var d = fmtDate(val('reschedule_date'));
      line = d ? T.reschedule.replace(':date', d) : T.rescheduleChoose;
    } else if (type === 'hold_location') {
      var loc = selText('hold_location_id');
      line = loc ? T.holdLocation.replace(':location', loc) : T.holdLocationChoose;
    } else if (type === 'hold_until') {
      var d2 = fmtDate(val('hold_until_date'));
      var loc2 = selText('hold_until_location_id');
      if (!d2) { line = T.holdUntilChoose; }
      else if (loc2) { line = T.holdUntilAt.replace(':date', d2).replace(':location', loc2); }
      else { line = T.holdUntil.replace(':date', d2); }
    } else if (type === 'neighbour') {
      var n = val('neighbour_name'), a = val('neighbour_address');
      line = n ? T.neighbour.replace(':name', n).replace(':address', a || '—') : T.neighbourChoose;
    } else if (type === 'safe_place') {
      var p = val('safe_place');
      line = p ? T.safePlace.replace(':place', p) : T.safePlaceChoose;
    } else if (type === 'release_signature') {
      line = T.releaseSignature;
    }
    textEl.textContent = line;
    var fee = parseFloat(r.getAttribute('data-fee') || '0');
    metaEl.textContent = (fee > 0 ? T.fee.replace(':fee', '$' + fee.toFixed(2)) : T.free) + ' · ' + T.hint;
  }
  function refresh() {
    var r = selected();
    var type = r ? r.value : '';
    fieldsets.forEach(function (f) { f.hidden = f.getAttribute('data-dc-fields') !== type; });
    radios.forEach(function (x) {
      var box = x.closest ? x.closest('[data-dc-option]') : null;
      if (box) { box.classList.toggle('is-selected', x.checked); }
    });
    summarize();
  }
  form.addEventListener('change', refresh);
  form.addEventListener('input', function (e) {
    if (e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) { summarize(); }
  });
  refresh();
})();
</script>
@endpush
