@php
    /*
     * One FedEx simplified detailed-tracking result, replicating the FedEx
     * app page (app-simplified-detail-page) for a single tracking number:
     *   white title navbar ("Tracking ID:" + copy/share/kebab + Local Scan
     *   Time), From/To header, grouped travel history, then Shipment facts
     *   boxes. Desktop and mobile each render their own section, like the
     *   FedEx app (desktop ascending, mobile descending in an accordion).
     * Owner-only actions (label/receipt/claim) sit below the FedEx content so the public page stays FedEx-exact, and the
     * proof-of-delivery block only renders when POD media actually exists.
     */
    $shipment = $result['shipment'];
    $number = $result['number'];
    $index = $index ?? 0;
    $suffix = $index === 0 ? '' : '-' . $index;
    $deliveredAt = $shipment->delivered_at ?: ($shipment->status === 'delivered' ? $shipment->pod_at : null);
    $isDelivered = $shipment->status === 'delivered';
    $signedByName = $shipment->pod_by ?: ($shipment->podBy?->name ?? null);
    $podLocation = $shipment->pod_location ?? null;

    $podFileExists = static function ($path): bool {
        return is_string($path) && $path !== ''
            && ! str_contains($path, '..')
            && \Illuminate\Support\Facades\Storage::disk('local')->exists($path);
    };
    $hasPodPhoto = $isDelivered && $podFileExists($shipment->pod_photo_path ?? null);
    $hasPodSignature = $isDelivered && $podFileExists($shipment->pod_signature_path ?? null);
    $hasPodMedia = $hasPodPhoto || $hasPodSignature;

    $viewer = auth()->user();
    $viewerEmail = $viewer ? strtolower(trim((string) $viewer->email)) : '';
    $ownerEmails = array_values(array_filter(array_map(
        fn ($e) => $e !== null ? strtolower(trim((string) $e)) : '',
        [$shipment->guest_email, $shipment->sender_email, $shipment->recipient_email, optional($shipment->user)->email]
    )));
    $isOperations = $viewer && in_array((string) ($viewer->role ?? ''), ['super_admin', 'admin', 'officer'], true);
    $isOwner = $viewer && (
        $isOperations
        || (int) $shipment->user_id === (int) $viewer->id
        || ($viewerEmail !== '' && in_array($viewerEmail, $ownerEmails, true))
    );
    $canManage = $isOwner || session('guest_shipment_' . $shipment->id) === true;
    $pdfEnabled = \App\Models\Setting::getValue('pdf_labels_enabled', '1') === '1';

    $fromName = trim(implode(', ', array_filter([$shipment->sender_city, $shipment->sender_state])));
    $toName = trim(implode(', ', array_filter([$shipment->recipient_city, $shipment->recipient_state])));
