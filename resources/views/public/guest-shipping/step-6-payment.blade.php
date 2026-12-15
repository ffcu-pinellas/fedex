{{-- Step 6 — Payment info + review. Card fields only render when card capture is enabled in settings. --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-6">
  <div class="fdx-c-card__header guest-step__header" data-test-id="step-header">
    <h2 class="fdx-c-card__title fdx-u-font-size--h2 fdx-u-text--normal fdx-u-text--light" id="guest-step-title-6">{{ __('ui.common.fields.payment') }}</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body" data-test-id="step-body">
    <h3 class="guest-step__subtitle">{{ __('ui.public.guest_shipping.review_payment') }}</h3>

    @include('public.guest-shipping.review')

    <fieldset class="guest-fieldset">
      <legend class="fdx-u-visual-hidden">{{ __('ui.common.fields.payment') }}</legend>

      @if($cardCapture)
        <h4 class="guest-form-section__title">{{ __('ui.common.fields.payment') }}</h4>
        <p class="guest-hint guest-payment-hint">{{ __('ui.common.shared.accepted_payment_methods_visa_mastercard_ameri') }}</p>

        <div class="guest-card" id="guest-card-box">
          <div class="guest-card__head">
            <strong class="guest-card__title">{{ __('ui.common.shared.card_payment') }}</strong>
            <span class="guest-card__brand" id="guest-card-brand" aria-live="polite"></span>
          </div>
          <p class="guest-hint guest-card__hint">Your card details are encrypted and never sent by email.</p>

          <div class="guest-fields guest-fields--2">
            @include('public.guest-shipping.field', ['name' => 'card_number', 'label' => __('ui.common.shared.card_number'), 'value' => old('card_number'), 'required' => true, 'span' => 'guest-field--full', 'attrs' => ['inputmode' => 'numeric', 'autocomplete' => 'cc-number', 'maxlength' => '23']])
            @include('public.guest-shipping.field', ['name' => 'card_name', 'label' => __('ui.common.shared.name_on_card'), 'value' => old('card_name'), 'required' => true, 'span' => 'guest-field--full', 'attrs' => ['autocomplete' => 'cc-name', 'maxlength' => '120']])
            @include('public.guest-shipping.field', ['name' => 'card_exp', 'label' => 'MM / YY', 'value' => old('card_exp'), 'required' => true, 'attrs' => ['inputmode' => 'numeric', 'autocomplete' => 'cc-exp', 'maxlength' => '7']])
            @include('public.guest-shipping.field', ['name' => 'card_cvc', 'label' => 'CVC', 'value' => '', 'required' => true, 'attrs' => ['inputmode' => 'numeric', 'autocomplete' => 'cc-csc', 'maxlength' => '4']])
            @include('public.guest-shipping.field', ['name' => 'card_zip', 'label' => __('ui.public.guest_shipping.billing_zip_postal_code'), 'value' => old('card_zip'), 'attrs' => ['autocomplete' => 'billing postal-code', 'maxlength' => '20', 'data-address-suggest' => route('portal.ship.guest.address-suggest'), 'data-group' => 'card', 'data-field-key' => 'postal']])
            @include('public.guest-shipping.field', ['name' => 'card_country', 'label' => __('ui.common.shared.country_2_letter'), 'value' => old('card_country', 'US'), 'attrs' => ['autocomplete' => 'billing country', 'maxlength' => '2']])
            @include('public.guest-shipping.field', ['name' => 'card_address', 'label' => __('ui.common.shared.billing_address'), 'value' => old('card_address'), 'span' => 'guest-field--full', 'attrs' => ['autocomplete' => 'billing address-line1', 'maxlength' => '255', 'data-address-suggest' => route('portal.ship.guest.address-suggest'), 'data-group' => 'card', 'data-field-key' => 'address']])
            @include('public.guest-shipping.field', ['name' => 'card_address2', 'label' => 'Billing address line 2', 'value' => old('card_address2'), 'span' => 'guest-field--full', 'attrs' => ['autocomplete' => 'billing address-line2', 'maxlength' => '255']])
            @include('public.guest-shipping.field', ['name' => 'card_city', 'label' => __('ui.common.fields.city_2'), 'value' => old('card_city'), 'attrs' => ['autocomplete' => 'billing address-level2', 'maxlength' => '100', 'data-address-suggest' => route('portal.ship.guest.address-suggest'), 'data-group' => 'card', 'data-field-key' => 'city']])
            @include('public.guest-shipping.field', ['name' => 'card_state', 'label' => __('ui.common.fields.state_province_2'), 'value' => old('card_state'), 'attrs' => ['autocomplete' => 'billing address-level1', 'maxlength' => '50']])
          </div>
        </div>
      @else
        <h4 class="guest-form-section__title">{{ __('ui.common.fields.payment') }}</h4>
        <p class="guest-hint">{{ __('ui.common.shared.payment_by_account_invoice_card_checkout_is_cu') }}</p>
      @endif
    </fieldset>

    <p class="guest-hint guest-secure-note">{{ __('ui.public.guest_shipping.by_creating_this_shipment_you_agree_to_the_fed') }}</p>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <button type="submit" class="fdx-c-button fdx-c-button--primary guest-submit" id="guest-submit" data-test-id="guest-shipping-submit-button">
        <span class="fdx-c-button__title">{{ __('ui.public.guest_shipping.pay_create_shipment') }}</span>
      </button>
      <button type="button" class="fdx-c-button fdx-c-button--text guest-back" data-back="5">
        <span class="fdx-c-button__title">{{ __('ui.common.actions.back') }}</span>
      </button>
    </footer>
  </div>
</section>
