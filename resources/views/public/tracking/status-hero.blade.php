@php
    /*
     * FedEx phase3 purple status hero, shown above the simplified-detail
     * title navbar whenever the status needs prominence: every
     * not-yet-delivered shipment, and delivered shipments that carry POD
     * media (phase3-view__hero--has-ppod, paired with the signed-by line).
     * Delivered shipments without POD media render the plain simplified
     * detail page with no hero, matching the attached FedEx reference.
     *
     * Copy targets (the whole tracking row copies the number, like FedEx).
     */
    $isDeliveredHero = $shipment->status === 'delivered';
    $heroDate = $isDeliveredHero ? $deliveredAt : $shipment->estimated_delivery_at;
    $heroEyebrow = $isDeliveredHero ? 'DELIVERED' : mb_strtoupper($shipment->statusLabel());
    $heroWeekday = $heroDate ? $heroDate->format('l') : $shipment->statusLabel();
    $heroBetween = null;
    if ($isDeliveredHero && $deliveredAt) {
        $heroBetween = $deliveredAt->format('m/d/Y') . ' at ' . $deliveredAt->format('g:i a');
    } elseif (! $isDeliveredHero && $heroDate) {
        $heroBetween = $heroDate->format('m/d/Y');
    }
@endphp
<header class="phase3-view__hero phase3-view__hero--compact {{ $isDeliveredHero ? 'phase3-view__hero--delivered' : '' }} {{ ($hasPodMedia ?? false) ? 'phase3-view__hero--has-ppod' : '' }}">
    <div class="phase3-view__hero-inner">
        <button type="button" class="phase3-view__tracking-row" aria-label="Copy tracking number" data-trk-copy="{{ $number }}">
            <span class="phase3-view__tracking-id"><span aria-hidden="true" class="phase3-view__tracking-hash">#</span><span class="phase3-view__tracking-number">{{ $number }}</span></span>
            <span class="phase3-view__copy-icon" aria-hidden="true">
                <svg class="trk-shared-icon trk-shared-icon-copy trk-shared-icon--small" role="presentation" focusable="false"><use href="#formatting_copy"></use></svg>
            </span>
        </button>
        <div class="phase3-view__heading-block">
            <div class="phase3-view__heading-side">
                <div class="phase3-view__heading-text">
                    <div class="phase3-view__delivery-date-embed {{ $isDeliveredHero ? 'phase3-view__delivery-date-embed--delivered' : '' }}" @if($isDeliveredHero) style="--phase3-arriving-prefix: 'Arriving '; --phase3-delivered-prefix: 'Delivered ';" @endif>
                        <span data-test-id="delivery-date-header" class="fdx-c-eyebrow--extra-small-no-transform"> {{ $heroEyebrow }} </span><br>
                        <div>
                            <div data-test-id="delivery-date-text" class="fdx-u-flex-direction--column fdx-u-display--flex">
                                <span class="deliveryDateText">{{ $heroWeekday }}</span>
                                @if($heroBetween)
                                    <span class="deliveryDateTextBetween">{{ $heroBetween }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                    @if($isDeliveredHero)
                        <p class="phase3-view__signed-by"> Signed for by: {{ $signedByName ?: 'Signature not required' }} </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</header>
