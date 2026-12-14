{{-- Right rail: rates / shipment summary (captured DOM: guest-shipping-rates-summary > rates-transit > .receipt.receipt--dark > .receipt__paper). --}}
<div class="guest-rail" data-test-id="rates-side-panel-card">
  <guest-shipping-rates-summary class="guest-rail__element">
    <rates-transit class="guest-rail__element">
      <div class="receipt receipt--dark">
        <div class="receipt__paper">
          <div class="fdx-c-notification fdx-c-notification--info fdx-c-notification--inline fdx-c-notification--column fdx-c-notification--condensed guest-rail__hint" id="guest-rate-hint" data-test-id="section-invalid">
            <div class="fdx-c-notification__main">
              <div class="fdx-c-notification__body">
                <div class="fdx-c-notification__description">
                  <span>{{ __('ui.common.shared.please_provide_the_sender_and_recipient_addres') }}</span>
                </div>
              </div>
            </div>
          </div>

          <div class="guest-rate" id="guest-rate" aria-live="polite" hidden>
            <p class="guest-rate__label">{{ __('ui.public.guest_shipping.estimated_total') }}</p>
            <p class="guest-rate__amount" id="guest-rate-amount">&mdash;</p>
            <p class="guest-rate__meta"><span id="guest-rate-service"></span><span id="guest-rate-eta"></span></p>
            <p class="guest-rate__note">{{ __('ui.public.guest_shipping.final_rate_confirmed_when_you_create_the_shipm') }}</p>
          </div>

          <h2 class="guest-rail__heading">{{ __('ui.public.guest_shipping.shipment_summary') }}</h2>
          <div class="fdx-c-section-steps">
            <ol class="fdx-c-section-steps__list" role="list">
              <section class="fdx-c-section-steps__item fdx-c-card-steps__item--current-step guest-rail__item" data-rail-step="1">
                <div class="guest-rail__head">
                  <span class="guest-rail__icon" aria-hidden="true">1</span>
                  <h3 class="guest-rail__title">{{ __('ui.common.fields.ship_from') }}</h3>
                </div>
                <div class="guest-rail__body" data-rail-summary="sender">{{ __('ui.public.guest_shipping.not_provided_yet') }}</div>
              </section>
              <section class="fdx-c-section-steps__item fdx-c-card-steps__item--incomplete-step guest-rail__item" data-rail-step="2" role="listitem">
                <div class="guest-rail__head">
                  <span class="guest-rail__icon" aria-hidden="true">2</span>
                  <h3 class="guest-rail__title">{{ __('ui.common.fields.deliver_to') }}</h3>
                </div>
                <div class="guest-rail__body" data-rail-summary="recipient">{{ __('ui.public.guest_shipping.not_provided_yet') }}</div>
              </section>
              <section class="fdx-c-section-steps__item fdx-c-card-steps__item--incomplete-step guest-rail__item" data-rail-step="3" role="listitem">
                <div class="guest-rail__head">
                  <span class="guest-rail__icon" aria-hidden="true">3</span>
                  <h3 class="guest-rail__title">{{ __('ui.common.fields.package_details') }}</h3>
                </div>
                <div class="guest-rail__body" data-rail-summary="package">{{ __('ui.public.guest_shipping.not_provided_yet') }}</div>
              </section>
              <section class="fdx-c-section-steps__item fdx-c-card-steps__item--incomplete-step guest-rail__item" data-rail-step="4" role="listitem">
                <div class="guest-rail__head">
                  <span class="guest-rail__icon" aria-hidden="true">4</span>
                  <h3 class="guest-rail__title">Service</h3>
                </div>
                <div class="guest-rail__body" data-rail-summary="service">{{ __('ui.public.guest_shipping.not_selected_yet') }}</div>
              </section>
              <section class="fdx-c-section-steps__item fdx-c-card-steps__item--incomplete-step guest-rail__item" data-rail-step="5" role="listitem">
                <div class="guest-rail__head">
                  <span class="guest-rail__icon" aria-hidden="true">5</span>
                  <h3 class="guest-rail__title">{{ __('ui.common.fields.options') }}</h3>
                </div>
                <div class="guest-rail__body" data-rail-summary="options">{{ __('ui.public.guest_shipping.no_options_selected') }}</div>
              </section>
            </ol>
          </div>

          <div class="guest-payments">
            <span>{{ __('ui.public.guest_shipping.accepted_payment_methods') }}</span>
            <div class="guest-payments__brands">
              <span class="guest-payments__brand">VISA</span>
              <span class="guest-payments__brand">Mastercard</span>
              <span class="guest-payments__brand">AMEX</span>
              <span class="guest-payments__brand">Discover</span>
            </div>
          </div>

          <div class="guest-login-prompt">
            {{ __('ui.public.guest_shipping.want_to_save_time') }} <a href="{{ route('portal.login') }}">{{ __('ui.common.actions.log_in') }}</a> or <a href="{{ route('portal.register') }}">{{ __('ui.common.actions.create_an_account') }}</a> {{ __('ui.public.guest_shipping.to_reuse_addresses_and_track_shipments') }}
          </div>
        </div>
      </div>
    </rates-transit>
  </guest-shipping-rates-summary>
</div>
