{{-- Step 1 — Ship from. Exact FedEx guest-shipping layout: stacked full-width float-label fields,
     "Your details", "Contact details" + "Address" blocks, residential checkbox, PERFORM ADDRESS CHECK,
     alternative billing checkbox and the orange NEXT button. Field names match ShipmentController::rules(): sender_* --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-1">
  <div class="fdx-c-card__header guest-step__header" data-test-id="step-header">
    <h2 class="fdx-c-card__title fdx-u-font-size--h2 fdx-u-text--normal fdx-u-text--light" id="guest-step-title-1">{{ __('ui.common.fields.ship_from') }}</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body" data-test-id="step-body">
    <h3 class="guest-step__subtitle">{{ __('ui.common.shared.your_details') }}</h3>

    <fieldset class="guest-fieldset">
      <legend class="fdx-u-visual-hidden">{{ __('ui.common.fields.ship_from') }}</legend>

      <h4 class="guest-form-section__title">{{ __('ui.common.fields.contact_details') }}</h4>
      <div class="guest-fields guest-fields--stack">
        @include('public.guest-shipping.field', ['name' => 'sender_name', 'label' => __('ui.common.fields.contact_name_2'), 'value' => $v('sender_name'), 'required' => true, 'testid' => 'contact-details-name', 'attrs' => ['autocomplete' => 'name', 'maxlength' => '255']])
        @include('public.guest-shipping.field', ['name' => 'sender_company', 'label' => __('ui.common.fields.company'), 'value' => $v('sender_company'), 'testid' => 'contact-details-company-name', 'attrs' => ['autocomplete' => 'organization', 'maxlength' => '120']])
        @include('public.guest-shipping.field', ['name' => 'sender_tax_id', 'label' => __('ui.public.guest_shipping.tax_id_eori_number'), 'value' => $v('sender_tax_id'), 'testid' => 'contact-details-tax-id', 'attrs' => ['maxlength' => '60']])
        @include('public.guest-shipping.field', ['name' => 'sender_phone', 'type' => 'tel', 'label' => __('ui.common.fields.phone_number_2'), 'value' => $v('sender_phone'), 'required' => true, 'prefix' => '+1', 'prefixKey' => 'sender', 'testid' => 'contact-details-telephone-number', 'attrs' => ['autocomplete' => 'tel', 'inputmode' => 'tel', 'maxlength' => '30']])
        @include('public.guest-shipping.field', ['name' => 'sender_phone_ext', 'label' => __('ui.common.fields.phone_extension'), 'value' => $v('sender_phone_ext'), 'testid' => 'contact-details-telephone-extension', 'attrs' => ['inputmode' => 'numeric', 'maxlength' => '12']])
        @include('public.guest-shipping.field', ['name' => 'sender_email', 'type' => 'email', 'label' => 'Email', 'value' => $v('sender_email'), 'required' => true, 'testid' => 'contact-details-email', 'attrs' => ['autocomplete' => 'email', 'maxlength' => '255']])
      </div>

      <h4 class="guest-form-section__title">{{ __('ui.common.fields.address') }}</h4>
      <div class="guest-fields guest-fields--stack">
        @include('public.guest-shipping.field', ['name' => 'sender_country', 'type' => 'select', 'label' => __('ui.common.fields.country_territory'), 'value' => $v('sender_country', 'US'), 'options' => $countries, 'required' => true, 'testid' => 'contact-details-country-code', 'attrs' => ['autocomplete' => 'country']])
        @include('public.guest-shipping.field', ['name' => 'sender_address', 'label' => __('ui.common.fields.address_line_1'), 'value' => $v('sender_address'), 'required' => true, 'testid' => 'contact-details-address-line1', 'attrs' => ['autocomplete' => 'address-line1', 'maxlength' => '255', 'data-address-suggest' => route('portal.ship.guest.address-suggest'), 'data-group' => 'sender', 'data-field-key' => 'address']])
        @include('public.guest-shipping.field', ['name' => 'sender_address2', 'label' => __('ui.common.fields.address_line_2'), 'value' => $v('sender_address2'), 'testid' => 'contact-details-address-line2', 'attrs' => ['autocomplete' => 'address-line2', 'maxlength' => '255']])
        @include('public.guest-shipping.field', ['name' => 'sender_address3', 'label' => __('ui.common.fields.address_line_3'), 'value' => $v('sender_address3'), 'testid' => 'contact-details-address-line3', 'attrs' => ['autocomplete' => 'address-line3', 'maxlength' => '255']])
        @include('public.guest-shipping.field', ['name' => 'sender_postal', 'label' => __('ui.common.fields.zip_code'), 'value' => $v('sender_postal'), 'required' => true, 'testid' => 'contact-details-postal-code', 'attrs' => ['autocomplete' => 'postal-code', 'maxlength' => '20', 'data-address-suggest' => route('portal.ship.guest.address-suggest'), 'data-group' => 'sender', 'data-field-key' => 'postal']])
        {{-- US keeps the state select; every other country gets a free-text State/Province/Region.
             Both inputs submit as sender_state; the inactive one is disabled so only one value is posted. --}}
        @include('public.guest-shipping.field', ['name' => 'sender_state', 'type' => 'select', 'label' => __('ui.common.fields.state_or_province'), 'value' => $v('sender_country', 'US') === 'US' ? $v('sender_state') : '', 'options' => $stateNames, 'emptyOption' => true, 'required' => true, 'testid' => 'contact-details-state-or-province', 'groupAttrs' => ['data-state-wrap' => 'sender', 'data-state-us' => '1'], 'attrs' => ['autocomplete' => 'address-level1', 'data-state-select' => 'sender', 'disabled' => $v('sender_country', 'US') !== 'US']])
        @include('public.guest-shipping.field', ['name' => 'sender_state', 'id' => 'sender_state_text', 'label' => __('ship.form.state_province_region'), 'value' => $v('sender_country', 'US') === 'US' ? '' : $v('sender_state'), 'required' => true, 'fieldHidden' => $v('sender_country', 'US') === 'US', 'testid' => 'contact-details-state-or-province-text', 'groupAttrs' => ['data-state-wrap' => 'sender', 'data-state-text-wrap' => '1'], 'attrs' => ['autocomplete' => 'address-level1', 'maxlength' => '100', 'data-state-text' => 'sender', 'disabled' => $v('sender_country', 'US') === 'US']])
        @include('public.guest-shipping.field', ['name' => 'sender_city', 'label' => __('ui.common.fields.city_2'), 'value' => $v('sender_city'), 'required' => true, 'chevron' => true, 'testid' => 'contact-details-city', 'attrs' => ['autocomplete' => 'address-level2', 'maxlength' => '100', 'role' => 'combobox', 'aria-autocomplete' => 'list', 'aria-expanded' => 'false', 'data-address-suggest' => route('portal.ship.guest.address-suggest'), 'data-group' => 'sender', 'data-field-key' => 'city']])
      </div>
    </fieldset>

    <div class="guest-check-row">
      <div class="fdx-c-form-group fdx-c-form-group--checkbox fdx-c-form-group--condensed guest-checkbox">
        <input type="checkbox" class="fdx-c-form-group__checkbox" id="sender_residential" name="sender_residential" value="1"@if($v('sender_residential')) checked @endif>
        <label class="fdx-c-form-group__label" for="sender_residential"><span>{{ __('ui.common.fields.this_is_a_residential_address') }}</span></label>
      </div>
    </div>

    <div class="guest-address-check" data-address-check-wrap="1"
         data-msg-verified="{{ __('ui.user.ship.address_check_complete_address_verified') }}"
         data-msg-incomplete="{{ __('ui.user.ship.address_incomplete_please_complete_the_require') }}">
      <button type="button" class="fdx-c-button fdx-c-button--text fdx-c-button--text-condensed guest-address-check__button" data-address-check="1" data-check-url="{{ route('portal.ship.guest.address-check') }}" data-test-id="address-check-button">
        <span class="fdx-c-button__title">PERFORM ADDRESS CHECK</span>
      </button>
      <span class="guest-help">
        <button type="button" class="guest-help__toggle" data-tooltip-toggle="address-check-tip" aria-label="What is an address check?" aria-expanded="false" aria-controls="address-check-tip">
          <svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#assistance_question_small"></use></svg>
        </button>
        <span class="guest-tooltip" id="address-check-tip" role="tooltip" hidden>We verify the address against FedEx delivery data and flag anything that may need correcting before you continue.</span>
      </span>
      <span class="guest-address-check__result" data-check-result="1" role="status" aria-live="polite"></span>
    </div>

    <div class="guest-check-row guest-check-row--alt">
      <div class="fdx-c-form-group fdx-c-form-group--checkbox fdx-c-form-group--condensed guest-checkbox">
        <input type="checkbox" class="fdx-c-form-group__checkbox" id="use_alt_billing" name="use_alt_billing" value="1" aria-controls="alt-billing-note" aria-expanded="{{ $v('use_alt_billing') ? 'true' : 'false' }}"@if($v('use_alt_billing')) checked @endif>
        <label class="fdx-c-form-group__label" for="use_alt_billing"><span>{{ __('ui.common.fields.use_alternative_address_for_billing') }}</span></label>
      </div>
      <p class="guest-hint guest-alt-billing-note" id="alt-billing-note"@if(! $v('use_alt_billing')) hidden @endif>You'll enter the billing address on the Payment step.</p>
    </div>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <button type="button" class="fdx-c-button fdx-c-button--primary guest-next" data-next="2" data-test-id="guest-shipping-step-navigation-next-button">
        <span class="fdx-c-button__title">NEXT</span>
      </button>
    </footer>
  </div>
</section>
