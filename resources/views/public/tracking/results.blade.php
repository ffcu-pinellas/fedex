{{-- Tracking results fragment mounted inside the localized scraped FedEx
     tracking shell (PublicController::trackingShellResponse). Layout-independent:
     the shell supplies the FedEx header/footer/breadcrumb; this renders the
     flash messages, one result card per tracking number (or the per-number
     no-results alert), the "Track another shipment" form and the shared help
     panel. Also used by the Blade fallback (public/track.blade.php). --}}
@php
    $number = $number ?? '';
    $shipment = $shipment ?? null;
@endphp
<div class="trk-page track-shared-wrapper trk-shell-results">
    <div class="trk-shell-results__inner">
        <div class="trk-shared-aria-live screen-reader-only" role="status" aria-live="polite" aria-atomic="true" data-trk-announce></div>

        @if(session('success') || (isset($errors) && $errors->any()))
            <div class="trk-flashes" aria-live="polite">
                @if(session('success'))
                    <div class="trk-flash trk-flash--success" role="status">{{ session('success') }}</div>
                @endif
                @if(isset($errors) && $errors->any())
                    <div class="trk-flash trk-flash--error" role="alert">
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif

        <div class="trk-results">
            @foreach($results as $index => $result)
                @if($index > 0)
                    <hr class="trk-result-divider">
                @endif
                @if($result['shipment'])
                    @include('public.tracking.result', ['result' => $result, 'index' => $index])
                @else
                    @include('public.tracking.no-results', ['number' => $result['number'], 'validation' => $result['validation'], 'uid' => 'nr' . $index, 'index' => $index])
                @endif
            @endforeach

            <hr class="fdx-c-line fdx-c-line--default fdx-c-line--spaced">
            <h2 class="fdx-c-heading fdx-c-heading--h4">{{ __('ui.public.track.track_another_shipment') }}</h2>
            @include('public.tracking.search-form', ['number' => '', 'variant' => 'plain', 'uid' => 'again'])
        </div>

        @includeIf('partials.support-help', ['context' => 'tracking', 'shipment' => $shipment])
    </div>
</div>
