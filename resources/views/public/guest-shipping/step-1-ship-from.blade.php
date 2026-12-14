{{-- Step 1 — Ship from (sender contact + address). Fields match ShipmentController::rules(): sender_* --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-1">
  <div class="fdx-c-card__header">
    <h2 class="fdx-c-card__title" id="guest-step-title-1">{{ __('ui.common.fields.ship_from') }}</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body">
    <h3 class="guest-step__subtitle">{{ __('ui.common.shared.your_details') }}</h3>

    <h4 class="guest-section-title">{{ __('ui.common.fields.contact_details') }}</h4>
    <div class="guest-fields">
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('sender_name')) fdx-c-form-group--has-value @endif" data-field="sender_name">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="sender_name" name="sender_name" value="{{ $v('sender_name') }}" required aria-required="true" autocomplete="name" data-test-id="contact-details-name">
          <label class="fdx-c-form-group__label" for="sender_name"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.contact_name_2') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="sender_name" role="alert" hidden></p></div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('sender_company')) fdx-c-form-group--has-value @endif" data-field="sender_company">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="sender_company" name="sender_company" value="{{ $v('sender_company') }}" autocomplete="organization" data-test-id="contact-details-company-name">
          <label class="fdx-c-form-group__label" for="sender_company"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.company') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('sender_tax_id')) fdx-c-form-group--has-value @endif" data-field="sender_tax_id">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="sender_tax_id" name="sender_tax_id" value="{{ $v('sender_tax_id') }}" data-test-id="contact-details-tax-id">
          <label class="fdx-c-form-group__label" for="sender_tax_id"><span class="fdx-c-form-group__label__text">{{ __('ui.public.guest_shipping.tax_id_eori_number') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('sender_phone')) fdx-c-form-group--has-value @endif" data-field="sender_phone">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="tel" class="fdx-c-form-group__input" id="sender_phone" name="sender_phone" value="{{ $v('sender_phone') }}" required aria-required="true" autocomplete="tel" data-test-id="contact-details-telephone-number">
          <label class="fdx-c-form-group__label" for="sender_phone"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.phone_number_2') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="sender_phone" role="alert" hidden></p></div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('sender_phone_ext')) fdx-c-form-group--has-value @endif" data-field="sender_phone_ext">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="sender_phone_ext" name="sender_phone_ext" value="{{ $v('sender_phone_ext') }}" data-test-id="contact-details-telephone-extension">
          <label class="fdx-c-form-group__label" for="sender_phone_ext"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.phone_extension') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('sender_email')) fdx-c-form-group--has-value @endif" data-field="sender_email">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="email" class="fdx-c-form-group__input" id="sender_email" name="sender_email" value="{{ $v('sender_email') }}" required aria-required="true" autocomplete="email" data-test-id="contact-details-email">
          <label class="fdx-c-form-group__label" for="sender_email"><span class="fdx-c-form-group__label__text">Email <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="sender_email" role="alert" hidden></p></div>
      </div>
    </div>

    <h4 class="guest-section-title">{{ __('ui.common.fields.address') }}</h4>
    <div class="guest-fields">
      <div class="guest-field guest-field--full">
        <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--select fdx-c-form-group--float-label fdx-c-form-group--has-value" data-field="sender_country">
          <div class="fdx-c-form-group__item fdx-u-width--100">
            <select class="fdx-c-form-group__select" id="sender_country" name="sender_country" required aria-required="true" autocomplete="country" data-test-id="contact-details-country-code">
              @foreach($countries as $code => $countryName)
                <option value="{{ $code }}" {{ (string) $v('sender_country', 'US') === (string) $code ? 'selected' : '' }}>{{ $countryName }}</option>
              @endforeach
            </select>
            <label class="fdx-c-form-group__label" for="sender_country"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.country_territory') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
          </div>
          <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="sender_country" role="alert" hidden></p></div>
        </div>
      </div>
      <div class="guest-field guest-field--span2">
        <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('sender_address')) fdx-c-form-group--has-value @endif" data-field="sender_address">
          <div class="fdx-c-form-group__item fdx-u-width--100">
            <input type="text" class="fdx-c-form-group__input" id="sender_address" name="sender_address" value="{{ $v('sender_address') }}" required aria-required="true" autocomplete="address-line1" data-test-id="contact-details-address-line1">
            <label class="fdx-c-form-group__label" for="sender_address"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.address_line_1') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
          </div>
          <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="sender_address" role="alert" hidden></p></div>
        </div>
      </div>
      <div class="guest-field">
        <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label @if($v('sender_address2')) fdx-c-form-group--has-value @endif" data-field="sender_address2">
          <div class="fdx-c-form-group__item fdx-u-width--100">
            <input type="text" class="fdx-c-form-group__input" id="sender_address2" name="sender_address2" value="{{ $v('sender_address2') }}" autocomplete="address-line2" data-test-id="contact-details-address-line2">
            <label class="fdx-c-form-group__label" for="sender_address2"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.address_line_2') }}</span></label>
          </div>
        </div>
      </div>
      <div class="guest-field">
        <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label @if($v('sender_address3')) fdx-c-form-group--has-value @endif" data-field="sender_address3">
          <div class="fdx-c-form-group__item fdx-u-width--100">
            <input type="text" class="fdx-c-form-group__input" id="sender_address3" name="sender_address3" value="{{ $v('sender_address3') }}" data-test-id="contact-details-address-line3">
            <label class="fdx-c-form-group__label" for="sender_address3"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.address_line_3') }}</span></label>
          </div>
        </div>
      </div>
      <div class="guest-field">
        <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label @if($v('sender_postal')) fdx-c-form-group--has-value @endif" data-field="sender_postal">
          <div class="fdx-c-form-group__item fdx-u-width--100">
            <input type="text" class="fdx-c-form-group__input" id="sender_postal" name="sender_postal" value="{{ $v('sender_postal') }}" required aria-required="true" autocomplete="postal-code" data-test-id="contact-details-postal-code">
            <label class="fdx-c-form-group__label" for="sender_postal"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.zip_code') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
          </div>
          <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="sender_postal" role="alert" hidden></p></div>
        </div>
      </div>
      <div class="guest-field">
        <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label @if($v('sender_city')) fdx-c-form-group--has-value @endif" data-field="sender_city">
          <div class="fdx-c-form-group__item fdx-u-width--100">
            <input type="text" class="fdx-c-form-group__input" id="sender_city" name="sender_city" value="{{ $v('sender_city') }}" required aria-required="true" autocomplete="address-level2" data-test-id="contact-details-city">
            <label class="fdx-c-form-group__label" for="sender_city"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.city_2') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
          </div>
          <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="sender_city" role="alert" hidden></p></div>
        </div>
      </div>
      <div class="guest-field guest-field--span2">
        <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--select fdx-c-form-group--float-label @if($v('sender_state')) fdx-c-form-group--has-value @endif" data-field="sender_state">
          <div class="fdx-c-form-group__item fdx-u-width--100">
            <select class="fdx-c-form-group__select" id="sender_state" name="sender_state" required aria-required="true" autocomplete="address-level1" data-test-id="contact-details-state-or-province">
              <option value="">{{ __('ui.common.fields.select_state_or_province') }}</option>
              @foreach($stateNames as $code => $stateName)
                <option value="{{ $code }}" {{ (string) $v('sender_state') === (string) $code ? 'selected' : '' }}>{{ $stateName }}</option>
              @endforeach
            </select>
            <label class="fdx-c-form-group__label" for="sender_state"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.state_or_province') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
          </div>
          <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="sender_state" role="alert" hidden></p></div>
        </div>
      </div>
    </div>

    <div class="guest-checkboxes">
      <div class="fdx-c-form-group fdx-c-form-group--checkbox fdx-c-form-group--condensed guest-checkbox">
        <input type="checkbox" class="fdx-c-form-group__checkbox" id="sender_residential" name="sender_residential" value="1" {{ $v('sender_residential') ? 'checked' : '' }}>
        <label class="fdx-c-form-group__label" for="sender_residential">{{ __('ui.common.fields.this_is_a_residential_address') }}</label>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--checkbox fdx-c-form-group--condensed guest-checkbox">
        <input type="checkbox" class="fdx-c-form-group__checkbox" id="use_alt_billing" name="use_alt_billing" value="1" {{ $v('use_alt_billing') ? 'checked' : '' }}>
        <label class="fdx-c-form-group__label" for="use_alt_billing">{{ __('ui.common.fields.use_alternative_address_for_billing') }}</label>
      </div>
    </div>

    <div class="guest-address-check">
      <button type="button" class="fdx-c-button fdx-c-button--secondary guest-address-check__button" data-address-check="1" data-test-id="address-check-button">
        <span class="fdx-c-button__title">{{ __('ui.common.fields.perform_address_check') }}</span>
      </button>
      <span class="guest-address-check__result" data-check-result="1" role="status"></span>
    </div>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <div class="guest-step__nav-row">
        <span class="guest-step__nav-spacer" aria-hidden="true"></span>
        <button type="button" class="fdx-c-button fdx-c-button--primary guest-next" data-next="2" data-test-id="guest-shipping-step-navigation-next-button">
          <span class="fdx-c-button__title">{{ __('ui.common.actions.next') }}</span>
        </button>
      </div>
    </footer>
  </div>
</section>
