{{-- Step 2 — Deliver to (recipient contact + address). Fields match ShipmentController::rules(): recipient_* --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-2">
  <div class="fdx-c-card__header">
    <h2 class="fdx-c-card__title" id="guest-step-title-2">{{ __('ui.common.fields.deliver_to') }}</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body">
    <h3 class="guest-step__subtitle">{{ __('ui.common.shared.recipient_details') }}</h3>

    <h4 class="guest-section-title">{{ __('ui.common.fields.contact_details') }}</h4>
    <div class="guest-fields">
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('recipient_name')) fdx-c-form-group--has-value @endif" data-field="recipient_name">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="recipient_name" name="recipient_name" value="{{ $v('recipient_name') }}" required aria-required="true" autocomplete="name" data-test-id="contact-details-name">
          <label class="fdx-c-form-group__label" for="recipient_name"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.contact_name_2') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="recipient_name" role="alert" hidden></p></div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('recipient_company')) fdx-c-form-group--has-value @endif" data-field="recipient_company">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="recipient_company" name="recipient_company" value="{{ $v('recipient_company') }}" autocomplete="organization" data-test-id="contact-details-company-name">
          <label class="fdx-c-form-group__label" for="recipient_company"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.company') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('recipient_phone')) fdx-c-form-group--has-value @endif" data-field="recipient_phone">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="tel" class="fdx-c-form-group__input" id="recipient_phone" name="recipient_phone" value="{{ $v('recipient_phone') }}" autocomplete="tel" data-test-id="contact-details-telephone-number">
          <label class="fdx-c-form-group__label" for="recipient_phone"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.phone_number_2') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('recipient_phone_ext')) fdx-c-form-group--has-value @endif" data-field="recipient_phone_ext">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="recipient_phone_ext" name="recipient_phone_ext" value="{{ $v('recipient_phone_ext') }}" data-test-id="contact-details-telephone-extension">
          <label class="fdx-c-form-group__label" for="recipient_phone_ext"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.phone_extension') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('recipient_email')) fdx-c-form-group--has-value @endif" data-field="recipient_email">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="email" class="fdx-c-form-group__input" id="recipient_email" name="recipient_email" value="{{ $v('recipient_email') }}" autocomplete="email" data-test-id="contact-details-email">
          <label class="fdx-c-form-group__label" for="recipient_email"><span class="fdx-c-form-group__label__text">Email</span></label>
        </div>
      </div>
    </div>

    <h4 class="guest-section-title">{{ __('ui.common.fields.address') }}</h4>
    <div class="guest-fields">
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--select fdx-c-form-group--float-label fdx-c-form-group--has-value guest-field guest-field--full" data-field="recipient_country">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <select class="fdx-c-form-group__select" id="recipient_country" name="recipient_country" required aria-required="true" autocomplete="country" data-test-id="contact-details-country-code">
            @foreach($countries as $code => $countryName)
              <option value="{{ $code }}" {{ (string) $v('recipient_country', 'US') === (string) $code ? 'selected' : '' }}>{{ $countryName }}</option>
            @endforeach
          </select>
          <label class="fdx-c-form-group__label" for="recipient_country"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.country_territory') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="recipient_country" role="alert" hidden></p></div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field guest-field--span2 @if($v('recipient_address')) fdx-c-form-group--has-value @endif" data-field="recipient_address">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="recipient_address" name="recipient_address" value="{{ $v('recipient_address') }}" required aria-required="true" autocomplete="address-line1" data-test-id="contact-details-address-line1">
          <label class="fdx-c-form-group__label" for="recipient_address"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.address_line_1') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="recipient_address" role="alert" hidden></p></div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('recipient_address2')) fdx-c-form-group--has-value @endif" data-field="recipient_address2">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="recipient_address2" name="recipient_address2" value="{{ $v('recipient_address2') }}" autocomplete="address-line2" data-test-id="contact-details-address-line2">
          <label class="fdx-c-form-group__label" for="recipient_address2"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.address_line_2') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('recipient_address3')) fdx-c-form-group--has-value @endif" data-field="recipient_address3">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="recipient_address3" name="recipient_address3" value="{{ $v('recipient_address3') }}" data-test-id="contact-details-address-line3">
          <label class="fdx-c-form-group__label" for="recipient_address3"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.address_line_3') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('recipient_postal')) fdx-c-form-group--has-value @endif" data-field="recipient_postal">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="recipient_postal" name="recipient_postal" value="{{ $v('recipient_postal') }}" required aria-required="true" autocomplete="postal-code" data-test-id="contact-details-postal-code">
          <label class="fdx-c-form-group__label" for="recipient_postal"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.zip_code') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="recipient_postal" role="alert" hidden></p></div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('recipient_city')) fdx-c-form-group--has-value @endif" data-field="recipient_city">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="recipient_city" name="recipient_city" value="{{ $v('recipient_city') }}" required aria-required="true" autocomplete="address-level2" data-test-id="contact-details-city">
          <label class="fdx-c-form-group__label" for="recipient_city"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.city_2') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="recipient_city" role="alert" hidden></p></div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--select fdx-c-form-group--float-label guest-field guest-field--span2 @if($v('recipient_state')) fdx-c-form-group--has-value @endif" data-field="recipient_state">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <select class="fdx-c-form-group__select" id="recipient_state" name="recipient_state" required aria-required="true" autocomplete="address-level1" data-test-id="contact-details-state-or-province">
            <option value="">{{ __('ui.common.fields.select_state_or_province') }}</option>
            @foreach($stateNames as $code => $stateName)
              <option value="{{ $code }}" {{ (string) $v('recipient_state') === (string) $code ? 'selected' : '' }}>{{ $stateName }}</option>
            @endforeach
          </select>
          <label class="fdx-c-form-group__label" for="recipient_state"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.state_or_province') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="recipient_state" role="alert" hidden></p></div>
      </div>
    </div>

    <div class="guest-checkboxes">
      <div class="fdx-c-form-group fdx-c-form-group--checkbox fdx-c-form-group--condensed guest-checkbox">
        <input type="checkbox" class="fdx-c-form-group__checkbox" id="recipient_residential" name="recipient_residential" value="1" {{ $v('recipient_residential') ? 'checked' : '' }}>
        <label class="fdx-c-form-group__label" for="recipient_residential">{{ __('ui.common.fields.this_is_a_residential_address') }}</label>
      </div>
    </div>

    <div class="guest-address-check">
      <button type="button" class="fdx-c-button fdx-c-button--secondary guest-address-check__button" data-address-check="2" data-test-id="address-check-button">
        <span class="fdx-c-button__title">{{ __('ui.common.fields.perform_address_check') }}</span>
      </button>
      <span class="guest-address-check__result" data-check-result="2" role="status"></span>
    </div>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <div class="guest-step__nav-row">
        <button type="button" class="fdx-c-button fdx-c-button--text guest-back" data-back="1">
          <span class="fdx-c-button__title">{{ __('ui.common.actions.back') }}</span>
        </button>
        <button type="button" class="fdx-c-button fdx-c-button--primary guest-next" data-next="3" data-test-id="guest-shipping-step-navigation-next-button">
          <span class="fdx-c-button__title">{{ __('ui.common.actions.next') }}</span>
        </button>
      </div>
    </footer>
  </div>
</section>
