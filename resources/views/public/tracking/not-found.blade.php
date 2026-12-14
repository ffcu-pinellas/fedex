{{-- FedEx "Tracking not found" state (matches the FedEx error screenshot).
     Mounted inside the localized scraped FedEx tracking shell
     (PublicController::trackingShellResponse): the scraped marketing header and
     footer stay, while the landing module, H1, breadcrumb and "Take control"
     marketing content are removed. This fragment adds the white "FedEx®
     Tracking" bar (Track Another Shipment / Local Scan Time / Help) and the
     exact warning card sentence. "Track Another Shipment" goes to /portal/track,
     "Help" to /portal/support and "Local Scan Time" is a live local clock
     enhanced by tracking.js. --}}
<h1 class="trk-visually-hidden">Tracking not found</h1>

<div class="trk-notfound" data-trk-notfound>
    <div class="trk-subnav">
        <div class="trk-subnav__inner">
            <span class="trk-subnav__brand">FedEx<sup>®</sup> Tracking</span>
            <nav class="trk-subnav__links" aria-label="Tracking actions">
                <a class="trk-subnav__link" href="/portal/track">Track Another Shipment</a>
                <details class="trk-localtime">
                    <summary class="trk-subnav__link trk-localtime__summary">
                        <span>Local Scan Time</span>
                        <svg class="trk-localtime__chevron" width="14" height="9" viewBox="0 0 14 9" aria-hidden="true" focusable="false"><path d="M1 1l6 6 6-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </summary>
                    <div class="trk-localtime__panel" role="status">
                        <span class="trk-localtime__label">Local scan time</span>
                        <span class="trk-localtime__time" data-trk-local-clock>--:-- --</span>
                        <span class="trk-localtime__zone" data-trk-local-zone></span>
                    </div>
                </details>
                <a class="trk-subnav__link" href="/portal/support">Help</a>
            </nav>
        </div>
    </div>

    <div class="trk-notfound__body">
        <div class="trk-notfound__inner">
            <div class="trk-notfound__card" role="alert">
                <svg class="trk-notfound__icon" viewBox="0 0 28 25" width="27" height="24" aria-hidden="true" focusable="false">
                    <path d="M12.1 1.7 1.5 20.2c-.7 1.2.1 2.7 1.5 2.7h22c1.4 0 2.2-1.5 1.5-2.7L15.9 1.7c-.7-1.2-2.5-1.2-3.8 0Z" fill="none" stroke="#de002e" stroke-width="1.8" stroke-linejoin="round"/>
                    <path d="M14 8.2v5.6" fill="none" stroke="#de002e" stroke-width="2.1" stroke-linecap="round"/>
                    <circle cx="14" cy="17.5" r="1.25" fill="#de002e"/>
                </svg>
                <p class="trk-notfound__text">We can't find that tracking number. Please check with the shipper to make sure it's the correct one.</p>
            </div>
        </div>
    </div>
</div>
