@php
    /*
     * FedEx "Shipment facts" boxes (simplified detailed tracking).
     *
     * Desktop boxes carry the purple brand icons; the mobile accordion boxes
     * render header text only. Rows and groupings mirror the FedEx page:
     *   Shipment overview: TRACKING NUMBER / DELIVERED TO / SHIP DATE /
     *                      STANDARD TRANSIT / DELIVERED (with help tooltips)
     *   Services:          SERVICE / TERMS / SPECIAL HANDLING SECTION
     *   Package details:   WEIGHT / TOTAL PIECES / TOTAL SHIPMENT WEIGHT / PACKAGING
     * Private shipment details (names, addresses, declared value, ...) are
     * intentionally not shown on the public tracking page, matching FedEx.
     */
    $variant = $variant ?? 'desktop';
    $withIcons = $variant !== 'mobile';
    $canManage = $canManage ?? false;

    $deliveredAt = $shipment->delivered_at ?: ($shipment->status === 'delivered' ? $shipment->pod_at : null);
    $firstEvent = $shipment->events->sortBy('event_at')->first();
    $shipDate = $firstEvent?->event_at ?: $shipment->created_at;

    $lbs = null;
    $kgs = null;
    $weightKg = (float) $shipment->weight_kg;
    if ($weightKg > 0) {
        $kgs = rtrim(rtrim(number_format($weightKg, 2), '0'), '.');
        $lbs = rtrim(rtrim(number_format($weightKg * 2.20462, 1), '0'), '.');
        if ($lbs === '' || $lbs === '-') { $lbs = '0'; }
        if ($kgs === '' || $kgs === '-') { $kgs = '0'; }
    }
    $weightText = $lbs !== null ? $lbs . ' lbs / ' . $kgs . ' kgs' : null;

    $specialHandling = null;
    if ($canManage && $shipment->delivery_instructions) {
        $specialHandling = $shipment->delivery_instructions;
    } else {
        $parts = ['Deliver Weekday', $shipment->recipient_residential === false ? 'Commercial Delivery' : 'Residential Delivery'];
        $specialHandling = implode(', ', $parts);
    }

    $packaging = ($shipment->contents_type === 'documents') ? 'FedEx Envelope' : null;

    // Each row: [label, value, tooltip aria-label, tooltip title]
    $boxes = [
        [
            'title' => __('ui.public.tracking.shipment_overview'),
            'icon' => 'brand_ship_s',
            'rows' => array_values(array_filter([
                ['TRACKING NUMBER', $shipment->tracking_number, null, null],
                $deliveredAt
                    ? ['DELIVERED TO', $shipment->recipient_residential === false ? 'Business' : 'Residence', null, null]
                    : null,
                $shipDate
                    ? ['SHIP DATE', $shipDate->format('m/d/Y'), 'Ship Date help tooltip', 'The date the shipment was processed by FedEx or the date the tracking number was created.']
                    : null,
                $shipment->estimated_delivery_at
                    ? ['STANDARD TRANSIT', $shipment->estimated_delivery_at->format('m/d/Y') . ' before ' . $shipment->estimated_delivery_at->format('g:i a'), 'Standard transit help tooltip', 'The estimated delivery date and time based on the service standard transit time.']
                    : null,
                $deliveredAt
                    ? ['DELIVERED', $deliveredAt->format('m/d/Y') . ' at ' . $deliveredAt->format('g:i a'), 'Delivery Date Tooltiptooltip', 'The date and time the shipment was delivered.']
                    : null,
            ])),
        ],
        [
            'title' => __('ui.common.nav.services'),
            'icon' => 'brand_ground_truck_s',
            'rows' => array_values(array_filter([
                ['SERVICE', $shipment->service->name ?? 'FedEx Service', null, null],
                ['TERMS', 'Shipper', null, null],
                ['SPECIAL HANDLING SECTION', $specialHandling, null, null],
            ])),
        ],
        [
            'title' => __('ui.common.fields.package_details'),
            'icon' => 'brand_weight_lbs_s',
            'rows' => array_values(array_filter([
                ['WEIGHT', $weightText, null, null],
                ['TOTAL PIECES', (string) max(1, (int) ($shipment->packages ?: 1)), null, null],
                ['TOTAL SHIPMENT WEIGHT', $weightText, null, null],
                ['PACKAGING', $packaging, null, null],
            ])),
        ],
    ];
@endphp
@foreach($boxes as $box)
    <div class="shipment-facts-box mt-8 mb-7">
        <div class="header">
            @if($withIcons)
                <svg aria-hidden="true" class="fdx-c-icon fdx-u-color--purple fdx-u-font-size--h3 shipmentDetailIcon" focusable="false"><use href="#{{ $box['icon'] }}"></use></svg>
            @endif
            <div class="fdx-c-heading fdx-c-heading--h5 fdx-u-pl--2"> {{ $box['title'] }} </div>
        </div>
        <div class="body">
            <table class="shipment-fact-table fdx-c-table fdx-c-table--default mt-2 mb-2">
                <tbody class="fdx-c-table__tbody fdx-c-table__tbody--zebra">
                    @foreach($box['rows'] as $row)
                        <tr class="fdx-c-table__tbody__tr">
                            <trk-shared-shipment-facts-list class="fdx-u-display--flex">
                                <td data-label="Package" class="fdx-o-grid__item--6@x-small-only fdx-u-pb--1 fdx-u-pl--5 fdx-u-pt--1 shipment-facts-item-title">
                                    <span class="fdx-c-eyebrow fdx-c-eyebrow--extra-small"> {{ $row[0] }} </span>
                                    @if($row[2])
                                        <span class="fdx-c-tooltip trk-facts-tooltip">
                                            <button type="button" class="fdx-c-tooltip__button" aria-label="{{ $row[2] }}" title="{{ $row[3] }}">
                                                <svg aria-hidden="true" focusable="false" class="fdx-c-icon"><use href="#questionmark-circle"></use></svg>
                                            </button>
                                        </span>
                                    @endif
                                </td>
                                <td data-label="Package" class="fdx-o-grid__item--6@x-small-only fdx-u-text--normal fdx-u-font-size--small fdx-u-line-height--large fdx-u-pl--4 fdx-u-pt--1 fdx-u-pb--1"> {{ $row[1] }} </td>
                            </trk-shared-shipment-facts-list>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endforeach
