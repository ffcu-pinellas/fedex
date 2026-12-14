@extends('layouts.portal')
@section('title', __('ui.common.nav.rate_ship'))
@section('content')
@php
    $draftActive = $draftActive ?? false;
    $draftAvailable = $draftAvailable ?? false;
    $draftSavedAt = $draftSavedAt ?? null;
    $shipAgain = $shipAgain ?? null;
    $priceBreakdown = $priceBreakdown ?? null;
    $savedCards = $savedCards ?? collect();
    $initialStep = $initialStep ?? 1;
    try { $draftSavedLabel = $draftSavedAt ? \Illuminate\Support\Carbon::parse($draftSavedAt)->diffForHumans() : null; } catch (\Throwable) { $draftSavedLabel = null; }
@endphp
<div class="page-head">
  <div>
    <h1 class="page">{{ $shipAgain ? __('ship.ship_again.title') : __('ui.common.nav.rate_ship') }}</h1>
    <p class="subtitle">{{ __('ui.user.ship.three_steps_package_service_addresses_then_rev') }}</p>
  </div>
  <div class="actions">
    @if($shipAgain)
      <a class="btn light sm" href="{{ route('portal.ship.create') }}">{{ __('ship.ship_again.new_shipment') }}</a>
    @endif
    <a class="btn light sm" href="{{ route('user.shipments.index') }}">{{ __('ui.common.nav.my_shipments') }}</a>
  </div>
</div>

@if($shipAgain)
  <div class="flash-info" role="status" style="margin-bottom:14px" data-testid="ship-again-banner">
    <strong>{{ __('ship.ship_again.banner', ['tracking' => $shipAgain->tracking_number]) }}</strong>
    <div class="small" style="margin-top:4px">{{ __('ship.ship_again.prefill_note', ['tracking' => $shipAgain->tracking_number]) }}</div>
  </div>
@endif

{{-- C11: visible draft notice. Autosave writes to shipment_drafts; "Start over" discards. --}}
@if($draftActive)
  <div class="flash-ok" role="status" style="margin-bottom:14px;display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;justify-content:space-between" data-testid="draft-resumed-notice">
    <span><strong>{{ __('ship.draft.saved_indicator') }}</strong> — {{ __('ship.draft.restored', ['time' => $draftSavedLabel ?: __('ship.draft.saved_indicator')]) }}</span>
    <form method="POST" action="{{ route('portal.ship.draft.destroy') }}" style="margin:0">
      @csrf
      @method('DELETE')
      <button type="submit" class="btn light sm">{{ __('ship.draft.start_over') }}</button>
    </form>
  </div>
@elseif($draftAvailable)
  <div class="flash-info" role="status" style="margin-bottom:14px;display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;justify-content:space-between" data-testid="draft-available-notice">
    <span>
      {{ __('ship.draft.available') }}
      @if($draftSavedLabel)<span class="small">({{ __('ship.draft.saved_at', ['time' => $draftSavedLabel]) }})</span>@endif
    </span>
    <span style="display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap">
      <a class="btn orange sm" href="{{ route('portal.ship.create', ['resume' => 1]) }}">{{ __('ship.draft.resume_link') }}</a>
      <form method="POST" action="{{ route('portal.ship.draft.destroy') }}" style="margin:0">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn light sm">{{ __('ship.draft.discard_button') }}</button>
      </form>
    </span>
  </div>
@endif

@if($quote !== null)
<div class="flash-ok" style="margin-bottom:16px">
  {{ __('ui.common.fields.estimated_rate') }} <b>${{ number_format($quote, 2) }}</b>
  @if($priceBreakdown)
    <span class="small" style="display:block;margin-top:4px">
      {{ __('ship.form.service_base') }} {{ $priceBreakdown['service_formatted'] }} ·
      {{ $priceBreakdown['fuel_label'] }} {{ $priceBreakdown['fuel_surcharge_formatted'] }} ·
      {{ __('ship.form.other_fees') }} {{ $priceBreakdown['other_fees_formatted'] }} ·
      <b>{{ __('ship.form.total') }} {{ $priceBreakdown['total_formatted'] }}</b>
    </span>
  @endif
</div>
@endif

@include('user.ship-form', [
    'action' => route('portal.ship.store'),
    'quoteUrl' => route('portal.ship.quote'),
    'guest' => false,
])
@endsection
