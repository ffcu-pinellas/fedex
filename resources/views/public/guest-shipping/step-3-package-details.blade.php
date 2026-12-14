{{-- Step 3 — Package details. Fields match ShipmentController::rules(): weight_kg, packages, dimensions, contents, declared value, photo --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-3">
  <div class="fdx-c-card__header">
    <h2 class="fdx-c-card__title" id="guest-step-title-3">{{ __('ui.common.fields.package_details') }}</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body">
    <h3 class="guest-step__subtitle">{{ __('ui.public.guest_shipping.tell_us_about_your_package') }}</h3>
    <p class="guest-hint">{{ __('ui.common.shared.dimensions_are_used_for_the_volumetric_rate_wh') }}</p>

    <h4 class="guest-section-title">{{ __('ui.public.guest_shipping.weight_dimensions') }}</h4>
    <div class="guest-fields">
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('weight_kg')) fdx-c-form-group--has-value @endif" data-field="weight_kg">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="number" class="fdx-c-form-group__input" id="weight_kg" name="weight_kg" value="{{ $v('weight_kg', '2') }}" step="0.01" min="0.01" required aria-required="true" inputmode="decimal">
          <label class="fdx-c-form-group__label" for="weight_kg"><span class="fdx-c-form-group__label__text">{{ __('ui.public.guest_shipping.weight_kg') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="weight_kg" role="alert" hidden></p></div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('packages')) fdx-c-form-group--has-value @endif" data-field="packages">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="number" class="fdx-c-form-group__input" id="packages" name="packages" value="{{ $v('packages', '1') }}" min="1" max="100" step="1" inputmode="numeric">
          <label class="fdx-c-form-group__label" for="packages"><span class="fdx-c-form-group__label__text">{{ __('ui.common.fields.packages') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('declared_value')) fdx-c-form-group--has-value @endif" data-field="declared_value">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="number" class="fdx-c-form-group__input" id="declared_value" name="declared_value" value="{{ $v('declared_value') }}" step="0.01" min="0" inputmode="decimal">
          <label class="fdx-c-form-group__label" for="declared_value"><span class="fdx-c-form-group__label__text">Declared value ($)</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('length_cm')) fdx-c-form-group--has-value @endif" data-field="length_cm">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="number" class="fdx-c-form-group__input" id="length_cm" name="length_cm" value="{{ $v('length_cm') }}" step="0.01" min="0" inputmode="decimal">
          <label class="fdx-c-form-group__label" for="length_cm"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.length_cm') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('width_cm')) fdx-c-form-group--has-value @endif" data-field="width_cm">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="number" class="fdx-c-form-group__input" id="width_cm" name="width_cm" value="{{ $v('width_cm') }}" step="0.01" min="0" inputmode="decimal">
          <label class="fdx-c-form-group__label" for="width_cm"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.width_cm') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('height_cm')) fdx-c-form-group--has-value @endif" data-field="height_cm">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="number" class="fdx-c-form-group__input" id="height_cm" name="height_cm" value="{{ $v('height_cm') }}" step="0.01" min="0" inputmode="decimal">
          <label class="fdx-c-form-group__label" for="height_cm"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.height_cm') }}</span></label>
        </div>
      </div>
    </div>

    <h4 class="guest-section-title">{{ __('ui.common.fields.contents') }}</h4>
    <div class="guest-fields">
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--select fdx-c-form-group--float-label fdx-c-form-group--has-value guest-field guest-field--span2" data-field="contents_type">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <select class="fdx-c-form-group__select" id="contents_type" name="contents_type" required aria-required="true">
            @foreach($contentsOptions as $code => $label)
              <option value="{{ $code }}" {{ (string) $v('contents_type', 'merchandise') === (string) $code ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
          </select>
          <label class="fdx-c-form-group__label" for="contents_type"><span class="fdx-c-form-group__label__text">{{ __('ui.public.guest_shipping.content_type') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="contents_type" role="alert" hidden></p></div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field guest-field--full @if($v('contents_detail')) fdx-c-form-group--has-value @endif" id="contents-other" data-field="contents_detail" @if($v('contents_type') !== 'other') hidden @endif>
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="contents_detail" name="contents_detail" value="{{ $v('contents_detail') }}" maxlength="255" data-test-id="contents-detail">
          <label class="fdx-c-form-group__label" for="contents_detail"><span class="fdx-c-form-group__label__text">{{ __('ui.public.guest_shipping.please_describe_the_contents') }} <abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">{{ __('ui.public.guest_shipping.required') }}</span></span></label>
        </div>
        <div class="fdx-c-form-group__message-container"><p class="guest-field__error" data-error-for="contents_detail" role="alert" hidden></p></div>
      </div>
    </div>

    <h4 class="guest-section-title">{{ __('ui.public.guest_shipping.package_photo_optional') }}</h4>
    <label class="guest-upload-label" for="package_photo">{{ __('ui.public.guest_shipping.upload_a_photo_of_your_package') }}</label>
    <input type="file" class="guest-upload" id="package_photo" name="package_photo" accept="image/*" aria-describedby="photo-help">
    <p class="guest-hint" id="photo-help">{{ __('ui.common.shared.jpg_or_png_helps_our_team_verify_packing_befor') }}</p>
    <img id="package-photo-preview" class="guest-upload-preview" alt="{{ __('ui.public.guest_shipping.package_photo_preview') }}" hidden>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <div class="guest-step__nav-row">
        <button type="button" class="fdx-c-button fdx-c-button--text guest-back" data-back="2">
          <span class="fdx-c-button__title">{{ __('ui.common.actions.back') }}</span>
        </button>
        <button type="button" class="fdx-c-button fdx-c-button--primary guest-next" data-next="4" data-test-id="guest-shipping-step-navigation-next-button">
          <span class="fdx-c-button__title">{{ __('ui.common.actions.next') }}</span>
        </button>
      </div>
    </footer>
  </div>
</section>
