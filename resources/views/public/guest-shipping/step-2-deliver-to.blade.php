{{-- Step 2 — Deliver to. Same FedEx card + stacked float-label design as Ship from.
     Field names match ShipmentController::rules(): recipient_* --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-2">
  <div class="fdx-c-card__header guest-step__header" data-test-id="step-header">
    <h2 class="fdx-c-card__title fdx-u-font-size--h2 fdx-u-text--normal fdx-u-text--light" id="guest-step-title-2">{{ __('ui.common.fields.deliver_to') }}</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body" data-test-id="step-body">
    <h3 class="guest-step__subtitle">{{ __('ui.common.shared.recipient_details') }}</h3>

    <fieldset class="guest-fieldset">
      <legend class="fdx-u-visual-hidden">{{ __('ui.common.fields.deliver_to') }}</legend>

      <h4 class="guest-form-section__title">{{ __('ui.common.fields.contact_details') }}</h4>
      <div class="guest-fields guest-fields--stack">
        @include('public.guest-shipping.field', ['name' => 'recipient_name', 'label' => __('ui.common.fields.contact_name_2'), 'value' => $v('recipient_name'), 'required' => true, 'testid' => 'contact-details-name', 'attrs' => ['autocomplete' => 'name', 'maxlength' => '255']])
        @include('public.guest-shipping.field', ['name' => 'recipient_company', 'label' => __('ui.common.fields.company'), 'value' => $v('recipient_company'), 'testid' => 'contact-details-company-name', 'attrs' => ['autocomplete' => 'organization', 'maxlength' => '120']])
        @include('public.guest-shipping.field', ['name' => 'recipient_phone', 'type' => 'tel', 'label' => __('ui.common.fields.phone_number_2'), 'value' => $v('recipient_phone'), 'prefix' => '+1', 'prefixKey' => 'recipient', 'testid' => 'contact-details-telephone-number', 'attrs' => ['autocomplete' => 'tel', 'inputmode' => 'tel', 'maxlength' => '30']])
        @include('public.guest-shipping.field', ['name' => 'recipient_phone_ext', 'label' => __('ui.common.fields.phone_extension'), 'value' => $v('recipient_phone_ext'), 'testid' => 'contact-details-telephone-extension', 'attrs' => ['inputmode' => 'numeric', 'maxlength' => '12']])
        @include('public.guest-shipping.field', ['name' => 'recipient_email', 'type' => 'email', 'label' => 'Email', 'value' => $v('recipient_email'), 'testid' => 'contact-details-email', 'attrs' => ['autocomplete' => 'email', 'maxlength' => '255']])
      </div>

      <h4 class="guest-form-section__title">{{ __('ui.common.fields.address') }}</h4>
      <div class="guest-fields guest-fields--stack">
        @include('public.guest-shipping.field', ['name' => 'recipient_country', 'type' => 'select', 'label' => __('ui.common.fields.country_territory'), 'value' => $v('recipient_country', 'US'), 'options' => $countries, 'required' => true, 'testid' => 'contact-details-country-code', 'attrs' => ['autocomplete' => 'country']])
        @include('public.guest-shipping.field', ['name' => 'recipient_address', 'label' => __('ui.common.fields.address_line_1'), 'value' => $v('recipient_address'), 'required' => true, 'testid' => 'contact-details-address-line1', 'attrs' => ['autocomplete' => 'address-line1', 'maxlength' => '255', 'data-address-suggest' => route('portal.ship.guest.address-suggest'), 'data-group' => 'recipient', 'data-field-key' => 'address']])
        @include('public.guest-shipping.field', ['name' => 'recipient_address2', 'label' => __('ui.common.fields.address_line_2'), 'value' => $v('recipient_address2'), 'testid' => 'contact-details-address-line2', 'attrs' => ['autocomplete' => 'address-line2', 'maxlength' => '255']])
        @include('public.guest-shipping.field', ['name' => 'recipient_address3', 'label' => __('ui.common.fields.address_line_3'), 'value' => $v('recipient_address3'), 'testid' => 'contact-details-address-line3', 'attrs' => ['autocomplete' => 'address-line3', 'maxlength' => '255']])
        @include('public.guest-shipping.field', ['name' => 'recipient_postal', 'label' => __('ui.common.fields.zip_code'), 'value' => $v('recipient_postal'), 'required' => true, 'testid' => 'contact-details-postal-code', 'attrs' => ['autocomplete' => 'postal-code', 'maxlength' => '20', 'data-address-suggest' => route('portal.ship.guest.address-suggest'), 'data-group' => 'recipient', 'data-field-key' => 'postal']])
        {{-- US keeps the state select; every other country gets a free-text State/Province/Region.
             Both inputs submit as recipient_state; the inactive one is disabled so only one value is posted. --}}
        @include('public.guest-shipping.field', ['name' => 'recipient_state', 'type' => 'select', 'label' => __('ui.common.fields.state_or_province'), 'value' => $v('recipient_country', 'US') === 'US' ? $v('recipient_state') : '', 'options' => $stateNames, 'emptyOption' => true, 'required' => true, 'testid' => 'contact-details-state-or-province', 'groupAttrs' => ['data-state-wrap' => 'recipient', 'data-state-us' => '1'], 'attrs' => ['autocomplete' => 'address-level1', 'data-state-select' => 'recipient', 'disabled' => $v('recipient_country', 'US') !== 'US']])
        @include('public.guest-shipping.field', ['name' => 'recipient_state', 'id' => 'recipient_state_text', 'label' => __('ship.form.state_province_region'), 'value' => $v('recipient_country', 'US') === 'US' ? '' : $v('recipient_state'), 'required' => true, 'fieldHidden' => $v('recipient_country', 'US') === 'US', 'testid' => 'contact-details-state-or-province-text', 'groupAttrs' => ['data-state-wrap' => 'recipient', 'data-state-text-wrap' => '1'], 'attrs' => ['autocomplete' => 'address-level1', 'maxlength' => '100', 'data-state-text' => 'recipient', 'disabled' => $v('recipient_country', 'US') === 'US']])
        @include('public.guest-shipping.field', ['name' => 'recipient_city', 'label' => __('ui.common.fields.city_2'), 'value' => $v('recipient_city'), 'required' => true, 'chevron' => true, 'testid' => 'contact-details-city', 'attrs' => ['autocomplete' => 'address-level2', 'maxlength' => '100', 'role' => 'combobox', 'aria-autocomplete' => 'list', 'aria-expanded' => 'false', 'data-address-suggest' => route('portal.ship.guest.address-suggest'), 'data-group' => 'recipient', 'data-field-key' => 'city']])
      </div>
    </fieldset>

    <div class="guest-check-row">
      <div class="fdx-c-form-group fdx-c-form-group--checkbox fdx-c-form-group--condensed guest-checkbox">
        <input type="checkbox" class="fdx-c-form-group__checkbox" id="recipient_residential" name="recipient_residential" value="1"@if($v('recipient_residential')) checked @endif>
        <label class="fdx-c-form-group__label" for="recipient_residential"><span>{{ __('ui.common.fields.this_is_a_residential_address') }}</span></label>
      </div>
    </div>

    <div class="guest-address-check" data-address-check-wrap="2"
         data-msg-verified="{{ __('ui.user.ship.address_check_complete_address_verified') }}"
         data-msg-incomplete="{{ __('ui.user.ship.address_incomplete_please_complete_the_require') }}">
      <button type="button" class="fdx-c-button fdx-c-button--text fdx-c-button--text-condensed guest-address-check__button" data-address-check="2" data-check-url="{{ route('portal.ship.guest.address-check') }}" data-test-id="address-check-button">
        <span class="fdx-c-button__title">PERFORM ADDRESS CHECK</span>
      </button>
      <span class="guest-help">
        <button type="button" class="guest-help__toggle" data-tooltip-toggle="recipient-address-check-tip" aria-label="What is an address check?" aria-expanded="false" aria-controls="recipient-address-check-tip">
          <svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#assistance_question_small"></use></svg>
        </button>
        <span class="guest-tooltip" id="recipient-address-check-tip" role="tooltip" hidden>We verify the address against FedEx delivery data and flag anything that may need correcting before you continue.</span>
      </span>
      <span class="guest-address-check__result" data-check-result="2" role="status" aria-live="polite"></span>
    </div>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <button type="button" class="fdx-c-button fdx-c-button--primary guest-next" data-next="3" data-test-id="guest-shipping-step-navigation-next-button">
        <span class="fdx-c-button__title">NEXT</span>
      </button>
      <button type="button" class="fdx-c-button fdx-c-button--text guest-back" data-back="1">
        <span class="fdx-c-button__title">{{ __('ui.common.actions.back') }}</span>
      </button>
    </footer>
  </div>
</section>
