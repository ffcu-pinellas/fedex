@extends('layouts.shippingplus')
@section('title', __('ui.public.guest-shipping-confirmation.shipment_created_fedex'))
@section('description', 'Your FedEx guest shipment is booked. Track it, print your label, or save it to a free FedEx account in one step.')
@section('content')
@php
    $breakdown = $breakdown ?? null;
    $receiptEmailed = $receiptEmailed ?? false;
    $receiptEmail = $receiptEmail ?? ($shipment->guest_email ?: $shipment->sender_email);
    $isGuestShipment = $shipment->user_id === null;
    $saveAccountUrl = route('portal.ship.guest.save-account', ['shipment' => $shipment->id]);
    $trackUrl = route('portal.track.page', ['number' => $shipment->tracking_number]);
@endphp
<div class="guest-chrome__wrapper guest-confirmation-page">
  <section class="fdx-c-card guest-confirmation" aria-labelledby="guest-confirmation-title">
    <div class="fdx-c-card__body">
      <div class="guest-confirmation__badge" aria-hidden="true">
        <svg class="fdx-c-icon" focusable="false"><use href="#status_circle_check_small"></use></svg>
      </div>
      <h1 class="fdx-c-heading--h1" id="guest-confirmation-title">{{ __('ui.public.guest-shipping-confirmation.your_shipment_is_on_its_way') }}</h1>
      <p class="guest-confirmation__message">{{ session('success') ?? __('ui.public.guest-shipping-confirmation.your_guest_shipment_was_created_successfully') }}</p>

      <dl class="guest-confirmation__facts">
        <div><dt>{{ __('ui.common.fields.tracking_number_2') }}</dt><dd><strong id="confirm-tracking">{{ $shipment->tracking_number }}</strong></dd></div>
        <div><dt>Service</dt><dd>{{ $shipment->service->name ?? '—' }}</dd></div>
        <div><dt>Status</dt><dd><span class="badge">{{ $shipment->statusLabel() }}</span></dd></div>
        <div><dt>{{ __('ui.common.fields.estimated_delivery') }}</dt><dd>{{ $shipment->estimated_delivery_at?->format('l, M j, Y') ?? __('ui.public.guest-shipping-confirmation.pending_scan') }}</dd></div>
        <div><dt>{{ __('ui.common.fields.deliver_to') }}</dt><dd>{{ $shipment->recipient_name }}<br>{{ $shipment->recipient_address }}<br>{{ $shipment->recipient_city }}, {{ $shipment->recipient_state }} {{ $shipment->recipient_postal }}</dd></div>
        @if($breakdown)
          <div><dt>{{ __('ship.form.service_base') }}</dt><dd>{{ $breakdown['service_formatted'] }}</dd></div>
          <div><dt>{{ $breakdown['fuel_label'] }}</dt><dd>{{ $breakdown['fuel_surcharge_formatted'] }}</dd></div>
          <div><dt>{{ __('ship.form.other_fees') }}</dt><dd>{{ $breakdown['other_fees_formatted'] }}</dd></div>
        @endif
        <div class="guest-confirmation__total"><dt>{{ __('ui.public.guest-shipping-confirmation.total') }}</dt><dd><strong>${{ number_format((float) $shipment->rate_amount, 2) }}</strong></dd></div>
      </dl>

      <p class="guest-confirmation__receipt {{ $receiptEmailed ? 'is-sent' : 'is-unsent' }}" role="status">
        @if($receiptEmailed)
          <svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#status_circle_check_small"></use></svg>
          <span>{{ __('ship.confirmation.receipt_sent', ['email' => $receiptEmail ?: 'your email']) }}</span>
        @else
          <svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#assistance_information_small"></use></svg>
          <span>{{ __('ship.confirmation.receipt_failed') }}</span>
        @endif
      </p>

      <p class="guest-hint">{{ __('ui.public.guest-shipping-confirmation.keep_your_tracking_number_safe_you_can_use_it') }}</p>

      {{-- Primary actions: track + save. --}}
      <div class="guest-confirmation__actions guest-confirmation__actions--primary">
        <a class="fdx-c-button fdx-c-button--primary" href="{{ $trackUrl }}" data-testid="track-this-shipment">
          <span class="fdx-c-button__title">{{ __('ship.confirmation.track_cta') }}</span>
        </a>
        @if($isGuestShipment)
          <a class="fdx-c-button fdx-c-button--primary guest-confirmation__save-btn" href="{{ $saveAccountUrl }}" data-testid="save-this-shipment">
            <span class="fdx-c-button__title">{{ __('ship.confirmation.save_shipment_cta') }}</span>
          </a>
        @else
          <a class="fdx-c-button fdx-c-button--primary guest-confirmation__save-btn" href="{{ route('user.shipments.index') }}">
            <span class="fdx-c-button__title">{{ __('ui.common.nav.my_shipments') }}</span>
          </a>
        @endif
        <a class="fdx-c-button fdx-c-button--text" href="{{ route('portal.shipments.label', $shipment) }}"><span class="fdx-c-button__title">{{ __('ui.public.guest-shipping-confirmation.print_shipping_label') }}</span></a>
        <a class="fdx-c-button fdx-c-button--text" href="{{ route('portal.shipments.receipt', $shipment) }}"><span class="fdx-c-button__title">{{ __('ui.public.guest-shipping-confirmation.download_receipt') }}</span></a>
        <a class="fdx-c-button fdx-c-button--text" href="{{ route('portal.ship.options') }}"><span class="fdx-c-button__title">{{ __('ui.public.guest-shipping-confirmation.ship_another_package') }}</span></a>
      </div>

      @if($isGuestShipment)
        {{-- C10: guest → customer in one step. No card/payment wording here. --}}
        <div class="guest-confirmation__save" id="save-shipment-panel">
          <div class="guest-confirmation__save-head">
            <span class="guest-confirmation__save-icon" aria-hidden="true">
              <svg class="fdx-c-icon" focusable="false"><use href="#circle-user"></use></svg>
            </span>
            <div>
              <h2 class="guest-confirmation__save-title">{{ __('ship.confirmation.save_heading') }}</h2>
              <p class="guest-confirmation__save-copy">{{ __('ship.confirmation.save_copy') }}</p>
            </div>
          </div>
          <ul class="guest-confirmation__save-list">
            <li>Keep this shipment in your history and track it any time.</li>
            <li>Ship again in seconds with your saved addresses and details.</li>
            <li>Get delivery updates by email or SMS.</li>
          </ul>
          <div class="guest-confirmation__save-actions">
            <a class="fdx-c-button fdx-c-button--primary guest-confirmation__save-cta" href="{{ $saveAccountUrl }}" data-testid="save-shipment-cta">
              <span class="fdx-c-button__title">{{ __('ship.confirmation.save_account_cta') }}</span>
            </a>
            <a class="guest-confirmation__save-link" href="{{ route('portal.login') }}">{{ __('ship.confirmation.already_have_account') }} {{ __('ship.confirmation.sign_in') }}</a>
          </div>
          <p class="guest-confirmation__save-note">{{ __('ship.confirmation.sign_in_note') }}</p>
        </div>
      @endif
    </div>
  </section>
</div>
@endsection
