@php
    /*
     * FedEx travel history (simplified detailed tracking).
     *
     * Desktop renders one table row per scan DATE with the day's scans in
     * ascending order; mobile renders the same groups newest-first. The
     * latest scan overall carries the active arrow-in-circle icon, every
     * other scan a dark-grey circle. The vertical progress bar is placed on
     * the first chronological scan (desktop) / latest scan (mobile) and its
     * height is set by tracking.js (data-trk-progress-bar), exactly like the
     * FedEx app measures it.
     */
    $mode = $mode ?? 'desktop';
    $isMobile = $mode === 'mobile';
    $allEvents = $shipment->events->sortBy('event_at')->values();
    $latestEvent = $allEvents->last();
    $groups = $allEvents->groupBy(fn ($e) => $e->event_at->format('Y-m-d'));
    if ($isMobile) {
        $groups = $groups->reverse();
    }
    $dateFormat = $isMobile ? 'l, n/j/Y' : 'l, n/j/y';
    $firstChronological = $allEvents->first();
@endphp
<div class="travel-history-new-component">
    <table role="presentation" class="@if($isMobile) fdx-u-mt--3@x-small @else fdx-u-mt--11@medium fdx-u-mt--3@x-small fdx-u-border--top@medium-wide @endif fdx-c-table fdx-c-table--default">
        <caption class="screen-reader-only">{{ __('ui.public.tracking.travel_history') }}</caption>
        <thead class="screen-reader-only">
            <tr>
                <th @if(!$isMobile) id="date_header_{{ $index ?? 0 }}" @endif scope="col">{{ __('ui.common.fields.date') }}</th>
                <th @if(!$isMobile) id="time_header_{{ $index ?? 0 }}" @endif scope="col">{{ __('ui.public.tracking.time_status_and_location') }}</th>
            </tr>
        </thead>
        <tbody class="fdx-c-table__tbody fdx-c-table__tbody--zebra">
            @forelse($groups as $dayEvents)
                @php
                    $dayEvents = $isMobile ? $dayEvents->sortByDesc('event_at')->values() : $dayEvents->sortBy('event_at')->values();
                    $dayDate = $dayEvents->first()->event_at;
                @endphp
                <tr class="fdx-c-table__tbody__tr travel-history-table__row">
                    <td class="fdx-c-table__tbody__td fdx-u-pl--5@medium-wide vertical-align-top fdx-u-fontsize--small travel-history-table__scan-event-date">
                        <span class="fdx-u-fontweight--regular">{{ $dayDate->format($dateFormat) }}</span>
                    </td>
                    <td class="fdx-c-table__tbody__td travel-history__scan-details">
                        <div class="fdx-o-grid">
                            @foreach($dayEvents as $event)
                                @php
                                    $isLatest = $latestEvent && $event->is($latestEvent);
                                    $hasBar = $isMobile ? $isLatest : ($firstChronological && $event->is($firstChronological));
                                    $location = $event->locationLabel();
                                    // FedEx uppercases facility locations; the delivered
                                    // city stays in normal case.
                                    if ($location !== '' && $event->type !== 'delivered') {
                                        $location = mb_strtoupper($location);
                                    }
                                @endphp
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
                                                    @if($hasBar)
                                                        <div class="travel-history__progress-bar {{ $isMobile ? 'travel-history__progress-bar-descending' : 'travel-history__progress-bar-ascending' }}" data-trk-progress-bar aria-hidden="true"></div>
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
                                        @if(! empty($event->photo_path))
                                            <a href="{{ route('portal.track.eventPhoto', $event) }}" target="_blank" rel="noopener" class="trk-event-photo-link">
                                                <img src="{{ route('portal.track.eventPhoto', $event) }}?thumb=1" alt="{{ __('ui.public.tracking.shipment_photo') }}" loading="lazy" class="trk-event-photo">
                                            </a>
                                        @endif
                                    </div>
                                    <div class="fdx-o-grid__item fdx-o-grid__item--4 fdx-o-grid__item--12@x-small-only fdx-o-grid__item--12@small-only fdx-u-fontweight--regular">{{ $location }}</div>
                                </div>
                            @endforeach
                        </div>
                    </td>
                </tr>
            @empty
                <tr class="fdx-c-table__tbody__tr travel-history-table__row">
                    <td class="fdx-c-table__tbody__td fdx-u-pl--5@medium-wide vertical-align-top fdx-u-fontsize--small travel-history-table__scan-event-date">
                        <span class="fdx-u-fontweight--regular">{{ optional($shipment->created_at)->format($dateFormat) }}</span>
                    </td>
                    <td class="fdx-c-table__tbody__td travel-history__scan-details">
                        <div class="fdx-o-grid">
                            <div class="fdx-o-grid__row fdx-u-mb--3 fdx-u-fontsize--extra-small travel-history__scan-event">
                                <div class="fdx-o-grid__item fdx-o-grid__item--2 fdx-o-grid__item--12@x-small-only fdx-o-grid__item--12@small-only">
                                    <div class="fdx-o-grid">
                                        <div class="fdx-o-grid__row fdx-o-grid__row--row-reverse@x-small-only fdx-o-grid__row--row-reverse@small-only">
                                            <div class="fdx-o-grid__item fdx-o-grid__item--4 fdx-u-align--center travel-history__progress-bar-icon travel-history__progress-bar-default-icon">
                                                <svg class="trk-shared-icon trk-shared-icon-dark-grey-circle trk-shared-icon--tiny" role="presentation" focusable="false" aria-hidden="true"><use href="#circle-filled-dark-grey"></use></svg>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="fdx-o-grid__item fdx-o-grid__item--6 fdx-o-grid__item--12@x-small-only fdx-o-grid__item--12@small-only">
                                    <span class="fdx-u-display--block fdx-u-fontweight--medium">{{ __('ui.public.tracking.label_created') }}</span>
                                    <span class="travel-history__event-details fdx-u-fontsize--small">{{ __('ui.public.tracking.waiting_for_the_first_scan_by_fedex') }}</span>
                                </div>
                                <div class="fdx-o-grid__item fdx-o-grid__item--4 fdx-o-grid__item--12@x-small-only fdx-o-grid__item--12@small-only fdx-u-fontweight--regular"></div>
                            </div>
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
