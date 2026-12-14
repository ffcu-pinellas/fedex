@php
    $shipment = $result['shipment'];
    $number = $result['number'];
    $index = $index ?? 0;
    $sectionsId = $index === 0 ? 'detail-view-sections-desktop' : 'detail-view-sections-desktop-' . $index;
    $lastEvent = $shipment->events->sortByDesc('event_at')->first();
    $deliveredAt = $shipment->delivered_at ?: ($shipment->status === 'delivered' ? $shipment->pod_at : null);
    $isException = in_array($shipment->status, ['exception', 'on_hold', 'cancelled', 'returned'], true);

    if ($deliveredAt) {
        $headline = 'Delivered ' . $deliveredAt->format('l');
        $subline = $deliveredAt->format('n/j/Y') . ' at ' . $deliveredAt->format('g:i a');
    } elseif ($isException) {
        $headline = $shipment->statusLabel();
        $subline = $lastEvent
            ? 'Updated ' . $lastEvent->event_at->format('n/j/Y') . ' at ' . $lastEvent->event_at->format('g:i a')
            : 'See travel history for details';
    } elseif ($shipment->estimated_delivery_at) {
        $headline = 'Arriving ' . $shipment->estimated_delivery_at->format('l');
        $subline = $shipment->estimated_delivery_at->format('n/j/Y') . ' before ' . $shipment->estimated_delivery_at->format('g:i a');
    } else {
        $headline = $shipment->statusLabel();
        $subline = $lastEvent
            ? $lastEvent->event_at->format('n/j/Y') . ' at ' . $lastEvent->event_at->format('g:i a')
            : 'Waiting for the first scan';
    }
    $signedBy = $deliveredAt ? 'Signed for by: ' . ($shipment->podBy?->name ?? 'Signature not required') : null;
