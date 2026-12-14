{{-- Confirmation state (rendered when a guest-shipment success flash is present, e.g. after a real submit). --}}
<div class="guest-chrome__wrapper guest-ship__container">
  <section class="fdx-c-card guest-confirmation" aria-labelledby="guest-confirmation-title">
    <div class="fdx-c-card__body">
      <div class="guest-confirmation__badge" aria-hidden="true">&#10003;</div>
      <h1 class="fdx-c-heading--h1" id="guest-confirmation-title">{{ __('ui.common.shared.shipment_created') }}</h1>
      <p class="guest-confirmation__message">{{ $message ?? __('ui.public.guest-shipping-confirmation.your_guest_shipment_was_created_successfully') }}</p>
      <p class="guest-hint">{{ __('ui.public.guest-shipping-confirmation.keep_your_tracking_number_safe_you_can_use_it') }}</p>
      <p class="guest-confirmation__actions">
        <a class="fdx-c-button fdx-c-button--primary" href="{{ route('portal.track.page') }}"><span class="fdx-c-button__title">{{ __('ui.public.guest-shipping-confirmation.track_your_package') }}</span></a>
        <a class="fdx-c-button fdx-c-button--text" href="{{ route('portal.ship.guest.create') }}"><span class="fdx-c-button__title">{{ __('ui.public.guest-shipping-confirmation.ship_another_package') }}</span></a>
      </p>
    </div>
  </section>
</div>
