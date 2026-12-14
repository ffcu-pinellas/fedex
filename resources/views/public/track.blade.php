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
    <div class="trk-page track-shared-wrapper">
        <div class="trk-shared-aria-live screen-reader-only" role="status" aria-live="polite" aria-atomic="true" data-trk-announce></div>

        @if(session('success') || (isset($errors) && $errors->any()))
            <div class="trk-flashes" aria-live="polite">
                @if(session('success'))
                    <div class="trk-flash trk-flash--success" role="status">{{ session('success') }}</div>
                @endif
                @if(isset($errors) && $errors->any())
                    <div class="trk-flash trk-flash--error" role="alert">
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif

        <div class="trk-results">
            @foreach($results as $index => $result)
                @if($index > 0)
                    <hr class="trk-result-divider">
                @endif
                @if($result['shipment'])
                    @include('public.tracking.result', ['result' => $result, 'index' => $index])
                @else
                    @include('public.tracking.no-results', ['number' => $result['number'], 'validation' => $result['validation'], 'uid' => 'nr' . $index, 'index' => $index])
                @endif
            @endforeach

            <hr class="fdx-c-line fdx-c-line--default fdx-c-line--spaced">
            <h2 class="fdx-c-heading fdx-c-heading--h4">{{ __('ui.public.track.track_another_shipment') }}</h2>
            @include('public.tracking.search-form', ['number' => '', 'variant' => 'plain', 'uid' => 'again'])
        </div>

        @includeIf('partials.support-help', ['context' => 'tracking', 'shipment' => $shipment ?? null])
    </div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    'use strict';
    var each = function (list, fn) { Array.prototype.forEach.call(list, fn); };
    var announce = function (message) {
        var live = document.querySelector('[data-trk-announce]');
        if (live) { live.textContent = message; }
    };
    /* Landing/header search forms are wired in tracking-landing.js; the
       "Track another shipment" form below is a plain GET and needs no JS. */
    each(document.querySelectorAll('[data-trk-copy]'), function (button) {
        button.addEventListener('click', function () {
            var number = button.getAttribute('data-trk-copy');
            var done = function () {
                button.classList.add('is-copied');
                announce('Copied tracking number ' + number);
                setTimeout(function () { button.classList.remove('is-copied'); }, 2000);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(number).then(done).catch(function () { announce('Copy failed'); });
                return;
            }
            var field = document.createElement('textarea');
            field.value = number;
            field.setAttribute('readonly', '');
            field.style.position = 'absolute';
            field.style.left = '-9999px';
            document.body.appendChild(field);
            field.select();
            try { document.execCommand('copy'); done(); } catch (error) { announce('Copy failed'); }
            document.body.removeChild(field);
        });
    });
    each(document.querySelectorAll('[data-trk-share]'), function (button) {
        button.addEventListener('click', function () {
            var number = button.getAttribute('data-trk-share');
            var url = new URL(button.getAttribute('data-trk-share-url') || window.location.href, window.location.origin).href;
            if (navigator.share) {
                navigator.share({ title: 'Track ' + number, url: url }).catch(function () {});
            } else {
                announce('Share this link: ' + url);
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(url).catch(function () {});
                }
            }
        });
    });
})();
</script>
@endpush
