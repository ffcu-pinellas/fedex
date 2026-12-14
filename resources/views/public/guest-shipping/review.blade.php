{{-- Review summary shown on the Payment step; populated by guest-shipping.js from the form + receipt rail.
     Includes package-photo thumbnails and the itemized price breakdown (Service base + Fuel surcharge + Other fees = Total). --}}
<section class="guest-review" aria-labelledby="guest-review-title">
  <h4 class="guest-form-section__title" id="guest-review-title">{{ __('ui.public.guest_shipping.review_your_shipment') }}</h4>
  <dl class="guest-review__list">
    <div class="guest-review__row">
      <dt>{{ __('ui.common.fields.ship_from') }}</dt>
      <dd data-review="sender">{{ __('ui.public.guest_shipping.not_provided_yet') }}</dd>
    </div>
    <div class="guest-review__row">
      <dt>{{ __('ui.common.fields.deliver_to') }}</dt>
      <dd data-review="recipient">{{ __('ui.public.guest_shipping.not_provided_yet') }}</dd>
    </div>
    <div class="guest-review__row">
      <dt>{{ __('ui.common.fields.package_details') }}</dt>
      <dd data-review="package">{{ __('ui.public.guest_shipping.not_provided_yet') }}</dd>
    </div>
    <div class="guest-review__row">
      <dt>{{ __('ship.form.photos_review_label') }}</dt>
      <dd data-review="photos">{{ __('ship.form.photos_none') }}</dd>
    </div>
    <div class="guest-review__row">
      <dt>Service</dt>
      <dd data-review="service">{{ __('ui.public.guest_shipping.not_selected_yet') }}</dd>
    </div>
    <div class="guest-review__row">
      <dt>{{ __('ui.common.fields.options') }}</dt>
      <dd data-review="options">{{ __('ui.public.guest_shipping.no_options_selected') }}</dd>
    </div>
    <div class="guest-review__breakdown" data-breakdown-block hidden>
      <div class="guest-review__row guest-review__row--line">
        <dt>{{ __('ship.form.service_base') }}</dt>
        <dd data-breakdown="service">&mdash;</dd>
      </div>
      <div class="guest-review__row guest-review__row--line">
        <dt>{{ __('ship.form.fuel_surcharge') }} <span class="guest-review__pct" data-breakdown="fuel-pct"></span></dt>
        <dd data-breakdown="fuel">&mdash;</dd>
      </div>
      <div class="guest-review__row guest-review__row--line">
        <dt>{{ __('ship.form.other_fees') }}</dt>
        <dd data-breakdown="other">&mdash;</dd>
      </div>
    </div>
    <div class="guest-review__row guest-review__row--total">
      <dt>{{ __('ui.public.guest_shipping.estimated_total') }}</dt>
      <dd><strong id="guest-review-rate" data-review="rate" data-breakdown="total">&mdash;</strong></dd>
    </div>
  </dl>
  <div class="guest-review__thumbs" data-review-photos hidden></div>
  <p class="guest-hint guest-review__rate-note">{{ __('ui.public.guest_shipping.final_rate_confirmed_when_you_create_the_shipm') }}</p>
</section>
