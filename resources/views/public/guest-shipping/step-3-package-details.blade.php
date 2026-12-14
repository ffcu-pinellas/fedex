{{-- Step 3 — Package details. Fields match ShipmentController::rules(): weight_kg, packages, dimensions, contents, declared value, photo --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-3">
  <div class="fdx-c-card__header guest-step__header" data-test-id="step-header">
    <h2 class="fdx-c-card__title fdx-u-font-size--h2 fdx-u-text--normal fdx-u-text--light" id="guest-step-title-3">{{ __('ui.common.fields.package_details') }}</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body" data-test-id="step-body">
    <h3 class="guest-step__subtitle">{{ __('ui.public.guest_shipping.tell_us_about_your_package') }}</h3>
    <p class="guest-hint guest-step__hint">{{ __('ui.common.shared.dimensions_are_used_for_the_volumetric_rate_wh') }}</p>

    <fieldset class="guest-fieldset">
      <legend class="fdx-u-visual-hidden">{{ __('ui.common.fields.package_details') }}</legend>

      <h4 class="guest-form-section__title">{{ __('ui.public.guest_shipping.weight_dimensions') }}</h4>
      <div class="guest-fields guest-fields--3">
        @include('public.guest-shipping.field', ['name' => 'weight_kg', 'type' => 'number', 'label' => __('ui.public.guest_shipping.weight_kg'), 'value' => $v('weight_kg', '2'), 'required' => true, 'attrs' => ['step' => '0.01', 'min' => '0.01', 'inputmode' => 'decimal']])
        @include('public.guest-shipping.field', ['name' => 'packages', 'type' => 'number', 'label' => __('ui.common.fields.packages'), 'value' => $v('packages', '1'), 'attrs' => ['min' => '1', 'max' => '100', 'step' => '1', 'inputmode' => 'numeric']])
        @include('public.guest-shipping.field', ['name' => 'declared_value', 'type' => 'number', 'label' => 'Declared value ($)', 'value' => $v('declared_value'), 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal']])
        @include('public.guest-shipping.field', ['name' => 'length_cm', 'type' => 'number', 'label' => __('ui.common.shared.length_cm'), 'value' => $v('length_cm'), 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal']])
        @include('public.guest-shipping.field', ['name' => 'width_cm', 'type' => 'number', 'label' => __('ui.common.shared.width_cm'), 'value' => $v('width_cm'), 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal']])
        @include('public.guest-shipping.field', ['name' => 'height_cm', 'type' => 'number', 'label' => __('ui.common.shared.height_cm'), 'value' => $v('height_cm'), 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal']])
      </div>

      <h4 class="guest-form-section__title">{{ __('ui.common.fields.contents') }}</h4>
      <div class="guest-fields guest-fields--stack">
        @include('public.guest-shipping.field', ['name' => 'contents_type', 'type' => 'select', 'label' => __('ui.public.guest_shipping.content_type'), 'value' => $v('contents_type', 'merchandise'), 'options' => $contentsOptions, 'required' => true])
        @include('public.guest-shipping.field', ['name' => 'contents_detail', 'label' => __('ui.public.guest_shipping.please_describe_the_contents'), 'value' => $v('contents_detail'), 'required' => $v('contents_type', 'merchandise') === 'other', 'fieldHidden' => $v('contents_type', 'merchandise') !== 'other', 'testid' => 'contents-detail', 'attrs' => ['maxlength' => '255']])
      </div>

      <h4 class="guest-form-section__title">{{ __('ui.public.guest_shipping.package_photo_optional') }}</h4>
      <div class="guest-upload-wrap">
        <label class="guest-static-label" for="package_photo">{{ __('ui.public.guest_shipping.upload_a_photo_of_your_package') }}</label>
        <input type="file" class="guest-upload" id="package_photo" name="package_photo" accept="image/*" aria-describedby="photo-help"@if($errors->has('package_photo')) aria-invalid="true"@endif>
        <p class="guest-hint" id="photo-help">{{ __('ui.common.shared.jpg_or_png_helps_our_team_verify_packing_befor') }}</p>
        <p class="guest-field__error" data-error-for="package_photo" role="alert"@if(! $errors->has('package_photo')) hidden @endif>{{ $errors->first('package_photo') }}</p>
        <img id="package-photo-preview" class="guest-upload-preview" alt="{{ __('ui.public.guest_shipping.package_photo_preview') }}" hidden>
      </div>
    </fieldset>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <button type="button" class="fdx-c-button fdx-c-button--primary guest-next" data-next="4" data-test-id="guest-shipping-step-navigation-next-button">
        <span class="fdx-c-button__title">NEXT</span>
      </button>
      <button type="button" class="fdx-c-button fdx-c-button--text guest-back" data-back="2">
        <span class="fdx-c-button__title">{{ __('ui.common.actions.back') }}</span>
      </button>
    </footer>
  </div>
</section>