@endphp
<article class="trk-result trk-result--{{ $shipment->status }}" aria-label="{{ __('ui.public.tracking.tracking_result_for') }} {{ $number }}">
    {{-- Purple status hero for in-flight / POD shipments (above the navbar). --}}
    @if(! $isDelivered || $hasPodMedia)
        @include('public.tracking.status-hero', [
            'shipment' => $shipment,
            'number' => $number,
            'isDelivered' => $isDelivered,
            'deliveredAt' => $deliveredAt,
            'signedByName' => $signedByName,
            'hasPodMedia' => $hasPodMedia,
        ])
    @endif

    {{-- Delivered + POD media: phase3 delivered card is the initial view;
         the full simplified detail below stays hidden until
         "View more details" (or the proof-of-delivery CTA) expands it. --}}
    @if($isDelivered && $hasPodMedia)
        @include('public.tracking.delivered-card', [
            'shipment' => $shipment,
            'number' => $number,
            'index' => $index,
            'suffix' => $suffix,
            'hasPodPhoto' => $hasPodPhoto,
            'hasPodSignature' => $hasPodSignature,
            'fromName' => $fromName,
            'toName' => $toName,
        ])
        <div id="trk-full-details{{ $suffix }}" class="trk-full-details" data-trk-details-panel="details{{ $suffix }}" hidden>
    @endif

    @if($isDelivered && $hasPodMedia)
        {{-- Back link: returns to the delivered-card initial view. --}}
        <div class="trk-back-to-card">
            <button type="button" class="text-link text-link--dark text-link--large trk-view-details-link" data-trk-view-details="details{{ $suffix }}" data-trk-more-text="{{ __('ui.public.tracking.view_more_details') }}" data-trk-less-text="{{ __('ui.public.tracking.view_less_details') }}" aria-expanded="true" aria-controls="trk-full-details{{ $suffix }}"> {{ __('ui.public.tracking.view_less_details') }} </button>
        </div>
    @endif

    {{-- FedEx simplified title bar --}}
    <nav role="navigation" id="menuTitle{{ $suffix }}" aria-labelledby="menuTitle{{ $suffix }}" class="fdx-c-navbar fdx-u-z-index--low trk-detail-navbar">
        <div class="fdx-c-navbar__main fdx-u-flex--align-items-center">
            <a id="back{{ $suffix }}" class="fdx-c-button fdx-c-button--icon mr-2 fdx-u-ml--1@large fdx-u-ml--7@medium-only fdx-u-ml--0@x-small" href="/portal/track" title="Back" aria-label="Back">
                <svg class="trk-shared-icon trk-shared-icon-arrow-left trk-shared-icon--medium" role="presentation" focusable="false" aria-hidden="true"><use href="#arrow-left"></use></svg>
            </a>
            <span id="menuTitle{{ $suffix }}" class="fdx-c-navbar__title fdx-u-fontweight--regular fdx-u-line-height--medium fdx-u-pr--2"> Tracking ID: </span>
            <span class="fdx-c-navbar__title fdx-u-mr--1@x-small fdx-u-mr--2@large fdx-u-mr--2@medium-only">{{ $number }}</span>
            <button type="button" aria-label="Copy" title="Copy" data-trk-copy="{{ $number }}" class="fdx-u-px--0 fdx-u-pt--2 fdx-u-border--none fdx-u-bg-color--transparent">
                <svg aria-hidden="true" focusable="false" class="fdx-c-icon fdx-u-cursor--pointer fdx-u-ml--1@x-small fdx-u-ml--2@large fdx-u-ml--2@medium-only fdx-u-mr--1@x-small fdx-u-mr--2@large fdx-u-mr--2@medium-only fdx-u-color--info"><use href="#formatting_copy"></use></svg>
            </button>
            <button type="button" id="shareIcon{{ $suffix }}" aria-label="Share" title="Share" data-trk-share="{{ $number }}" data-trk-share-url="/portal/track?number={{ urlencode($number) }}" class="fdx-u-px--0 fdx-u-pt--2 fdx-u-border--none fdx-u-bg-color--transparent">
                <svg aria-hidden="true" focusable="false" class="fdx-c-icon fdx-u-color--info fdx-u-cursor--pointer fdx-u-ml--1@x-small fdx-u-ml--2@large fdx-u-ml--2@medium-only fdx-u-mr--1@x-small fdx-u-mr--2@large fdx-u-mr--2@medium-only"><use href="#utility_share"></use></svg>
            </button>
            <details class="trk-kebab">
                <summary class="fdx-c-navbar__toggle fdx-c-button fdx-c-button--icon" aria-label="Open menu" role="button">
                    <svg class="trk-shared-icon trk-shared-icon-kebab trk-shared-icon--small" role="presentation" focusable="false" aria-hidden="true"><use href="#kebab"></use></svg>
                </summary>
                <div class="trk-kebab__menu" role="menu">
                    <a href="/portal/track" role="menuitem">{{ __('ui.public.track.track_another_shipment') }}</a>
                    @if($hasPodMedia)
                        <a href="#trk-pod-title-pod{{ $index }}" role="menuitem">{{ __('ui.public.tracking.obtain_proof_of_delivery') }}</a>
                    @endif
                    @if($canManage)
                        <a href="{{ route('portal.claims.create', ['tracking' => $number]) }}" role="menuitem">{{ __('ui.public.tracking.report_a_missing_package') }}</a>
                        @if($pdfEnabled)
                            <a href="{{ route('portal.shipments.label', $shipment) }}" role="menuitem">{{ __('ui.public.tracking.print_shipping_label_pdf') }}</a>
                            <a href="{{ route('portal.shipments.receipt', $shipment) }}" role="menuitem">{{ __('ui.public.tracking.download_receipt_pdf') }}</a>
                        @endif
                    @endif
                </div>
            </details>
            <ul role="menubar" class="fdx-c-navbar__menu fdx-c-navbar__menu--lined-root fdx-u-hidden@x-small-only">
                <li role="menuitem" class="fdx-c-navbar__menu__item fdx-c-navbar__menu__item--has-submenu">
                    <details class="trk-localtime trk-detail-localtime">
                        <summary class="fdx-c-navbar__menu__item__button" id="localscantime{{ $suffix }}" aria-label="Local Scan Time" role="button">
                            <span class="fdx-u-mr--2 fdx-u-align--left fdx-u-text-truncate other-lang"><span> Local Scan Time </span></span>
                            <svg aria-hidden="true" focusable="false" class="fdx-c-icon"><use href="#chevron"></use></svg>
                        </summary>
                        <div class="trk-localtime__panel" role="status">
                            <span class="trk-localtime__label">Local scan time</span>
                            <span class="trk-localtime__time" data-trk-local-clock>--:-- --</span>
                            <span class="trk-localtime__zone" data-trk-local-zone></span>
                        </div>
                    </details>
                </li>
            </ul>
        </div>
    </nav>

    @include('public.tracking.status-alert', ['shipment' => $shipment])

    {{-- Desktop detail sections --}}
    <div id="detail-view-sections-desktop{{ $suffix }}" class="fdx-u-mt--4 fdx-u-hidden@x-small-only fdx-u-hidden@small-only">
        <div class="experiment-to-from-wrapper">
            <div class="experiment-address experiment-address--from">
                <div class="experiment-address__label">From</div>
                <div class="experiment-address__name">
                    {{ $fromName }}
                    @if($shipment->sender_country)
                        <div>{{ $shipment->sender_country }}</div>
                    @endif
                </div>
            </div>
            <div>
                <svg class="trk-shared-icon trk-shared-icon-mobile-travel-history-right-arrow trk-shared-icon--medium" role="presentation" focusable="false" aria-hidden="true"><use href="#mobile-exp-right-arrow"></use></svg>
            </div>
            <div class="experiment-address experiment-address--to">
                <div class="experiment-address__label">To</div>
                <div class="experiment-address__name">
                    {{ $toName }}
                    @if($shipment->recipient_country)
                        <div>{{ $shipment->recipient_country }}</div>
                    @endif
                </div>
            </div>
        </div>

        <h2 id="travelpage{{ $suffix }}" class="fdx-c-heading fdx-c-heading--h3 fdx-u-mb--5">{{ __('ui.public.tracking.travel_history_2') }}</h2>
        @include('public.tracking.travel-history', ['shipment' => $shipment, 'index' => $index, 'mode' => 'desktop'])

        <hr class="fdx-c-line fdx-c-line--default fdx-c-line--spaced fdx-u-mb--6">
        <hr class="fdx-c-line fdx-c-line--default fdx-c-line--spaced fdx-u-mb--6">
        <h2 class="fdx-c-heading fdx-c-heading--h3 fdx-u-mb--5">{{ __('ui.public.tracking.shipment_facts') }} </h2>
        @include('public.tracking.shipment-facts', ['shipment' => $shipment, 'canManage' => $canManage, 'variant' => 'desktop'])
        <hr class="fdx-c-line fdx-c-line--default fdx-c-line--spaced fdx-u-mb--6">
    </div>

    {{-- Mobile detail sections --}}
    <div id="detail-view-sections-mobile{{ $suffix }}" class="fdx-c-accordion fdx-u-hidden@medium">
        <div class="experiment-to-from-wrapper">
            <div class="experiment-address experiment-address--from">
                <div class="experiment-address__label">From</div>
                <div class="experiment-address__name">
                    {{ $fromName }}
                    @if($shipment->sender_country)
                        <div>{{ $shipment->sender_country }}</div>
                    @endif
                </div>
            </div>
            <div>
                <svg class="trk-shared-icon trk-shared-icon-mobile-travel-history-right-arrow trk-shared-icon--medium" role="presentation" focusable="false" aria-hidden="true"><use href="#mobile-exp-right-arrow"></use></svg>
            </div>
            <div class="experiment-address experiment-address--to">
                <div class="experiment-address__label">To</div>
                <div class="experiment-address__name">
                    {{ $toName }}
                    @if($shipment->recipient_country)
                        <div>{{ $shipment->recipient_country }}</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="fdx-u-mb--6">
            <h2 class="fdx-c-heading fdx-c-heading--h2 fdx-u-mb--3 fdx-u-pl--2"> {{ __('ui.public.tracking.travel_history_2') }} </h2>
            <p class="fdx-u-fontweight--regular fdx-u-font-size--default fdx-u-mb--4 fdx-u-pl--2"> You're viewing the most updated information to help minimize the need for customer support. </p>
            @include('public.tracking.travel-history', ['shipment' => $shipment, 'index' => $index, 'mode' => 'mobile'])
            <hr class="fdx-c-line fdx-c-line--default fdx-u-mb--0">
        </div>

        <div class="fdx-u-mb-6" id="shipment-facts-new{{ $suffix }}">
            <button type="button" class="fdx-c-accordion__button fdx-u-width--100 fdx-u-p--0" aria-label="Shipment facts" aria-expanded="true" data-trk-accordion="shipment-facts{{ $suffix }}">
                <span class="fdx-c-accordion__button__text fdx-u-pl--2">
                    <h4 class="fdx-c-heading fdx-c-heading--h4">{{ __('ui.public.tracking.shipment_facts') }}</h4>
                </span>
                <span class="fdx-c-accordion__button__icon fdx-u-mr--2">
                    <svg class="trk-shared-icon trk-shared-icon-chevron-down" role="presentation" focusable="false" aria-hidden="true"><use href="#chevron-down"></use></svg>
                </span>
            </button>
            <div role="region" class="fdx-c-accordion__item fdx-u-p--0 fdx-u-width--100" data-trk-accordion-panel="shipment-facts{{ $suffix }}">
                @include('public.tracking.shipment-facts', ['shipment' => $shipment, 'canManage' => $canManage, 'variant' => 'mobile'])
            </div>
        </div>
    </div>

    {{-- Proof of delivery: only when media was actually captured. --}}
    @if($hasPodMedia)
        @include('public.tracking.pod', [
            'shipment' => $shipment,
            'number' => $number,
            'index' => $index,
            'deliveredAt' => $deliveredAt,
            'signedByName' => $signedByName,
            'podLocation' => $podLocation,
            'hasPodPhoto' => $hasPodPhoto,
            'hasPodSignature' => $hasPodSignature,
        ])
    @endif

    {{-- Owner actions (below the FedEx content). --}}
    @if($canManage)
        <div class="trk-result__extras">
                <div class="trk-actions">
                    <a href="{{ route('portal.claims.create', ['tracking' => $number]) }}">{{ __('ui.public.tracking.report_a_missing_package') }}</a>
                    @if($isDelivered && $hasPodMedia)
                        <a href="#trk-pod-title-pod{{ $index }}">{{ __('ui.public.tracking.obtain_proof_of_delivery') }}</a>
                    @endif
                    @if($pdfEnabled)
                        <a href="{{ route('portal.shipments.label', $shipment) }}">{{ __('ui.public.tracking.print_shipping_label_pdf') }}</a>
                        <a href="{{ route('portal.shipments.receipt', $shipment) }}">{{ __('ui.public.tracking.download_receipt_pdf') }}</a>
                    @endif
                </div>
                @if($shipment->delivery_instructions)
                    <p class="trk-note"><strong>{{ __('ui.public.tracking.delivery_instructions') }}</strong> {{ $shipment->delivery_instructions }}</p>
                @endif
                @if($shipment->notes)
                    <p class="trk-note"><strong>{{ __('ui.public.tracking.notes') }}</strong> {{ $shipment->notes }}</p>
                @endif
        </div>
    @endif

    @if($isDelivered && $hasPodMedia)
        </div>
    @endif
</article>
