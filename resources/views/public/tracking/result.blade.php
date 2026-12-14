@php
    $shipment = $result['shipment'];
    $number = $result['number'];
    $index = $index ?? 0;
    $sectionsId = $index === 0 ? 'detail-view-sections-desktop' : 'detail-view-sections-desktop-' . $index;
    $lastEvent = $shipment->events->sortByDesc('event_at')->first();
    $deliveredAt = $shipment->delivered_at ?: ($shipment->status === 'delivered' ? $shipment->pod_at : null);
    $isException = in_array($shipment->status, ['exception', 'on_hold', 'cancelled', 'returned'], true);
    $isDelivered = $shipment->status === 'delivered';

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

    // "Signed by" may be a free-text name (new POD admin flow) or a legacy
    // numeric user id resolved through the podBy relation. `pod_location` is
    // read defensively because the column was added after the first release.
    $signedByName = $shipment->pod_by ?: ($shipment->podBy?->name ?? null);
    $signedBy = $deliveredAt ? 'Signed for by: ' . ($signedByName ?: 'Signature not required') : null;
    $podLocation = $shipment->pod_location ?? null;

    // Only surface POD media that actually exists on the private local disk;
    // the public /portal/track/pod endpoint repeats the same checks server-side.
    $podFileExists = static function ($path): bool {
        return is_string($path) && $path !== ''
            && ! str_contains($path, '..')
            && \Illuminate\Support\Facades\Storage::disk('local')->exists($path);
    };
    $hasPodPhoto = $isDelivered && $podFileExists($shipment->pod_photo_path ?? null);
    $hasPodSignature = $isDelivered && $podFileExists($shipment->pod_signature_path ?? null);

    // Only the shipment's owner (logged-in customer), an operations user, or the
    // guest who created it in this session may see label/receipt/claim actions
    // and private delivery notes. Everyone else just tracks the package.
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
@endphp
<article class="trk-result trk-result--{{ $shipment->status }}" aria-label="{{ __('ui.public.tracking.tracking_result_for') }} {{ $number }}">
    {{-- Tracking ID, copy, share and "track another" all live inside the purple
         hero now (the old white titlebar above the hero has been removed). --}}
    <header class="phase3-view__hero">
        <div class="phase3-view__hero-inner">
            <div class="phase3-view__hero-top">
                <button type="button" class="phase3-view__tracking-row" data-trk-copy="{{ $number }}" aria-label="{{ __('ui.public.tracking.copy_tracking_number') }} {{ $number }}" title="{{ __('ui.public.tracking.copy_tracking_number') }}">
                    <span class="phase3-view__tracking-id">
                        <span class="phase3-view__tracking-hash" aria-hidden="true">#</span>
                        <span class="phase3-view__tracking-number">{{ $number }}</span>
                    </span>
                    <svg class="trk-shared-icon trk-shared-icon--small" aria-hidden="true" focusable="false"><use href="#formatting_copy"></use></svg>
                </button>
                <div class="phase3-view__hero-links">
                    <button type="button" class="phase3-hero-icon-btn" data-trk-share="{{ $number }}" data-trk-share-url="/portal/track?number={{ urlencode($number) }}" aria-label="{{ __('ui.public.tracking.share_tracking_number') }} {{ $number }}" title="{{ __('ui.public.tracking.share_this_tracking_result') }}">
                        <svg class="trk-shared-icon trk-shared-icon--small" aria-hidden="true" focusable="false"><use href="#utility_share"></use></svg>
                    </button>
                    <a class="phase3-hero-icon-btn" href="/portal/track" aria-label="{{ __('ui.public.track.track_another_shipment') }}" title="{{ __('ui.public.track.track_another_shipment') }}">
                        <svg class="trk-shared-icon trk-shared-icon--small" aria-hidden="true" focusable="false"><use href="#loupe"></use></svg>
                    </a>
                </div>
            </div>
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

            @if($isDelivered)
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

            @include('public.tracking.latest-scan', ['shipment' => $shipment, 'number' => $number, 'index' => $index])

            @include('public.tracking.travel-history', ['shipment' => $shipment, 'index' => $index])

            @include('public.tracking.shipment-facts', ['shipment' => $shipment, 'canManage' => $canManage])

            @if(\App\Models\Setting::getValue('tracking_subscriptions_enabled', '1') === '1')
                @include('public.tracking.notify-form', ['number' => $number, 'uid' => 'res' . $index, 'showNumberField' => false])
            @endif

            @if($canManage)
                <div class="trk-actions">
                    <a href="{{ route('portal.claims.create', ['tracking' => $number]) }}">{{ __('ui.public.tracking.report_a_missing_package') }}</a>
                    @if($shipment->status === 'delivered')
                        <a href="/portal/support">{{ __('ui.public.tracking.obtain_proof_of_delivery') }}</a>
                    @endif
                    @if(\App\Models\Setting::getValue('pdf_labels_enabled', '1') === '1')
                        <a href="{{ route('portal.shipments.label', $shipment) }}">{{ __('ui.public.tracking.print_shipping_label_pdf') }}</a>
                        <a href="{{ route('portal.shipments.receipt', $shipment) }}">{{ __('ui.public.tracking.download_receipt_pdf') }}</a>
                    @endif
                </div>
            @else
                <p class="trk-note trk-signin-note">
                    {{ app()->getLocale() === 'es'
                        ? 'Inicia sesión con el correo electrónico usado para este envío para ver la etiqueta, el recibo o reportar un paquete faltante.'
                        : 'Sign in with the e-mail address used for this shipment to view the label, receipt, or report a missing package.' }}
                    <a href="/portal/login">{{ app()->getLocale() === 'es' ? 'Iniciar sesión' : 'Sign in' }}</a>
                </p>
            @endif

            @if($canManage)
                @if($shipment->delivery_instructions)
                    <p class="trk-note"><strong>{{ __('ui.public.tracking.delivery_instructions') }}</strong> {{ $shipment->delivery_instructions }}</p>
                @endif
                @if($shipment->notes)
                    <p class="trk-note"><strong>{{ __('ui.public.tracking.notes') }}</strong> {{ $shipment->notes }}</p>
                @endif
            @endif
        </div>
    </div>
</article>
