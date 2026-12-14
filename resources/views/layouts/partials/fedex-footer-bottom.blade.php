{{-- Exact FedEx "SJSON" footer bottom bar. Included by the portal, auth and
     public layouts so every page ends with the same copyright/legal strip. --}}
<div class="fdx-sjson-c-footer__bottom__wrapper">
    <div class="fdx-sjson-c-footer__nav__item">
        <div class="fdx-sjson-c-footer__nav__list-wrapper">
            <ul class="fdx-sjson-c-footer__bottom__list">
                <li>
                    <h3 class="fdx-sjson-c-footer__bottom__title">&copy; FedEx 1995-{{ date('Y') }}</h3>
                </li>
            </ul>
            <ul class="fdx-sjson-c-footer__bottom__list">
                <li class="fdx-sjson-c-footer__bottom__list__item">
                    <a href="https://www.fedex.com/en-us/sitemap.html" target="_self"
                       class="fdx-sjson-c-footer__bottom__list__item__link default"
                       data-analytics="ftr|link|Site Map">Site Map</a>
                </li>
                <li class="fdx-sjson-c-footer__bottom__list__item">
                    <a href="{{ url('/en-us/trust-center/privacy.html') }}" target="_self"
                       class="fdx-sjson-c-footer__bottom__list__item__link default"
                       data-analytics="ftr|link|Your Privacy Choices">Your Privacy Choices</a>
                </li>
                <li class="fdx-sjson-c-footer__bottom__list__item">
                    <a href="{{ url('/en-us/terms-of-use.html') }}" target="_self"
                       class="fdx-sjson-c-footer__bottom__list__item__link default"
                       data-analytics="ftr|link|Terms of Use">Terms of Use</a>
                </li>
            </ul>
        </div>
    </div>
</div>
