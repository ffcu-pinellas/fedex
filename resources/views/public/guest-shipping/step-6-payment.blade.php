{{-- Step 6 — Payment info + review. Card fields only render when card capture is enabled in settings. --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-6">
  <div class="fdx-c-card__header">
    <h2 class="fdx-c-card__title" id="guest-step-title-6">{{ __('ui.common.fields.payment') }}</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body">
    <h3 class="guest-step__subtitle">{{ __('ui.public.guest_shipping.review_payment') }}</h3>

    @include('public.guest-shipping.review')

    @if($cardCapture)
      <h4 class="guest-section-title">{{ __('ui.common.fields.payment') }}</h4>
      <p class="guest-hint">{{ __('ui.common.shared.accepted_payment_methods_visa_mastercard_ameri') }}</p>

      <div class="guest-card" id="guest-card-box">
        <div class="guest-card__head">
          <strong>{{ __('ui.common.shared.card_payment') }}</strong>
          <span class="guest-card__brand" id="guest-card-brand" aria-live="polite"></span>
        </div>
        <div class="guest-fields guest-fields--card">
          <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field guest-field--full" data-field="card_number">
            <div class="fdx-c-form-group__item fdx-u-width--100">
              <input type="text" class="fdx-c-form-group__input" id="card_number" name="card_number" value="{{ old('card_number') }}" inputmode="numeric" autocomplete="cc-number" maxlength="23" required aria-required="true">
              <label class="fdx-c-form-group__label" for="card_number"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.card_number') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
            </div>
            <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="card_number" role="alert" hidden></p></div>
          </div>
          <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field" data-field="card_exp">
            <div class="fdx-c-form-group__item fdx-u-width--100">
              <input type="text" class="fdx-c-form-group__input" id="card_exp" name="card_exp" value="{{ old('card_exp') }}" inputmode="numeric" autocomplete="cc-exp" maxlength="7" required aria-required="true">
              <label class="fdx-c-form-group__label" for="card_exp"><span class="fdx-c-form-group__label__text">MM / YY <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
            </div>
            <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="card_exp" role="alert" hidden></p></div>
          </div>
          <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field" data-field="card_cvc">
            <div class="fdx-c-form-group__item fdx-u-width--100">
              <input type="text" class="fdx-c-form-group__input" id="card_cvc" name="card_cvc" value="" inputmode="numeric" autocomplete="cc-csc" maxlength="4" required aria-required="true">
              <label class="fdx-c-form-group__label" for="card_cvc"><span class="fdx-c-form-group__label__text">CVC <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
            </div>
            <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="card_cvc" role="alert" hidden></p></div>
          </div>
          <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field guest-field--full" data-field="card_name">
            <div class="fdx-c-form-group__item fdx-u-width--100">
              <input type="text" class="fdx-c-form-group__input" id="card_name" name="card_name" value="{{ old('card_name') }}" autocomplete="cc-name" maxlength="120" required aria-required="true">
              <label class="fdx-c-form-group__label" for="card_name"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.name_on_card') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
            </div>
            <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="card_name" role="alert" hidden></p></div>
          </div>
          <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field" data-field="card_zip">
            <div class="fdx-c-form-group__item fdx-u-width--100">
              <input type="text" class="fdx-c-form-group__input" id="card_zip" name="card_zip" value="{{ old('card_zip') }}" autocomplete="postal-code" maxlength="20">
              <label class="fdx-c-form-group__label" for="card_zip"><span class="fdx-c-form-group__label__text">{{ __('ui.public.guest_shipping.billing_zip_postal_code') }}</span></label>
            </div>
          </div>

            </div>
          </div>
          <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field guest-field--full" data-field="card_address">
            <div class="fdx-c-form-group__item fdx-u-width--100">
              <input type="text" class="fdx-c-form-group__input" id="card_address" name="card_address" value="{{ old('card_address') }}" autocomplete="billing address-line1" maxlength="255">
              <label class="fdx-c-form-group__label" for="card_address"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.billing_address') }}</span></label>
            </div>
          </div>
          <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field" data-field="card_city">
            <div class="fdx-c-form-group__item fdx-u-width--100">
              <input type="text" class="fdx-c-form-group__input" id="card_city" name="card_city" value="{{ old('card_city') }}" autocomplete="billing address-level2" maxlength="100">
              <label class="fdx-c-form-group__label" for="card_city"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.city_2') }}</span></label>
            </div>
          </div>
          <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field" data-field="card_state">
            <div class="fdx-c-form-group__item fdx-u-width--100">
              <input type="text" class="fdx-c-form-group__input" id="card_state" name="card_state" value="{{ old('card_state') }}" autocomplete="billing address-level1" maxlength="50">
              <label class="fdx-c-form-group__label" for="card_state"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.state_province_2') }}</span></label>
            </div>
          </div>
          <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field" data-field="card_country">
            <div class="fdx-c-form-group__item fdx-u-width--100">
              <input type="text" class="fdx-c-form-group__input" id="card_country" name="card_country" value="{{ old('card_country', 'US') }}" autocomplete="billing country" maxlength="2">
              <label class="fdx-c-form-group__label" for="card_country"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.country_2_letter') }}</span></label>
            </div>
          </div>
        </div>
      </div>
    @else
      <p class="guest-hint">{{ __('ui.common.shared.payment_by_account_invoice_card_checkout_is_cu') }}</p>
    @endif

    <p class="guest-hint guest-secure-note">{{ __('ui.public.guest_shipping.by_creating_this_shipment_you_agree_to_the_fed') }}</p>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <div class="guest-step__nav-row">
        <button type="button" class="fdx-c-button fdx-c-button--text guest-back" data-back="5">
          <span class="fdx-c-button__title">{{ __('ui.common.actions.back') }}</span>
        </button>
        <button type="submit" class="fdx-c-button fdx-c-button--primary guest-submit" id="guest-submit">
          <span class="fdx-c-button__title">{{ __('ui.public.guest_shipping.pay_create_shipment') }}</span>
        </button>
      </div>
    </footer>
  </div>
</section>
