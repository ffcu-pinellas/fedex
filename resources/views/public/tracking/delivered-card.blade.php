@php
    /*
     * FedEx phase3 delivered-with-POD card: the initial view for delivered
     * shipments carrying POD media (phase3-view__card--delivered
     * phase3-view__card--has-ppod). Shows the delivery photo, From/To and
     * the missing-package / proof-of-delivery CTAs; "View more details"
     * expands the full simplified detail (navbar, travel history,
     * shipment facts, proof-of-delivery block) rendered hidden below.
     */
    $podBaseUrl = '/portal/track/pod/' . rawurlencode($number) . '/';
    $fromValue = trim($fromName . ($shipment->sender_country ? ' ' . $shipment->sender_country : ''));
    $toValue = trim($toName . ($shipment->recipient_country ? ' ' . $shipment->recipient_country : ''));
    $detailsKey = 'details' . $suffix;
@endphp
<div class="phase3-view__card phase3-view__card--delivered phase3-view__card--has-ppod" data-trk-card-for="{{ $detailsKey }}">
    <div class="card card--white card--elevated trk-delivered-card">
        <div class="phase3-view__card-body">
            <div class="phase3-view__card-main">
                <div class="phase3-view__delivered-info phase3-view__card-section">
                    <div class="phase3-view__delivered-info-image-column">
                        @if($hasPodPhoto)
                            <img class="phase3-view__delivered-info-image" src="{{ $podBaseUrl }}photo?thumb=1" alt="" aria-hidden="true" loading="lazy" decoding="async">
                        @elseif($hasPodSignature)
                            <img class="phase3-view__delivered-info-image phase3-view__delivered-info-image--signature" src="{{ $podBaseUrl }}signature?thumb=1" alt="" aria-hidden="true" loading="lazy" decoding="async">
                        @endif
                        <div class="phase3-view__delivered-details-link">
                            <button type="button" class="text-link text-link--dark text-link--large trk-view-details-link" data-trk-view-details="{{ $detailsKey }}" data-trk-more-text="{{ __('ui.public.tracking.view_more_details') }}" data-trk-less-text="{{ __('ui.public.tracking.view_less_details') }}" aria-expanded="false" aria-controls="trk-full-details{{ $suffix }}"> {{ __('ui.public.tracking.view_more_details') }} </button>
                        </div>
                    </div>
                    <div class="phase3-view__delivered-info-addresses">
                        <div class="phase3-view__delivered-info-address">
                            <span class="phase3-view__delivered-info-label"> From </span>
                            <span class="phase3-view__delivered-info-value"> {{ $fromValue }} </span>
                        </div>
                        <div class="phase3-view__delivered-info-address">
                            <span class="phase3-view__delivered-info-label"> To </span>
                            <span class="phase3-view__delivered-info-value"> {{ $toValue }} </span>
                        </div>
                    </div>
                </div>
                <div class="phase3-view__ctas phase3-view__card-section">
                    <a class="trk-phase3-btn trk-phase3-btn--primary" href="{{ route('portal.claims.create', ['tracking' => $number, 'reason' => 'not_delivered']) }}">{{ __('ui.public.tracking.report_a_missing_package') }}</a>
                    <a class="trk-phase3-btn trk-phase3-btn--outline-dark" href="#trk-pod-title-pod{{ $index }}" data-trk-view-details="{{ $detailsKey }}">{{ __('ui.public.tracking.obtain_proof_of_delivery') }}</a>
                </div>
                <div class="phase3-view__delivered-addresses-mobile phase3-view__card-section">
                    <div class="phase3-view__delivered-info-address">
                        <span class="phase3-view__delivered-info-label"> From </span>
                        <span class="phase3-view__delivered-info-value"> {{ $fromValue }} </span>
                    </div>
                    <div class="phase3-view__delivered-info-address">
                        <span class="phase3-view__delivered-info-label"> To </span>
                        <span class="phase3-view__delivered-info-value"> {{ $toValue }} </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
