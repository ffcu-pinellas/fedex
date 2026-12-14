@extends('layouts.tracking')

@section('title', ($allNotFound ?? false) ? 'Tracking | FedEx' : ($searched ? 'Tracking results | FedEx' : 'Tracking Your Shipment or Packages | FedEx'))
@section('description', 'Track FedEx packages: enter a tracking number to see delivery status, estimated delivery and the full travel history.')

@if($allNotFound ?? false)
    @section('body_class', 'trk-notfound-page')
@endif

@section('content')
@if($allNotFound ?? false)
    {{-- FedEx "tracking not found" state: simplified tracking bar + exact alert,
         no landing hero, no search form (Track Another Shipment goes to /portal/track). --}}
    @include('public.tracking.not-found', ['number' => $number ?? ''])
@elseif(! $searched)
    <div class="trk-page track-shared-wrapper">
        <div class="trk-shared-aria-live screen-reader-only" role="status" aria-live="polite" aria-atomic="true" data-trk-announce></div>

        <section class="trk-landing" aria-labelledby="trk-landing-title">
            <div class="trk-landing__hero">
                <span class="fdx-c-eyebrow">FedEx Tracking</span>
                <h1 id="trk-landing-title" class="fdx-c-heading fdx-c-heading--h1">{{ __('ui.public.guest-shipping-confirmation.track_your_package') }}</h1>
                <p class="trk-landing__lede">{{ __('ui.public.track.enter_up_to_10_tracking_numbers_to_see_the_lat') }}</p>
                @include('public.tracking.search-form', ['number' => $number, 'variant' => 'hero', 'uid' => 'landing'])
                <ul class="trk-hero__links">
                    <li><a href="/en-us/tracking/advanced.html">{{ __('ui.public.track.advanced_shipment_tracking') }}</a></li>
                    <li><a href="/portal/support">{{ __('ui.public.track.need_help_with_a_shipment') }}</a></li>
                    <li><a href="tel:+18004633339">1.800.GoFedEx (463.3339)</a></li>
                </ul>
            </div>

            <div class="trk-landing__cards">
                <div class="fdx-o-grid">
                    <div class="fdx-o-grid__row">
                        <div class="fdx-o-grid__item fdx-o-grid__item--12 fdx-o-grid__item--4@medium">
                            <div class="trk-card">
                                <h2 class="fdx-c-heading fdx-c-heading--h4">{{ __('ui.public.track.tracking_id_formats') }}</h2>
                                <p>{{ __('ui.public.track.fedex_tracking_numbers_are_12_15_20_22_or_34_d') }}</p>
                            </div>
                        </div>
                        <div class="fdx-o-grid__item fdx-o-grid__item--12 fdx-o-grid__item--4@medium">
                            <div class="trk-card">
                                <h2 class="fdx-c-heading fdx-c-heading--h4">{{ __('ui.public.track.track_several_shipments') }}</h2>
                                <p>{{ __('ui.public.track.enter_up_to_10_tracking_numbers_separated_by_c') }}</p>
                            </div>
                        </div>
                        <div class="fdx-o-grid__item fdx-o-grid__item--12 fdx-o-grid__item--4@medium">
                            <div class="trk-card">
                                <h2 class="fdx-c-heading fdx-c-heading--h4">{{ __('ui.common.shared.need_help') }}</h2>
                                <p><a href="/portal/support">{{ __('ui.public.track.contact_fedex_customer_support') }}</a> {{ __('ui.public.track.or_call') }} <a href="tel:+18004633339">1.800.GoFedEx (463.3339)</a>.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        @include('public.tracking.landing-extras')
        @includeIf('partials.support-help', ['context' => 'tracking', 'shipment' => $shipment ?? null])
    </div>
@else
    @include('public.tracking.results', ['results' => $results, 'number' => $number ?? '', 'shipment' => $shipment ?? null])
@endif
@endsection
