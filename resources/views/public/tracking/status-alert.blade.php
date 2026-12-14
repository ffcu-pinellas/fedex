@php
    $alertStatuses = ['exception', 'on_hold', 'cancelled', 'returned'];
    $needsAlert = in_array($shipment->status, $alertStatuses, true) || $shipment->hold_location_id;
    $lastEvent = $shipment->events->sortByDesc('event_at')->first();
    $alertTitle = $shipment->statusLabel();

    if ($shipment->status === 'exception') {
        $alertCopy = __('ui.public.tracking.a_delivery_exception_has_occurred_fedex_is_wor');
    } elseif ($shipment->status === 'on_hold') {
        $alertCopy = __('ui.public.tracking.this_shipment_is_temporarily_on_hold_updates_a');
    } elseif ($shipment->status === 'cancelled') {
        $alertCopy = __('ui.public.tracking.this_shipment_was_cancelled_contact_fedex_cust');
    } elseif ($shipment->status === 'returned') {
        $alertCopy = __('ui.public.tracking.this_shipment_is_being_returned_to_the_shipper');
    } else {
        $alertCopy = null;
    }
@endphp
@if($needsAlert)
    <div class="trk-shared-aria-live trk-status-alert">
        <div class="trk-alert" role="alert">
            <span class="trk-alert__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false">
                    <path d="M5.2 5.2 18.8 18.8M18.8 5.2 5.2 18.8" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round"/>
                </svg>
            </span>
            <div class="trk-alert__body">
                <p class="trk-alert__title">{{ $alertTitle }}</p>
                @if($alertCopy)
                    <p class="trk-alert__text">{{ $alertCopy }}</p>
                @endif
                @if($shipment->hold_location_id)
                    <p class="trk-alert__text">{{ __('ui.public.tracking.held_at') }} <strong>{{ optional($shipment->holdLocation)->name ?? 'a FedEx location' }}</strong>. Bring photo identification to pick it up.</p>
                @endif
                @if($lastEvent && $lastEvent->remark_visible)
                    <p class="trk-alert__text">{{ $lastEvent->remark_visible }}</p>
                @endif
                @if($shipment->delivery_instructions)
                    <p class="trk-alert__text"><strong>{{ __('ui.public.tracking.delivery_instructions') }}</strong> {{ $shipment->delivery_instructions }}</p>
                @endif
                <p class="trk-alert__actions">
                    <a class="trk-alert__cta" href="/portal/support">{{ mb_strtoupper(__('ui.common.nav.contact_customer_support')) }}</a>
                </p>
            </div>
        </div>
    </div>
@endif
