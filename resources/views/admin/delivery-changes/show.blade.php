@extends('layouts.portal')
@section('title', __('delivery.admin.detail_title', ['id' => $change->id]))
@push('styles')
<link rel="stylesheet" href="/portal-assets/delivery.css?v=20261214a">
@endpush
@section('content')
<div class="page-head">
  <div>
    <a class="small" href="{{ route('admin.delivery-changes.index') }}">← {{ __('delivery.admin.title') }}</a>
    <h1 class="page" style="margin-top:6px">{{ __('delivery.admin.detail_title', ['id' => $change->id]) }}</h1>
    <p class="subtitle" style="margin-bottom:0">
      <span class="badge {{ $change->statusColor() }}">{{ $change->statusLabel() }}</span>
      · {{ $change->typeLabel() }} · {{ $change->created_at->format('M j, Y g:i A') }}
    </p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="{{ route('admin.delivery-changes.index', ['status' => 'all', 'q' => $change->shipment?->tracking_number]) }}">{{ __('delivery.admin.back_to_queue') }}</a>
    @if($change->shipment)
      <a class="btn light sm" href="{{ route('admin.shipments.show', $change->shipment) }}">{{ __('delivery.admin.open_shipment') }}</a>
    @endif
  </div>
</div>

<div class="frow" style="align-items:start">
  <div class="card">
    <h2>{{ __('delivery.admin.request_details') }}</h2>
    <dl class="kv">
      <div><dt>{{ __('delivery.admin.col_status') }}</dt><dd><span class="badge {{ $change->statusColor() }}">{{ $change->statusLabel() }}</span></dd></div>
      <div><dt>{{ __('delivery.admin.col_option') }}</dt><dd><b>{{ $change->typeLabel() }}</b><br>{{ $change->summary() }}</dd></div>
      @if($change->requested_for)
        <div><dt>{{ __('delivery.admin.requested_for') }}</dt><dd>{{ $change->requested_for->format('M j, Y') }}</dd></div>
      @endif
      @if($change->location)
        <div>
          <dt>{{ __('delivery.admin.col_location') }}</dt>
          <dd>{{ $change->location->name }}<br>{{ $change->location->displayAddress() }}
            @if($change->location->hours)<br><span class="small">{{ __('delivery.plan.hours') }}: {{ $change->location->hours }}</span>@endif
          </dd>
        </div>
      @endif
      @if($change->neighbour_name)
        <div><dt>{{ __('delivery.fields.neighbour_name') }}</dt><dd>{{ $change->neighbour_name }}<br>{{ $change->neighbour_address }}</dd></div>
      @endif
      @if($change->safe_place)
        <div><dt>{{ __('delivery.fields.safe_place') }}</dt><dd>{{ $change->safe_place }}</dd></div>
      @endif
      <div><dt>{{ __('delivery.fee_label') }}</dt><dd>${{ number_format((float) $change->fee, 2) }}</dd></div>
      <div><dt>{{ __('delivery.admin.customer') }}</dt><dd>{{ $change->user?->name ?? '—' }}<br><span class="small">{{ $change->user?->email ?? '—' }}</span></dd></div>
      <div>
        <dt>{{ __('delivery.admin.shipment') }}</dt>
        <dd>
          @if($change->shipment)
            <a href="{{ route('admin.shipments.show', $change->shipment) }}"><b class="mono">{{ $change->shipment->tracking_number }}</b></a><br>
            <span class="small">{{ $change->shipment->statusLabel() }} · {{ $change->shipment->recipient_name }} · {{ $change->shipment->routeSummary() }}</span>
            @if($change->shipment->holdLocation)<br><span class="small">{{ __('delivery.plan.hold') }}: {{ $change->shipment->holdLocation->name }}</span>@endif
          @else
            <span class="muted">—</span>
          @endif
        </dd>
      </div>
      @if($change->note)
        <div><dt>{{ __('delivery.your_note') }}</dt><dd>{{ $change->note }}</dd></div>
      @endif
      @if($change->admin_note)
        <div><dt>{{ __('delivery.team_note') }}</dt><dd>{{ $change->admin_note }}</dd></div>
      @endif
      <div><dt>{{ __('delivery.admin.created') }}</dt><dd>{{ $change->created_at->format('M j, Y g:i A') }}</dd></div>
      @if($change->reviewed_at)
        <div><dt>{{ __('delivery.admin.reviewed') }}</dt><dd>{{ $change->reviewer?->name ?? '—' }} · {{ $change->reviewed_at->format('M j, Y g:i A') }}</dd></div>
      @endif
      @if($change->applied_at)
        <div><dt>{{ __('delivery.admin.applied') }}</dt><dd>{{ $change->applied_at->format('M j, Y g:i A') }}</dd></div>
      @endif
    </dl>
    @if($change->isPending())
      <p class="small">{{ __('delivery.admin.detail_pending_hint') }}</p>
    @endif
  </div>

  <div class="card">
    @if($change->isPending())
      <h2>{{ __('delivery.admin.decide_title') }}</h2>
      <form method="POST" action="{{ route('admin.delivery-changes.approve', $change) }}" class="dc-decide">
        @csrf
        <label class="f" for="dc-approve-fee">{{ __('delivery.admin.fee_label') }}</label>
        <input id="dc-approve-fee" type="number" name="fee" step="0.01" min="0" value="{{ old('fee', number_format((float) $change->fee, 2, '.', '')) }}">
        <p class="field-note">{{ __('delivery.admin.fee_hint') }}</p>
        <label class="f" for="dc-approve-note">{{ __('delivery.admin.note_optional') }}</label>
        <input id="dc-approve-note" type="text" name="admin_note" maxlength="1000" value="{{ old('admin_note') }}" placeholder="{{ __('delivery.admin.approve_note_placeholder') }}">
        <button class="btn green" type="submit" style="margin-top:10px">{{ __('delivery.admin.approve') }}</button>
      </form>
      <hr>
      <form method="POST" action="{{ route('admin.delivery-changes.decline', $change) }}" class="dc-decide">
        @csrf
        <label class="f" for="dc-decline-note">{{ __('delivery.admin.decline_note_label') }}</label>
        <input id="dc-decline-note" type="text" name="admin_note" maxlength="1000" value="{{ old('admin_note') }}" placeholder="{{ __('delivery.admin.decline_note_placeholder') }}">
        <p class="field-note">{{ __('delivery.admin.decline_note_hint') }}</p>
        <button class="btn danger" type="submit" style="margin-top:10px">{{ __('delivery.admin.decline') }}</button>
      </form>
    @else
      <h2>{{ __('delivery.admin.outcome_title') }}</h2>
      <p class="small">{{ __('delivery.admin.outcome_' . $change->status) }}</p>
      @if($change->admin_note)
        <div class="dc-admin-note"><b>{{ __('delivery.team_note') }}</b> {{ $change->admin_note }}</div>
      @endif
      @if($change->shipment)
        <a class="btn light sm" href="{{ route('admin.shipments.show', $change->shipment) }}">{{ __('delivery.admin.open_shipment') }}</a>
      @endif
    @endif
  </div>
</div>
@endsection
