{{-- Review summary shown on the Payment step; populated by guest-shipping.js from the form + receipt rail. --}}
<section class="guest-review" aria-labelledby="guest-review-title">
  <h3 class="guest-section-title" id="guest-review-title">{{ __('ui.public.guest_shipping.review_your_shipment') }}</h3>
  <dl class="guest-review__list">
    <dt>{{ __('ui.common.fields.ship_from') }}</dt>
    <dd data-review="sender">{{ __('ui.public.guest_shipping.not_provided_yet') }}</dd>
    <dt>{{ __('ui.common.fields.deliver_to') }}</dt>
    <dd data-review="recipient">{{ __('ui.public.guest_shipping.not_provided_yet') }}</dd>
    <dt>{{ __('ui.common.fields.package') }}</dt>
    <dd data-review="package">{{ __('ui.public.guest_shipping.not_provided_yet') }}</dd>
    <dt>Service</dt>
    <dd data-review="service">{{ __('ui.public.guest_shipping.not_selected_yet') }}</dd>
    <dt>{{ __('ui.common.fields.options') }}</dt>
    <dd data-review="options">{{ __('ui.public.guest_shipping.no_options_selected') }}</dd>
    <dt>{{ __('ui.public.guest_shipping.estimated_total') }}</dt>
    <dd data-review="rate"><strong id="guest-review-rate">&mdash;</strong></dd>
  </dl>
</section>
