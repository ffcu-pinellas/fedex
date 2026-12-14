@php
    $alertStatuses = ['exception', 'on_hold', 'cancelled', 'returned'];
    $needsAlert = in_array($shipment->status, $alertStatuses, true) || $shipment->hold_location_id;
    $variant = in_array($shipment->status, ['exception', 'cancelled', 'returned'], true) ? 'error' : 'warning';
    $lastEvent = $shipment->events->sortByDesc('event_at')->first();
@endphp
@if($needsAlert)
    <div class="trk-shared-aria-live trk-status-alert">
        <div class="fdx-c-message fdx-c-message--{{ $variant }}" role="alert">
            <span class="fdx-c-message__icon" aria-hidden="true">
                <svg class="fdx-c-icon" focusable="false"><use href="#cross"></use></svg>
            </span>
            <div class="fdx-c-message__body">
                <span class="fdx-c-message__title">{{ $shipment->statusLabel() }}</span>
                @if($shipment->status === 'exception')
                    <p>{{ __('ui.public.tracking.a_delivery_exception_has_occurred_fedex_is_wor') }}</p>
                @elseif($shipment->status === 'on_hold')
                    <p>{{ __('ui.public.tracking.this_shipment_is_temporarily_on_hold_updates_a') }}</p>
                @elseif($shipment->status === 'cancelled')
                    <p>{{ __('ui.public.tracking.this_shipment_was_cancelled_contact_fedex_cust') }}</p>
                @elseif($shipment->status === 'returned')
                    <p>{{ __('ui.public.tracking.this_shipment_is_being_returned_to_the_shipper') }}</p>
                @endif
                @if($shipment->hold_location_id)
                    <p>{{ __('ui.public.tracking.held_at') }} <strong>{{ optional($shipment->holdLocation)->name ?? 'a FedEx location' }}</strong>. Bring photo identification to pick it up.</p>
                @endif
                @if($lastEvent && $lastEvent->remark_visible)
                    <p>{{ $lastEvent->remark_visible }}</p>
                @endif
                @if($shipment->delivery_instructions)
                    <p><strong>{{ __('ui.public.tracking.delivery_instructions') }}</strong> {{ $shipment->delivery_instructions }}</p>
                @endif
                <p><a class="fdx-c-button fdx-c-button--primary fdx-c-button--condensed" href="/portal/support">{{ __('ui.common.nav.contact_customer_support') }}</a></p>
            </div>
        </div>
    </div>
@endif
