@extends('layouts.shippingplus')
@section('title', __('ui.public.guest-shipping-confirmation.shipment_created_fedex'))
@section('content')
<div class="guest-chrome__wrapper">
  <section class="fdx-c-card guest-confirmation" aria-labelledby="guest-confirmation-title">
    <div class="fdx-c-card__body">
      <div class="guest-confirmation__badge" aria-hidden="true">✓</div>
      <h1 class="fdx-c-heading--h1" id="guest-confirmation-title">{{ __('ui.public.guest-shipping-confirmation.your_shipment_is_on_its_way') }}</h1>
      <p class="guest-confirmation__message">{{ session('success') ?? __('ui.public.guest-shipping-confirmation.your_guest_shipment_was_created_successfully') }}</p>

      <dl class="guest-confirmation__facts">
        <div><dt>{{ __('ui.common.fields.tracking_number_2') }}</dt><dd><strong id="confirm-tracking">{{ $shipment->tracking_number }}</strong></dd></div>
        <div><dt>Service</dt><dd>{{ $shipment->service->name ?? '—' }}</dd></div>
        <div><dt>Status</dt><dd><span class="badge">{{ $shipment->statusLabel() }}</span></dd></div>
        <div><dt>{{ __('ui.common.fields.estimated_delivery') }}</dt><dd>{{ $shipment->estimated_delivery_at?->format('l, M j, Y') ?? __('ui.public.guest-shipping-confirmation.pending_scan') }}</dd></div>
        <div><dt>{{ __('ui.common.fields.deliver_to') }}</dt><dd>{{ $shipment->recipient_name }}<br>{{ $shipment->recipient_address }}<br>{{ $shipment->recipient_city }}, {{ $shipment->recipient_state }} {{ $shipment->recipient_postal }}</dd></div>
        <div><dt>{{ __('ui.public.guest-shipping-confirmation.total') }}</dt><dd>${{ number_format((float) $shipment->rate_amount, 2) }}</dd></div>
      </dl>

      <p class="guest-hint">{{ __('ui.public.guest-shipping-confirmation.keep_your_tracking_number_safe_you_can_use_it') }}</p>
      <p class="guest-confirmation__actions">
        <a class="fdx-c-button fdx-c-button--primary" href="{{ route('portal.shipments.label', $shipment) }}"><span class="fdx-c-button__title">{{ __('ui.public.guest-shipping-confirmation.print_shipping_label') }}</span></a>
        <a class="fdx-c-button fdx-c-button--text" href="{{ route('portal.shipments.receipt', $shipment) }}"><span class="fdx-c-button__title">{{ __('ui.public.guest-shipping-confirmation.download_receipt') }}</span></a>
        <a class="fdx-c-button fdx-c-button--primary" href="{{ route('portal.track.page', ['number' => $shipment->tracking_number]) }}"><span class="fdx-c-button__title">{{ __('ui.public.guest-shipping-confirmation.track_your_package') }}</span></a>
        <a class="fdx-c-button fdx-c-button--text" href="{{ route('portal.ship.guest.create') }}"><span class="fdx-c-button__title">{{ __('ui.public.guest-shipping-confirmation.ship_another_package') }}</span></a>
      </p>
    </div>
  </section>
</div>
@endsection
