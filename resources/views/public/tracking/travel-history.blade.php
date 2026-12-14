@php
    $events = $shipment->events->sortByDesc('event_at')->values();
    $total = $events->count();
    $sectionsId = ($index ?? 0) === 0 ? 'travelpage' : 'travelpage-' . ($index ?? 0);
@endphp
<div class="trk-travel">
    <h2 id="{{ $sectionsId }}" class="fdx-c-heading fdx-c-heading--h3 fdx-u-mb--4">{{ __('ui.public.tracking.travel_history_2') }}</h2>
    <div class="travel-history-new-component">
        <table role="presentation" class="fdx-c-table fdx-c-table--default travel-history-table">
            <caption class="screen-reader-only">{{ __('ui.public.tracking.travel_history') }}</caption>
            <thead class="screen-reader-only">
                <tr>
                    <th id="date_header_{{ $index ?? 0 }}" scope="col">{{ __('ui.common.fields.date') }}</th>
                    <th id="time_header_{{ $index ?? 0 }}" scope="col">{{ __('ui.public.tracking.time_status_and_location') }}</th>
                </tr>
            </thead>
            <tbody class="fdx-c-table__tbody fdx-c-table__tbody--zebra">
                @forelse($events as $i => $event)
                    @php
                        $isLatest = $i === 0;
                        $hasConnector = $i < $total - 1;
                    @endphp
                    <tr class="fdx-c-table__tbody__tr travel-history-table__row">
                        <td class="fdx-c-table__tbody__td vertical-align-top fdx-u-fontsize--small travel-history-table__scan-event-date">
                            <span class="fdx-u-fontweight--regular">{{ $event->event_at->format('l, n/j/y') }}</span>
                        </td>
                        <td class="fdx-c-table__tbody__td travel-history__scan-details">
                            <div class="fdx-o-grid">
                                <div class="fdx-o-grid__row fdx-u-mb--3 fdx-u-fontsize--extra-small travel-history__scan-event">
                                    <div class="fdx-o-grid__item fdx-o-grid__item--2 fdx-o-grid__item--12@x-small-only fdx-o-grid__item--12@small-only">
                                        <div class="fdx-o-grid">
                                            <div class="fdx-o-grid__row fdx-o-grid__row--row-reverse@x-small-only fdx-o-grid__row--row-reverse@small-only">
                                                <div class="fdx-o-grid__item fdx-o-grid__item--8 fdx-o-grid__item--12@x-small-only fdx-u-align--right@medium-wide fdx-o-grid__item--12@small-only fdx-u-fontweight--regular">
                                                    <span>{{ $event->event_at->format('g:i A') }}</span>
                                                </div>
                                                <div class="fdx-o-grid__item fdx-o-grid__item--4 fdx-u-align--center travel-history__progress-bar-icon {{ $isLatest ? 'travel-history__progress-bar-active-icon' : 'travel-history__progress-bar-default-icon' }}">
                                                    <svg class="trk-shared-icon {{ $isLatest ? 'trk-shared-icon-arrow-to-right-in-circle-dark-grey trk-shared-icon--small' : 'trk-shared-icon-dark-grey-circle trk-shared-icon--tiny' }}" role="presentation" focusable="false" aria-hidden="true">
                                                        <use href="{{ $isLatest ? '#arrow-to-right-in-circle-dark-grey' : '#circle-filled-dark-grey' }}"></use>
                                                    </svg>
                                                    @if($hasConnector)
                                                        <div class="travel-history__progress-bar travel-history__progress-bar-ascending" aria-hidden="true"></div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="fdx-o-grid__item fdx-o-grid__item--6 fdx-o-grid__item--12@x-small-only fdx-o-grid__item--12@small-only">
                                        <span class="fdx-u-display--block fdx-u-fontweight--medium" data-test-id="travel-history-status">{{ $event->typeLabel() }}</span>
                                        @if($event->remark_visible)
                                            <span class="travel-history__event-details fdx-u-fontsize--small">{{ $event->remark_visible }}</span>
                                        @endif
                                    </div>
                                    <div class="fdx-o-grid__item fdx-o-grid__item--4 fdx-o-grid__item--12@x-small-only fdx-o-grid__item--12@small-only fdx-u-fontweight--regular">
                                        {{ $event->locationLabel() }}
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr class="fdx-c-table__tbody__tr travel-history-table__row">
                        <td class="fdx-c-table__tbody__td travel-history-table__scan-event-date">
                            <span class="fdx-u-fontweight--regular">{{ optional($shipment->created_at)->format('l, n/j/y') }}</span>
                        </td>
                        <td class="fdx-c-table__tbody__td travel-history__scan-details">
                            <div class="fdx-o-grid">
                                <div class="fdx-o-grid__row fdx-u-mb--3 fdx-u-fontsize--extra-small travel-history__scan-event">
                                    <div class="fdx-o-grid__item fdx-o-grid__item--12">
                                        <span class="fdx-u-display--block fdx-u-fontweight--medium">{{ __('ui.public.tracking.label_created') }}</span>
                                        <span class="travel-history__event-details">{{ __('ui.public.tracking.waiting_for_the_first_scan_by_fedex') }}</span>
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
