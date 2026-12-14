{{-- Step 4 — Service selection. Radio name is service_id (validated by ShipmentController::rules()). --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-4">
  <div class="fdx-c-card__header">
    <h2 class="fdx-c-card__title" id="guest-step-title-4">Service</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body">
    <h3 class="guest-step__subtitle">{{ __('ui.public.guest_shipping.select_a_service') }}</h3>
    <p class="guest-hint">{{ __('ui.common.shared.please_provide_the_sender_and_recipient_addres') }}</p>

    <div class="guest-service-list" role="radiogroup" aria-label="{{ __('ui.public.guest_shipping.fedex_service') }}">
      @forelse($services as $service)
        @php $serviceSelected = (string) $defaultServiceId === (string) $service->id; @endphp
        <label class="guest-service-card @if($serviceSelected) is-selected @endif" data-service-id="{{ $service->id }}">
          <input type="radio" name="service_id" value="{{ $service->id }}" data-service-name="{{ $service->name }}" data-service-days="{{ $service->estimated_days }}" {{ $serviceSelected ? 'checked' : '' }} required aria-required="true">
          <span class="guest-service-card__body">
            <span class="guest-service-card__name">{{ $service->name }}</span>
            <span class="guest-service-card__meta">Estimated delivery: ~{{ $service->estimated_days }} business day{{ (int) $service->estimated_days === 1 ? '' : 's' }} &middot; from ${{ number_format((float) $service->base_rate, 2) }} + ${{ number_format((float) $service->per_kg_rate, 2) }}/kg</span>
          </span>
          <span class="guest-service-card__price" data-price-for="{{ $service->id }}"></span>
        </label>
      @empty
        <p class="guest-hint">{{ __('ui.public.guest_shipping.no_shipping_services_are_available_right_now_p') }}</p>
      @endforelse
    </div>
    <div class="guest-fields guest-service-error-wrap">
      <p class="guest-field__error" data-error-for="service_id" role="alert" hidden></p>
    </div>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <div class="guest-step__nav-row">
        <button type="button" class="fdx-c-button fdx-c-button--text guest-back" data-back="3">
          <span class="fdx-c-button__title">{{ __('ui.common.actions.back') }}</span>
        </button>
        <button type="button" class="fdx-c-button fdx-c-button--primary guest-next" data-next="5" data-test-id="guest-shipping-step-navigation-next-button">
          <span class="fdx-c-button__title">{{ __('ui.common.actions.next') }}</span>
        </button>
      </div>
    </footer>
  </div>
</section>