@endphp
<article class="trk-result" aria-label="{{ __('ui.public.tracking.tracking_result_for') }} {{ $number }}">
    <nav class="fdx-c-navbar trk-titlebar" aria-label="{{ __('ui.common.fields.tracking_id') }} {{ $number }}">
        <div class="fdx-c-navbar__main">
            <span class="fdx-c-navbar__title">{{ __('ui.public.tracking.tracking_id') }}</span>
            <span class="fdx-c-navbar__title"><strong>{{ $number }}</strong></span>
            <button type="button" class="trk-icon-btn" data-trk-copy="{{ $number }}" aria-label="{{ __('ui.public.tracking.copy_tracking_number') }} {{ $number }}" title="{{ __('ui.public.tracking.copy_tracking_number') }}">
                <svg class="trk-shared-icon trk-shared-icon--small" aria-hidden="true" focusable="false"><use href="#formatting_copy"></use></svg>
            </button>
            <button type="button" class="trk-icon-btn" data-trk-share="{{ $number }}" data-trk-share-url="/portal/track?number={{ urlencode($number) }}" aria-label="{{ __('ui.public.tracking.share_tracking_number') }} {{ $number }}" title="{{ __('ui.public.tracking.share_this_tracking_result') }}">
                <svg class="trk-shared-icon trk-shared-icon--small" aria-hidden="true" focusable="false"><use href="#utility_share"></use></svg>
            </button>
            <a class="trk-icon-btn" href="/portal/track" aria-label="{{ __('ui.public.track.track_another_shipment') }}" title="{{ __('ui.public.track.track_another_shipment') }}">
                <svg class="trk-shared-icon trk-shared-icon--small" aria-hidden="true" focusable="false"><use href="#loupe"></use></svg>
            </a>
        </div>
    </nav>

    <header class="phase3-view__hero phase3-view__hero--compact">
        <div class="phase3-view__hero-inner">
            <button type="button" class="phase3-view__tracking-row" data-trk-copy="{{ $number }}" aria-label="{{ __('ui.public.tracking.copy_tracking_number') }} {{ $number }}">
                <span class="phase3-view__tracking-id">
                    <span class="phase3-view__tracking-hash" aria-hidden="true">#</span>
                    <span class="phase3-view__tracking-number">{{ $number }}</span>
                </span>
                <svg class="trk-shared-icon trk-shared-icon--small" aria-hidden="true" focusable="false"><use href="#formatting_copy"></use></svg>
            </button>
            <div class="phase3-view__heading-block">
                <div class="phase3-view__heading-text">
                    <span class="fdx-c-eyebrow">{{ mb_strtoupper($shipment->statusLabel()) }}</span>
                    <div class="phase3-view__delivery-date-embed" role="status" aria-live="polite">
                        <span class="deliveryDateText">{{ $headline }}</span>
                        <span class="deliveryDateTextBetween">{{ $subline }}</span>
                    </div>
                    @if($signedBy)
                        <p class="phase3-view__signed-by">{{ $signedBy }}</p>
                    @endif
                </div>
            </div>
        </div>
    </header>

    <div class="trk-result__body">
        @include('public.tracking.status-alert', ['shipment' => $shipment])

        <div id="{{ $sectionsId }}" class="trk-details">
            <div class="experiment-to-from-wrapper">
                <div class="experiment-address experiment-address--from">
                    <div class="experiment-address__label">From</div>
                    <div class="experiment-address__name">
                        {{ trim(implode(', ', array_filter([$shipment->sender_city, $shipment->sender_state]))) }}
                        @if($shipment->sender_country)
                            <div>{{ $shipment->sender_country }}</div>
                        @endif
                    </div>
                </div>
                <div class="trk-route-arrow" aria-hidden="true">
                    <svg class="trk-shared-icon" focusable="false"><use href="#mobile-exp-right-arrow"></use></svg>
                </div>
                <div class="experiment-address experiment-address--to">
                    <div class="experiment-address__label">To</div>
                    <div class="experiment-address__name">
                        {{ trim(implode(', ', array_filter([$shipment->recipient_city, $shipment->recipient_state]))) }}
                        @if($shipment->recipient_country)
                            <div>{{ $shipment->recipient_country }}</div>
                        @endif
                    </div>
                </div>
            </div>

            @include('public.tracking.travel-history', ['shipment' => $shipment, 'index' => $index])

            @include('public.tracking.shipment-facts', ['shipment' => $shipment])

            <div class="trk-actions">
                <a href="/portal/support">{{ __('ui.public.tracking.report_a_missing_package') }}</a>
                @if($shipment->status === 'delivered')
                    <a href="/portal/support">{{ __('ui.public.tracking.obtain_proof_of_delivery') }}</a>
                @endif
                @if(\App\Models\Setting::getValue('pdf_labels_enabled', '1') === '1')
                    <a href="{{ route('portal.shipments.label', $shipment) }}">{{ __('ui.public.tracking.print_shipping_label_pdf') }}</a>
                    <a href="{{ route('portal.shipments.receipt', $shipment) }}">{{ __('ui.public.tracking.download_receipt_pdf') }}</a>
                @endif
            </div>

            @if(\App\Models\Setting::getValue('tracking_subscriptions_enabled', '1') === '1')
                <form class="trk-subscribe" method="POST" action="{{ route('portal.track.subscribe') }}">
                    @csrf
                    <input type="hidden" name="number" value="{{ $number }}">
                    <p class="trk-subscribe__title">{{ __('ui.public.tracking.get_email_updates_for_this_shipment') }}</p>
                    <div class="trk-subscribe__row">
                        <input type="email" name="email" required placeholder="you@example.com" value="{{ auth()->user()->email ?? '' }}" aria-label="{{ __('ui.public.tracking.email_address_for_tracking_updates') }}">
                        <button class="fdx-c-button fdx-c-button--primary fdx-c-button--condensed" type="submit">{{ __('ui.public.tracking.subscribe') }}</button>
                    </div>
                </form>
            @endif

            @if($shipment->delivery_instructions)
                <p class="trk-note"><strong>{{ __('ui.public.tracking.delivery_instructions') }}</strong> {{ $shipment->delivery_instructions }}</p>
            @endif
            @if($shipment->notes)
                <p class="trk-note"><strong>{{ __('ui.public.tracking.notes') }}</strong> {{ $shipment->notes }}</p>
            @endif
        </div>
    </div>
</article>
