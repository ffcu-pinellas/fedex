{{-- Review summary shown on the Payment step; populated by guest-shipping.js from the form + receipt rail. --}}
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
      <dt>Service</dt>
      <dd data-review="service">{{ __('ui.public.guest_shipping.not_selected_yet') }}</dd>
    </div>
    <div class="guest-review__row">
      <dt>{{ __('ui.common.fields.options') }}</dt>
      <dd data-review="options">{{ __('ui.public.guest_shipping.no_options_selected') }}</dd>
    </div>
    <div class="guest-review__row guest-review__row--total">
      <dt>{{ __('ui.public.guest_shipping.estimated_total') }}</dt>
      <dd><strong id="guest-review-rate" data-review="rate">&mdash;</strong></dd>
    </div>
  </dl>
</section>
