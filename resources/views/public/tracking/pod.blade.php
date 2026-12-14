@php
    $podUid = 'pod' . ($index ?? 0);
    $podBase = '/portal/track/pod/' . rawurlencode($number) . '/';
    $photoUrl = $podBase . 'photo';
    $signatureUrl = $podBase . 'signature';
@endphp
{{-- Public proof of delivery (delivered shipments only). Images are served by
     GET /portal/track/pod/{tracking}/{photo|signature} (delivered + file exists),
     with ?download=1 forcing an attachment response. --}}
<section class="trk-pod" aria-labelledby="trk-pod-title-{{ $podUid }}">
    <div class="trk-pod__head">
        <span class="trk-pod__badge" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" focusable="false"><path d="M12 2.2a9.8 9.8 0 1 0 0 19.6 9.8 9.8 0 0 0 0-19.6Zm4.9 7.6-6 6.3a1 1 0 0 1-1.5 0L6.9 13.4a1 1 0 0 1 1.5-1.4l1.7 1.9 5.3-5.6a1 1 0 0 1 1.5 1.5Z" fill="currentColor"/></svg>
        </span>
        <div class="trk-pod__heading">
            <h2 class="trk-pod__title" id="trk-pod-title-{{ $podUid }}">Proof of delivery</h2>
            @if($deliveredAt)
                <p class="trk-pod__sub">Delivered {{ $deliveredAt->format('n/j/Y') }} at {{ $deliveredAt->format('g:i a') }}</p>
            @endif
        </div>
    </div>

    @if($signedByName || $podLocation)
        <dl class="trk-pod__meta">
            @if($signedByName)
                <div class="trk-pod__meta-item">
                    <dt>Signed by</dt>
                    <dd>{{ $signedByName }}</dd>
                </div>
            @endif
            @if($podLocation)
                <div class="trk-pod__meta-item">
                    <dt>Left with / Delivery location</dt>
                    <dd>{{ $podLocation }}</dd>
                </div>
            @endif
        </dl>
    @endif

    @if($hasPodPhoto || $hasPodSignature)
        <div class="trk-pod__media">
            @if($hasPodPhoto)
                <figure class="trk-pod__figure">
                    <a class="trk-pod__frame" href="{{ $photoUrl }}" target="_blank" rel="noopener">
                        <img class="trk-pod__img" src="{{ $photoUrl }}" alt="Delivery photo for shipment {{ $number }}" loading="lazy" decoding="async">
                    </a>
                    <figcaption class="trk-pod__caption">
                        <span class="trk-pod__caption-label">Delivery photo</span>
                        <span class="trk-pod__caption-links">
                            <a href="{{ $photoUrl }}" target="_blank" rel="noopener">View</a>
                            <a href="{{ $photoUrl }}?download=1">Download</a>
                        </span>
                    </figcaption>
                </figure>
            @endif
            @if($hasPodSignature)
                <figure class="trk-pod__figure trk-pod__figure--signature">
                    <a class="trk-pod__frame" href="{{ $signatureUrl }}" target="_blank" rel="noopener">
                        <img class="trk-pod__img trk-pod__img--signature" src="{{ $signatureUrl }}" alt="Signature for shipment {{ $number }}" loading="lazy" decoding="async">
                    </a>
                    <figcaption class="trk-pod__caption">
                        <span class="trk-pod__caption-label">Signature</span>
                        <span class="trk-pod__caption-links">
                            <a href="{{ $signatureUrl }}" target="_blank" rel="noopener">View</a>
                            <a href="{{ $signatureUrl }}?download=1">Download</a>
                        </span>
                    </figcaption>
                </figure>
            @endif
        </div>
    @else
        <p class="trk-pod__empty">A delivery photo or signature wasn't captured for this shipment.</p>
    @endif

    <div class="trk-pod__foot">
        <p class="trk-pod__issue">Something not right with this delivery?</p>
        <a class="trk-pod__cta" href="/portal/claims/create?tracking={{ urlencode($number) }}&amp;reason=not_delivered">This wasn't delivered to me</a>
    </div>
</section>
