{{-- Step 5 — Options. Fields match ShipmentController::rules(): insurance_amount, cod_amount, delivery_instructions, billing refs, notes --}}
<section class="fdx-c-card fdx-c-card-steps fdx-c-card--guest-shipping guest-step__card" aria-labelledby="guest-step-title-5">
  <div class="fdx-c-card__header">
    <h2 class="fdx-c-card__title" id="guest-step-title-5">{{ __('ui.common.fields.options') }}</h2>
  </div>
  <div class="fdx-c-card__body guest-step__body">
    <h3 class="guest-step__subtitle">{{ __('ui.public.guest_shipping.add_shipping_options') }}</h3>
    <p class="guest-hint">{{ __('ui.public.guest_shipping.all_options_are_optional_insurance_and_cod_amo') }}</p>

    <div class="guest-fields">
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('insurance_amount')) fdx-c-form-group--has-value @endif" data-field="insurance_amount">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="number" class="fdx-c-form-group__input" id="insurance_amount" name="insurance_amount" value="{{ $v('insurance_amount') }}" step="0.01" min="0" inputmode="decimal">
          <label class="fdx-c-form-group__label" for="insurance_amount"><span class="fdx-c-form-group__label__text">Insurance coverage ($)</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('cod_amount')) fdx-c-form-group--has-value @endif" data-field="cod_amount">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="number" class="fdx-c-form-group__input" id="cod_amount" name="cod_amount" value="{{ $v('cod_amount') }}" step="0.01" min="0" inputmode="decimal">
          <label class="fdx-c-form-group__label" for="cod_amount"><span class="fdx-c-form-group__label__text">COD amount ($)</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('delivery_instructions')) fdx-c-form-group--has-value @endif" data-field="delivery_instructions">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="delivery_instructions" name="delivery_instructions" value="{{ $v('delivery_instructions') }}" maxlength="1000" data-test-id="delivery-instructions">
          <label class="fdx-c-form-group__label" for="delivery_instructions"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.delivery_instructions') }}</span></label>
        </div>
      </div>
    </div>
    <p class="guest-hint" id="insurance-note">Premium &asymp; {{ $insuranceRatePercent }}% of coverage, added to the rate.</p>

    <h4 class="guest-section-title">{{ __('ui.common.shared.billing_references_optional') }}</h4>
    <div class="guest-fields">
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('billing_ref_po')) fdx-c-form-group--has-value @endif" data-field="billing_ref_po">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="billing_ref_po" name="billing_ref_po" value="{{ $v('billing_ref_po') }}" maxlength="60">
          <label class="fdx-c-form-group__label" for="billing_ref_po"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.po_number') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('billing_ref_dept')) fdx-c-form-group--has-value @endif" data-field="billing_ref_dept">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="billing_ref_dept" name="billing_ref_dept" value="{{ $v('billing_ref_dept') }}" maxlength="60">
          <label class="fdx-c-form-group__label" for="billing_ref_dept"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.department') }}</span></label>
        </div>
      </div>
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label guest-field @if($v('billing_ref_invoice')) fdx-c-form-group--has-value @endif" data-field="billing_ref_invoice">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <input type="text" class="fdx-c-form-group__input" id="billing_ref_invoice" name="billing_ref_invoice" value="{{ $v('billing_ref_invoice') }}" maxlength="60">
          <label class="fdx-c-form-group__label" for="billing_ref_invoice"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.invoice') }}</span></label>
        </div>
      </div>
    </div>

    <div class="guest-fields">
      <div class="fdx-c-form-group fdx-c-form-group--condensed fdx-c-form-group--float-label fdx-c-form-group--text-area guest-field guest-field--full @if($v('notes')) fdx-c-form-group--has-value @endif" data-field="notes">
        <div class="fdx-c-form-group__item fdx-u-width--100">
          <textarea class="fdx-c-form-group__input fdx-c-form-group__textarea guest-textarea" id="notes" name="notes" rows="3" maxlength="2000">{{ $v('notes') }}</textarea>
          <label class="fdx-c-form-group__label" for="notes"><span class="fdx-c-form-group__label__text">{{ __('ui.common.shared.notes_for_our_team') }}</span></label>
        </div>
      </div>
    </div>
  </div>

  <div class="guest-step__nav">
    <footer class="guest-step__nav-footer">
      <div class="guest-step__nav-row">
        <button type="button" class="fdx-c-button fdx-c-button--text guest-back" data-back="4">
          <span class="fdx-c-button__title">{{ __('ui.common.actions.back') }}</span>
        </button>
        <button type="button" class="fdx-c-button fdx-c-button--primary guest-next" data-next="6" data-test-id="guest-shipping-step-navigation-next-button">
          <span class="fdx-c-button__title">{{ __('ui.common.actions.next') }}</span>
        </button>
      </div>
    </footer>
  </div>
</section>
