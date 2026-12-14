@php
    $latestEvent = $shipment->events->sortByDesc('event_at')->first();
    $latestUid = 'scan' . ($index ?? 0);
    $mapQuery = $latestEvent
        ? trim(implode(', ', array_filter([$latestEvent->city ?? null, $latestEvent->state ?? null])))
        : '';
    $shareUrl = '/portal/track?number=' . urlencode($number);
@endphp
@if($latestEvent)
    {{-- Latest scan location card: pin icon, scan details, click-only Google
         Maps search for the latest city/state, and an inline share action. --}}
    <section class="trk-latest" aria-labelledby="trk-latest-title-{{ $latestUid }}">
        <div class="trk-latest__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="24" height="24" focusable="false">
                <path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7Zm0 9.6A2.6 2.6 0 1 1 12 6.4a2.6 2.6 0 0 1 0 5.2Z" fill="currentColor"/>
            </svg>
        </div>
        <div class="trk-latest__main">
            <p class="trk-latest__eyebrow" id="trk-latest-title-{{ $latestUid }}">Latest scan</p>
            <p class="trk-latest__status">{{ $latestEvent->typeLabel() }}</p>
            @if($latestEvent->locationLabel())
                <p class="trk-latest__location">{{ $latestEvent->locationLabel() }}</p>
            @endif
            <p class="trk-latest__time">{{ $latestEvent->event_at->format('n/j/Y') }} at {{ $latestEvent->event_at->format('g:i a') }}</p>
        </div>
        <div class="trk-latest__actions">
            @if($mapQuery !== '')
                <a class="trk-latest__map" href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($mapQuery) }}" target="_blank" rel="noopener noreferrer">
                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7Zm0 9.6A2.6 2.6 0 1 1 12 6.4a2.6 2.6 0 0 1 0 5.2Z" fill="currentColor"/></svg>
                    Open in Maps
                </a>
            @endif
            <button type="button" class="trk-latest__share" data-trk-share="{{ $number }}" data-trk-share-url="{{ $shareUrl }}" aria-label="{{ __('ui.public.tracking.share_tracking_number') }} {{ $number }}">
                <svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false"><path d="M18 16.1a3 3 0 0 0-2 .8l-7.1-4.2a3.1 3.1 0 0 0 0-1.4L16 7.1a3 3 0 1 0-1-2.1v.4L7.9 9.6a3 3 0 1 0 0 4.8L15 18.6v.3a3 3 0 1 0 3-2.8Z" fill="currentColor"/></svg>
                Share
            </button>
        </div>
    </section>
@endif
