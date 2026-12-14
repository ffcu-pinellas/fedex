{{-- Right rail: FedEx receipt-style info/rate card + 6-step summary list + accepted payments + bill-to-account prompt.
     Markup mirrors the captured DOM: guest-shipping-rates-summary > rates-transit > .receipt.receipt--dark > .receipt__paper,
     .fdx-c-section-steps > .fdx-c-section-steps__list, guest-shipping-accepted-payments. --}}
<aside class="guest-rail" aria-label="{{ __('ui.public.guest_shipping.shipment_summary') }}">
  <guest-shipping-rates-summary class="guest-rail__element">
    <rates-transit class="guest-rail__element">
      <div class="receipt receipt--dark guest-rail__receipt">
        <div class="receipt__paper">
          <div class="fdx-c-notification fdx-c-notification--info fdx-c-notification--inline fdx-c-notification--column fdx-c-notification--condensed guest-rail__hint" id="guest-rate-hint" data-test-id="section-invalid">
            <div class="fdx-c-notification__main">
              <div class="fdx-c-notification__header" aria-hidden="true">
                <svg class="fdx-c-icon" focusable="false"><use href="#assistance_information_small"></use></svg>
              </div>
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
            {{-- Itemized before payment; Total always equals the quoted/charged rate. --}}
            <div class="guest-rate__breakdown" data-breakdown-block hidden>
              <div class="guest-rate__line"><span>{{ __('ship.form.service_base') }}</span><span data-breakdown="service">&mdash;</span></div>
              <div class="guest-rate__line"><span>{{ __('ship.form.fuel_surcharge') }} <span data-breakdown="fuel-pct"></span></span><span data-breakdown="fuel">&mdash;</span></div>
              <div class="guest-rate__line"><span>{{ __('ship.form.other_fees') }}</span><span data-breakdown="other">&mdash;</span></div>
              <div class="guest-rate__line guest-rate__line--total"><span>{{ __('ship.form.total') }}</span><span data-breakdown="total">&mdash;</span></div>
            </div>
            <p class="guest-rate__meta"><span id="guest-rate-service"></span><span id="guest-rate-eta"></span></p>
            <p class="guest-rate__note">{{ __('ui.public.guest_shipping.final_rate_confirmed_when_you_create_the_shipm') }}</p>
          </div>
        </div>
      </div>
    </rates-transit>
  </guest-shipping-rates-summary>

  <div class="fdx-c-section-steps guest-summary">
    <ol role="list" class="fdx-c-section-steps__list guest-summary__list">
      <li class="fdx-c-section-steps__item fdx-c-card-steps__item--current-step guest-rail__item guest-summary__item" data-rail-step="1">
        <div class="fdx-c-card__header guest-summary__head">
          <h2 class="fdx-c-card__title guest-summary__title">
            <svg class="fdx-c-icon fdx-c-card__header__icon guest-summary__icon" aria-hidden="true" focusable="false"><use href="#status_circle_check_small"></use></svg>
            <span>{{ __('ui.common.fields.ship_from') }}</span>
          </h2>
        </div>
        <div class="fdx-c-card__body guest-summary__body" data-rail-summary="sender"></div>
      </li>
      <li class="fdx-c-section-steps__item fdx-c-card-steps__item--incomplete-step guest-rail__item guest-summary__item" data-rail-step="2">
        <div class="fdx-c-card__header guest-summary__head">
          <h2 class="fdx-c-card__title guest-summary__title">
            <svg class="fdx-c-icon fdx-c-card__header__icon guest-summary__icon" aria-hidden="true" focusable="false"><use href="#status_circle_check_small"></use></svg>
            <span>{{ __('ui.common.fields.deliver_to') }}</span>
          </h2>
        </div>
        <div class="fdx-c-card__body guest-summary__body" data-rail-summary="recipient"></div>
      </li>
      <li class="fdx-c-section-steps__item fdx-c-card-steps__item--incomplete-step guest-rail__item guest-summary__item" data-rail-step="3">
        <div class="fdx-c-card__header guest-summary__head">
          <h2 class="fdx-c-card__title guest-summary__title">
            <svg class="fdx-c-icon fdx-c-card__header__icon guest-summary__icon" aria-hidden="true" focusable="false"><use href="#status_circle_check_small"></use></svg>
            <span>{{ __('ui.common.fields.package_details') }}</span>
          </h2>
        </div>
        <div class="fdx-c-card__body guest-summary__body" data-rail-summary="package"></div>
      </li>
      <li class="fdx-c-section-steps__item fdx-c-card-steps__item--incomplete-step guest-rail__item guest-summary__item" data-rail-step="4">
        <div class="fdx-c-card__header guest-summary__head">
          <h2 class="fdx-c-card__title guest-summary__title">
            <svg class="fdx-c-icon fdx-c-card__header__icon guest-summary__icon" aria-hidden="true" focusable="false"><use href="#status_circle_check_small"></use></svg>
            <span>Service</span>
          </h2>
        </div>
        <div class="fdx-c-card__body guest-summary__body" data-rail-summary="service"></div>
      </li>
      <li class="fdx-c-section-steps__item fdx-c-card-steps__item--incomplete-step guest-rail__item guest-summary__item" data-rail-step="5">
        <div class="fdx-c-card__header guest-summary__head">
          <h2 class="fdx-c-card__title guest-summary__title">
            <svg class="fdx-c-icon fdx-c-card__header__icon guest-summary__icon" aria-hidden="true" focusable="false"><use href="#status_circle_check_small"></use></svg>
            <span>{{ __('ui.common.fields.options') }}</span>
          </h2>
        </div>
        <div class="fdx-c-card__body guest-summary__body" data-rail-summary="options"></div>
      </li>
      <li class="fdx-c-section-steps__item fdx-c-card-steps__item--incomplete-step guest-rail__item guest-summary__item" data-rail-step="6">
        <div class="fdx-c-card__header guest-summary__head">
          <h2 class="fdx-c-card__title guest-summary__title">
            <svg class="fdx-c-icon fdx-c-card__header__icon guest-summary__icon" aria-hidden="true" focusable="false"><use href="#status_circle_check_small"></use></svg>
            <span>{{ __('ui.common.fields.payment') }}</span>
          </h2>
        </div>
      </li>
    </ol>
  </div>

  <guest-shipping-accepted-payments class="guest-payments">
    <span class="guest-payments__label">{{ __('ui.public.guest_shipping.accepted_payment_methods') }}</span>
    <ul class="guest-payments__brands" aria-label="{{ __('ui.public.guest_shipping.accepted_payment_methods') }}">
      <li><span class="guest-payment-icon" role="img" aria-label="American Express"><svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#payment_amex_small"></use></svg></span></li>
      <li><span class="guest-payment-icon" role="img" aria-label="Diners Club"><svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#payment_diners_small"></use></svg></span></li>
      <li><span class="guest-payment-icon" role="img" aria-label="Discover"><svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#payment_discover_small"></use></svg></span></li>
      <li><span class="guest-payment-icon" role="img" aria-label="Mastercard"><svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#payment_mastercard_small"></use></svg></span></li>
      <li><span class="guest-payment-icon" role="img" aria-label="Visa"><svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#payment_visa_small"></use></svg></span></li>
    </ul>
    <p class="guest-login-prompt">If you're looking to 'Bill to an Account', please <a href="{{ route('portal.register') }}">create an account</a> or <a href="{{ route('portal.login') }}">log in</a></p>
  </guest-shipping-accepted-payments>
</aside>
