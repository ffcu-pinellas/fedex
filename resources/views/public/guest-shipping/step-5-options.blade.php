{{-- Step 5 — Options. Fields match ShipmentController::rules(): insurance_amount, cod_amount, delivery_instructions, billing refs, notes --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-5">
  <div class="fdx-c-card__header guest-step__header" data-test-id="step-header">
    <h2 class="fdx-c-card__title fdx-u-font-size--h2 fdx-u-text--normal fdx-u-text--light" id="guest-step-title-5">{{ __('ui.common.fields.options') }}</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body" data-test-id="step-body">
    <h3 class="guest-step__subtitle">{{ __('ui.public.guest_shipping.add_shipping_options') }}</h3>
    <p class="guest-hint guest-step__hint">{{ __('ui.public.guest_shipping.all_options_are_optional_insurance_and_cod_amo') }}</p>

    <fieldset class="guest-fieldset">
      <legend class="fdx-u-visual-hidden">{{ __('ui.common.fields.options') }}</legend>

      <h4 class="guest-form-section__title">Shipping options</h4>
      <div class="guest-fields guest-fields--2">
        @include('public.guest-shipping.field', ['name' => 'insurance_amount', 'type' => 'number', 'label' => 'Insurance coverage ($)', 'value' => $v('insurance_amount'), 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal']])
        @include('public.guest-shipping.field', ['name' => 'cod_amount', 'type' => 'number', 'label' => 'COD amount ($)', 'value' => $v('cod_amount'), 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal']])
      </div>
      <p class="guest-hint" id="insurance-note">Premium &asymp; {{ $insuranceRatePercent }}% of coverage, added to the rate.</p>

      <div class="guest-fields guest-fields--stack guest-fields--spaced">
        @include('public.guest-shipping.field', ['name' => 'delivery_instructions', 'label' => __('ui.common.shared.delivery_instructions'), 'value' => $v('delivery_instructions'), 'testid' => 'delivery-instructions', 'attrs' => ['maxlength' => '1000']])
      </div>

      <h4 class="guest-form-section__title">{{ __('ui.common.shared.billing_references_optional') }}</h4>
      <div class="guest-fields guest-fields--3">
        @include('public.guest-shipping.field', ['name' => 'billing_ref_po', 'label' => __('ui.common.shared.po_number'), 'value' => $v('billing_ref_po'), 'attrs' => ['maxlength' => '60']])
        @include('public.guest-shipping.field', ['name' => 'billing_ref_dept', 'label' => __('ui.common.shared.department'), 'value' => $v('billing_ref_dept'), 'attrs' => ['maxlength' => '60']])
        @include('public.guest-shipping.field', ['name' => 'billing_ref_invoice', 'label' => __('ui.common.shared.invoice'), 'value' => $v('billing_ref_invoice'), 'attrs' => ['maxlength' => '60']])
      </div>

      <h4 class="guest-form-section__title">{{ __('ui.common.shared.notes_for_our_team') }}</h4>
      <div class="guest-fields guest-fields--stack">
        @include('public.guest-shipping.field', ['name' => 'notes', 'type' => 'textarea', 'label' => 'Anything else we should know?', 'staticLabel' => true, 'value' => $v('notes'), 'attrs' => ['maxlength' => '2000', 'rows' => '4']])
      </div>
    </fieldset>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <button type="button" class="fdx-c-button fdx-c-button--primary guest-next" data-next="6" data-test-id="guest-shipping-step-navigation-next-button">
        <span class="fdx-c-button__title">NEXT</span>
      </button>
      <button type="button" class="fdx-c-button fdx-c-button--text guest-back" data-back="4">
        <span class="fdx-c-button__title">{{ __('ui.common.actions.back') }}</span>
      </button>
    </footer>
  </div>
</section>
