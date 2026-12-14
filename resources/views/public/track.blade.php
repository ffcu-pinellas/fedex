@extends('layouts.public')

@section('title', $searched ? 'Tracking results | FedEx' : 'Track a package | FedEx')
@section('description', 'Track FedEx packages: enter a tracking number to see delivery status, estimated delivery and the full travel history.')

@push('styles')
    {{-- Mirrored FedEx design kit (fdx-c-* components + fdx-o-grid), same build the FedEx account pages use. --}}
    <link rel="stylesheet" href="/portal-assets/fedex-login/styles.css">
    {{-- FedEx tracking application components (travel history + shipment facts). Served from the mirror; see PublicController::trackPage. --}}
    <link rel="stylesheet" href="/wtrk/track/styles-U2SS66QN.css">
    {{-- Bridge + rules for markup that is not covered by the mirrored sheets. --}}
    <link rel="stylesheet" href="/portal-assets/tracking.css?v=1">
@endpush

@section('content')
<div class="trk-page track-shared-wrapper">
    @include('public.tracking.icons')

    <div class="trk-shared-aria-live screen-reader-only" role="status" aria-live="polite" aria-atomic="true" data-trk-announce></div>

@if(! $searched)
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
@else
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
@endif
</div>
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
    each(document.querySelectorAll('form[data-trk-track], form#HeaderTrackingModule'), function (form) {
        form.addEventListener('submit', function (event) {
            var input = form.querySelector('input[name="number"]');
            if (!input) { return; }
            var numbers = input.value.split(/[\s,;]+/).filter(Boolean).slice(0, 10);
            if (!numbers.length) { event.preventDefault(); input.focus(); return; }
            input.value = numbers.join(',');
        });
    });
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
            }
        });
    });
})();
</script>
@endpush
