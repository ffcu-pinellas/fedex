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

      <div id="guest-package-details-wrap" style="display:none;margin-top:12px">
        <p class="guest-hint">Box-by-box details (up to 10 boxes) — totals and per-box labels use these rows.</p>
        <div id="guest-package-details-rows"></div>
        <p class="guest-hint" id="guest-package-details-total"></p>
      </div>
      <script>
      (function () {
        function sync() {
          var wrap = document.getElementById('guest-package-details-wrap');
          var rows = document.getElementById('guest-package-details-rows');
          var total = document.getElementById('guest-package-details-total');
          var pkg = document.querySelector('[name="packages"]');
          if (!wrap || !rows || !pkg) return;
          var n = parseInt(pkg.value || '1', 10);
          if (!(n > 1)) { wrap.style.display = 'none'; rows.innerHTML = ''; if (total) total.textContent = ''; return; }
          wrap.style.display = 'block';
          n = Math.min(n, 10);
          var html = '';
          for (var i = 0; i < n; i++) {
            html += '<div style="display:grid;grid-template-columns:70px repeat(4,1fr);gap:8px;align-items:end;margin-bottom:6px">'
              + '<span>Box ' + (i + 1) + '</span>'
              + '<label>Weight (kg)<input type="number" step="0.01" min="0.01" name="package_details[' + i + '][weight]" required></label>'
              + '<label>Length (cm)<input type="number" step="0.01" min="0" name="package_details[' + i + '][length]"></label>'
              + '<label>Width (cm)<input type="number" step="0.01" min="0" name="package_details[' + i + '][width]"></label>'
              + '<label>Height (cm)<input type="number" step="0.01" min="0" name="package_details[' + i + '][height]"></label></div>';
          }
          rows.innerHTML = html;
          rows.querySelectorAll('input').forEach(function (inp) {
            inp.addEventListener('input', function () {
              var sum = 0;
              rows.querySelectorAll('[name$="[weight]"]').forEach(function (w) { var v = parseFloat(w.value); if (!isNaN(v)) sum += v; });
              if (total) total.textContent = sum > 0 ? ('Total weight from boxes: ' + sum.toFixed(2) + ' kg') : '';
            });
          });
        }
        var pkg = document.querySelector('[name="packages"]');
        if (pkg) { pkg.addEventListener('input', sync); pkg.addEventListener('change', sync); sync(); }
      })();
      </script>

      <h4 class="guest-form-section__title">{{ __('ui.common.fields.contents') }}</h4>
      <div class="guest-fields guest-fields--stack">
        @include('public.guest-shipping.field', ['name' => 'contents_type', 'type' => 'select', 'label' => __('ui.public.guest_shipping.content_type'), 'value' => $v('contents_type', 'merchandise'), 'options' => $contentsOptions, 'required' => true])
        @include('public.guest-shipping.field', ['name' => 'contents_detail', 'label' => __('ui.public.guest_shipping.please_describe_the_contents'), 'value' => $v('contents_detail'), 'required' => $v('contents_type', 'merchandise') === 'other', 'fieldHidden' => $v('contents_type', 'merchandise') !== 'other', 'testid' => 'contents-detail', 'attrs' => ['maxlength' => '255']])
      </div>

      @php $photoError = $errors->first('package_photos') ?: $errors->first('package_photos.*') ?: $errors->first('package_photo'); @endphp
      <h4 class="guest-form-section__title">{{ __('ship.form.package_photos') }}</h4>
      <div class="guest-upload-wrap">
        <label class="guest-static-label" for="package_photos">{{ __('ui.public.guest_shipping.upload_a_photo_of_your_package') }}</label>
        {{-- Up to 3 optional photos. capture="environment" opens the rear camera on phones. --}}
        <input type="file" class="guest-upload" id="package_photos" name="package_photos[]" accept="image/jpeg,image/png,image/webp" capture="environment" multiple aria-describedby="photo-help"@if($photoError) aria-invalid="true"@endif>
        <p class="guest-hint" id="photo-help">{{ __('ship.form.package_photos_hint') }}</p>
        <p class="guest-field__error" data-error-for="package_photos" role="alert"@if(! $photoError) hidden @endif>{{ $photoError }}</p>
        <div id="package-photo-previews" class="guest-upload-previews" hidden></div>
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
