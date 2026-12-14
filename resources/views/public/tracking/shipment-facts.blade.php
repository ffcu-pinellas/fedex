@php
    $canManage = $canManage ?? false;
    $privateRows = ['SHIP FROM', 'SHIP TO', 'DECLARED VALUE', 'COD AMOUNT', 'INSURANCE', 'SPECIAL HANDLING', 'BILLING REFERENCE', 'HOLD REQUEST', 'NOTES', 'CONTENTS', 'SIGNATURE REQUIRED'];
    $rowVisible = fn ($row) => ! empty($row[1]) && ($canManage || ! in_array($row[0], $privateRows, true));
    $serviceName = $shipment->service->name ?? 'FedEx Service';
    $pieces = max(1, (int) ($shipment->packages ?: 1));
    $weightKg = (float) $shipment->weight_kg;
    $weightText = $weightKg > 0
        ? number_format($weightKg, 2) . ' kg (' . number_format($weightKg * 2.20462, 2) . ' lb)'
        : null;
    $dimsText = ($shipment->length_cm && $shipment->width_cm && $shipment->height_cm)
        ? rtrim(rtrim(number_format((float) $shipment->length_cm, 1), '0'), '.') . ' × '
            . rtrim(rtrim(number_format((float) $shipment->width_cm, 1), '0'), '.') . ' × '
            . rtrim(rtrim(number_format((float) $shipment->height_cm, 1), '0'), '.') . ' cm'
        : null;
    $deliveredAt = $shipment->delivered_at ?: ($shipment->status === 'delivered' ? $shipment->pod_at : null);
    // pod_by is a human-readable name now (legacy rows held a user id, resolved
    // through podBy); read both shapes defensively.
    $signedByName = $shipment->pod_by ?: ($shipment->podBy?->name ?? null);
    $signedBy = $deliveredAt ? ($signedByName ?: 'Signature not required') : null;
    $addressLine = function ($name, $address, $city, $state, $postal, $country) {
        $locality = trim(trim(implode(', ', array_filter([$city, $state]))) . ' ' . $postal);
        return implode(' · ', array_filter([$name, $address, $locality, $country]));
    };
    $declared = (float) $shipment->declared_value;
    $cod = (float) $shipment->cod_amount;
    $insurance = (float) $shipment->insurance_amount;
    $billingRef = $shipment->billing_ref_po ?: $shipment->billing_ref_invoice ?: $shipment->billing_ref_dept;

    $boxes = [
        [
            'title' => __('ui.public.tracking.shipment_overview'),
            'icon' => 'brand_ship_s',
            'rows' => array_filter([
                ['TRACKING NUMBER', $shipment->tracking_number],
                ['SHIP FROM', $addressLine($shipment->sender_name, $shipment->sender_address, $shipment->sender_city, $shipment->sender_state, $shipment->sender_postal, $shipment->sender_country)],
                ['SHIP TO', $addressLine($shipment->recipient_name, $shipment->recipient_address, $shipment->recipient_city, $shipment->recipient_state, $shipment->recipient_postal, $shipment->recipient_country)],
                ['SHIP DATE', optional($shipment->created_at)->format('n/j/Y')],
                [$deliveredAt ? 'DELIVERED' : 'ESTIMATED DELIVERY', $deliveredAt
                    ? $deliveredAt->format('n/j/Y') . ' at ' . $deliveredAt->format('g:i a')
                    : ($shipment->estimated_delivery_at ? $shipment->estimated_delivery_at->format('n/j/Y') . ' before ' . $shipment->estimated_delivery_at->format('g:i a') : null)],
                ['SIGNATURE', $signedBy],
            ], $rowVisible),
        ],
        [
            'title' => __('ui.common.nav.services'),
            'icon' => 'brand_ground_truck_s',
            'rows' => array_filter([
                ['SERVICE', $serviceName],
                ['PACKAGING', $shipment->contents_type],
                ['PIECES', $pieces],
                ['TOTAL WEIGHT', $weightText],
                ['DIMENSIONS', $dimsText],
                ['DECLARED VALUE', $declared > 0 ? number_format($declared, 2) : null],
                ['COD AMOUNT', $cod > 0 ? number_format($cod, 2) : null],
                ['INSURANCE', $insurance > 0 ? number_format($insurance, 2) : null],
            ], $rowVisible),
        ],
        [
            'title' => __('ui.common.fields.package_details'),
            'icon' => 'brand_weight_lbs_s',
            'rows' => array_filter([
                ['SHIPPER', $shipment->sender_name ?: $addressLine(null, null, $shipment->sender_city, $shipment->sender_state, null, $shipment->sender_country)],
                ['RECIPIENT', $shipment->recipient_name ?: $addressLine(null, null, $shipment->recipient_city, $shipment->recipient_state, null, $shipment->recipient_country)],
                ['CONTENTS', $shipment->contents_detail ?: $shipment->contents_type],
                ['SPECIAL HANDLING', $shipment->delivery_instructions],
                ['SIGNATURE REQUIRED', $shipment->remote_sign ? 'Yes' : 'No'],
                ['BILLING REFERENCE', $billingRef],
                ['HOLD REQUEST', $shipment->hold_location_id ? (optional($shipment->holdLocation)->name ?? 'FedEx location') : null],
                ['NOTES', $shipment->notes],
            ], $rowVisible),
        ],
    ];
@endphp
{{-- Hidden by default; the customer opens "Shipment overview" from the dropdown. --}}
<details class="trk-overview">
    <summary class="trk-overview__summary">
        <span class="trk-overview__title">{{ __('ui.public.tracking.shipment_overview') }}</span>
        <svg class="trk-overview__chevron" width="18" height="18" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M3 6l5 5 5-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </summary>
    <div class="trk-overview__body">
@foreach($boxes as $box)
    <div class="shipment-facts-box mt-8 mb-7">
        <div class="header">
            <svg class="fdx-c-icon fdx-u-color--purple shipmentDetailIcon" aria-hidden="true" focusable="false"><use href="#{{ $box['icon'] }}"></use></svg>
            <div class="fdx-c-heading fdx-c-heading--h5 fdx-u-pl--2">{{ $box['title'] }}</div>
        </div>
        <div class="body">
            <table class="shipment-fact-table fdx-c-table fdx-c-table--default mt-2 mb-2">
                <tbody class="fdx-c-table__tbody fdx-c-table__tbody--zebra">
                    @foreach($box['rows'] as $row)
                        <tr class="fdx-c-table__tbody__tr">
                            <td class="fdx-u-pb--1 fdx-u-pl--5 fdx-u-pt--1 shipment-facts-item-title">
                                <span class="fdx-c-eyebrow fdx-c-eyebrow--extra-small">{{ $row[0] }}</span>
                            </td>
                            <td class="fdx-u-text--normal fdx-u-font-size--small fdx-u-line-height--large fdx-u-pl--4 fdx-u-pt--1 fdx-u-pb--1">{{ $row[1] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endforeach
    </div>
</details>
