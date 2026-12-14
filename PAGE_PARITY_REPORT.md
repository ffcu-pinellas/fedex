# FedEx mirror parity report (final)

Generated: 2026-12-14T11:44:19+00:00 against `http://127.0.0.1:8000` (mirror: `fedex-mirror/`).

## Totals

| Metric | Count |
| --- | --- |
| Mirror HTML files enumerated | 339 |
| Excluded crawl artifacts (scraped 404s, dupes, internal `/_mirror` prefix, random service URLs) | 8 |
| **Pages audited** (query-string aliases counted separately) | **331** |
| Matched (local title == mirror title) | 284 |
| Intentional app pages (our page implements this URL) | 11 |
| Intentional redirects to our pages | 36 |
| Title mismatches (unexpected) | 0 |
| Still missing (non-200 / homepage fallback) | 0 |
| Query-string crawl aliases audited separately | 10 |
| Pages with external fetch-triggering refs (target: 0) | **0** |
| Unmirrored external fetch refs (target: 0) | **0** |
| Pages with external navigation links only (no auto-fetch) | 321 |
| Pages with third-party endpoint URLs in hidden inputs (blocked at runtime, app partials/route closure) | 0 |

## Page outcome breakdown

- `redirect` — 36
- `mirror_page` — 284
- `app_page` — 11

All served mirror pages are localised: absolute FedEx/CDN URLs are rewritten to local paths, analytics/beacons are neutralised, unknown external scripts/iframes are replaced with inert stubs. See `verify.php` for a re-runnable 25-page check.

## Before / after (baseline crawl audit -> current)

| Metric | Baseline | Current |
| --- | --- | --- |
| Non-200 local responses | 29 | 0 |
| Homepage fallbacks | 0 | 0 |
| Pages with external fetch refs | 9 | 0 |
| Unmirrored external fetch refs | 9 | 0 |
| Unexpected title mismatches | 5 | 0 |
| Intentional app pages / redirects | 0 / 0 | 11 / 36 |

Baseline used the original audit rules (crawl artifacts not yet excluded, redirects followed with no app-page classification); `report_baseline.*` is kept for reference.

## Still-missing pages

**None.** Every audited page returns 200 (or an intentional 3xx to a working page) with the expected title or is a documented intentional app page.

## Intentional redirects (legacy FedEx app URLs -> our pages)

| Mirror URL | Redirect target | Final title |
| --- | --- | --- |
| /accountupdate/go/EPPTHome/ | http://127.0.0.1:8000/portal/account | Login |
| /apps/printonline/ | http://127.0.0.1:8000/office | FedEx Office | Marketplace |
| /apps/shipadmin/ | http://127.0.0.1:8000/portal/admin/dashboard | Login |
| /ecap/ | http://127.0.0.1:8000/portal/claims | File a Claim | FedEx |
| /ecap/report/ | http://127.0.0.1:8000/portal/claims | File a Claim | FedEx |
| /eclaims/ | http://127.0.0.1:8000/portal/claims | File a Claim | FedEx |
| /en-us/blog.html | http://127.0.0.1:8000/_mirror/digital-blog.fedex.com | Digital Solutions Blog | FedEx |
| /en-us/create-account/account-management.html | http://127.0.0.1:8000/en-us/manage-account.html | Access & Manage Your FedEx Account | FedEx |
| /en-us/create-account.html | http://127.0.0.1:8000/en-us/open-account.html | Open a FedEx Account for Shipping Discounts & Offers | FedEx |
| /en-us/customer-support/faqs/business/freight-shipping/do-i-need-a-special-freight-account.html | http://127.0.0.1:8000/en-us/shipping/freight.html | Freight Shipping Services, Resources, and Rates | FedEx |
| /en-us/customer-support/faqs/business/freight-shipping.html | http://127.0.0.1:8000/en-us/shipping/freight.html | Freight Shipping Services, Resources, and Rates | FedEx |
| /en-us/open-account-old.html | http://127.0.0.1:8000/en-us/open-account.html | Open a FedEx Account for Shipping Discounts & Offers | FedEx |
| /en-us/printing.html | http://127.0.0.1:8000/office | FedEx Office | Marketplace |
| /en-us/shipping/freight-services/freight-1-3-business-day.html | http://127.0.0.1:8000/en-us/shipping/freight/air-freight/freight-1-3-business-day.html | 1, 2 or 3 Day Freight Delivery | FedEx |
| /en-us/shipping/international-economy.html | http://127.0.0.1:8000/en-us/shipping/international-1-5-day.html | Compare Your International Shipping Options | FedEx |
| /en-us/shipping/packing/how-to-pack.html | http://127.0.0.1:8000/en-us/shipping/packing.html | FedEx Packing Tips and How-to Guides | FedEx |
| /en-us/shipping/store/shipping-services.html | http://127.0.0.1:8000/en-us/shipping/services.html | Shipping Services | FedEx |
| /en-us/small-business/account-help-sales-consult.html | http://127.0.0.1:8000/en-us/small-business/sales-support.html | Sales Support for Small Businesses | FedEx |
| /es-us/printing.html | http://127.0.0.1:8000/office | FedEx Office | Marketplace |
| /fdmenrollment/ | http://127.0.0.1:8000/register | FedEx user ID and account registration |
| /fedextracking/ | http://127.0.0.1:8000/portal/track | Track a package | FedEx |
| /lite/lite-ship.html | http://127.0.0.1:8000/shippingplus/en-us/guest | Guest shipping — FedEx Ship Manager |
| /online/billing/ | http://127.0.0.1:8000/portal/support | Support | FedEx |
| /payment/ | http://127.0.0.1:8000/portal/support | Support | FedEx |
| /preferences/ | http://127.0.0.1:8000/portal/login | Login |
| /profile/en-us/ | http://127.0.0.1:8000/portal/login | Login |
| /profile/es-us/ | http://127.0.0.1:8000/portal/login | Login |
| /profile-overview/ | http://127.0.0.1:8000/portal/login | Login |
| /shippingplus/en-us/guest/ | http://127.0.0.1:8000/portal/ship/guest | Guest shipping — FedEx Ship Manager |
| /shippingplus/en-us/guest/pickup/schedule-pickup/ | http://127.0.0.1:8000/portal/ship/guest | Guest shipping — FedEx Ship Manager |
| /shippingplus/en-us/pickup/manage-pickups/ | http://127.0.0.1:8000/portal/ship/guest | Guest shipping — FedEx Ship Manager |
| /shippingplus/en-us/pickup/schedule-pickup/ | http://127.0.0.1:8000/portal/ship/guest | Guest shipping — FedEx Ship Manager |
| /shippingplus/en-us/shipments-overview/all-shipments/ | http://127.0.0.1:8000/portal/ship/guest | Guest shipping — FedEx Ship Manager |
| /shippingplus/en-us/tradeplanner/ | http://127.0.0.1:8000/portal/ship/guest | Guest shipping — FedEx Ship Manager |
| /shippingplus/es-us/guest/ | http://127.0.0.1:8000/portal/ship/guest | Guest shipping — FedEx Ship Manager |
| /wtrk/fedextracking/ | http://127.0.0.1:8000/portal/track | Track a package | FedEx |

## Intentional app pages (mirror URL implemented by our app)

| URL | App route | Local title | Status |
| --- | --- | --- | --- |
| /en-us/shipping/drop-off-package.html | /en-us/shipping/drop-off-package.html | Drop Off Packages | FedEx | 200 |
| /en-us/tracking/advanced.html | /en-us/tracking/advanced.html | Advanced Shipment Tracking | FedEx | 200 |
| /fedextrack/no-results-found.html | /fedextrack/{path} | Track a package | FedEx | 200 |
| /forgot-login-password/en-us/ | /forgot-login-password/{locale} | Forgot Your User ID or Password | 200 |
| / | / | Track & Ship Online or Find Nearby Locations | FedEx | 200 |
| /register/contact/ | /register/{path} | FedEx user ID and account registration | 200 |
| /register/ | /register | FedEx user ID and account registration | 200 |
| /secure-login/en-us/ | /secure-login/{locale} | Login | 200 |
| /secure-login/es-us/ | /secure-login/{locale} | Login | 200 |
| /secure-login/ | /secure-login | Login | 200 |
| /office | /office | FedEx Office | Marketplace | 200 |

## External fetch references remaining (target: 0)

**None.** No audited page issues an external network request for scripts, styles, images, fonts, frames or beacons.

## External endpoint URLs configured in page markup (not load fetches)

**None.**

## External navigation links only (allowed: no request unless clicked)

| Host | Links | Note |
| --- | --- | --- |
| www.facebook.com | 327 | navigation only (social / partner / store links) |
| twitter.com | 327 | navigation only (social / partner / store links) |
| www.instagram.com | 321 | navigation only (social / partner / store links) |
| www.linkedin.com | 327 | navigation only (social / partner / store links) |
| www.youtube.com | 327 | navigation only (social / partner / store links) |
| www.pinterest.com | 327 | navigation only (social / partner / store links) |
| fedexcares.com | 17 | navigation only (social / partner / store links) |
| www.lrqa.com | 1 | navigation only (social / partner / store links) |
| www.fedexfreight.com | 26 | navigation only (social / partner / store links) |
| get.adobe.com | 2 | navigation only (social / partner / store links) |
| isell.my.site.com | 44 | navigation only (social / partner / store links) |
| ical.fedexdigitalcalendar.com | 3 | navigation only (social / partner / store links) |
| apps.apple.com | 12 | navigation only (social / partner / store links) |
| play.google.com | 30 | navigation only (social / partner / store links) |
| itunes.apple.com | 21 | navigation only (social / partner / store links) |

Mirror pages rewrite FedEx-host navigation links to the local mirror copy. Residual external hosts above are third-party social / partner / app-store links kept as click-only links (per requirement: not fetch refs). App-rendered pages share the same Blade header/footer, which another workstream has also localised (its former `www.fedex.com` sitemap link and Coveo endpoints are gone from the rendered app pages).

## Mirrored CSS files with external url()/@import

| CSS file | Source external refs | Served external hosts | Served status |
| --- | --- | --- | --- |
| www.office.fedex.com/static/version1795495572/frontend/Fedex/office/default/css/styles-l.min.css | 2 |  | 200 |
| www.office.fedex.com/static/version1795495572/frontend/Fedex/office/default/css/styles-m.min.css | 2 |  | 200 |

Served CSS contains no external `url()`/`@import` (all localised or stubbed).

## Query-string crawl aliases (excluded from page count)

Audited: 10 (alias_redirected_to_app=3, alias_crawl_artifact=4, alias_ok=2, alias_app_page=1). Crawl artifacts are the `__q_` files with no manifest URL; the rest reach a local page or app redirect.

## Excluded crawl artifacts

- `crawl_artifact_path` — 8

## Sample verification (25 pages across sections)

From `verify.php` (run 2026-12-14T11:41:31+00:00): sample of 25 mirror pages across 51 sections, plus 16 intentional app pages; failures: **0**. Full detail in `verify.md`.

| # | URL | Status | Title correct | External fetch hosts | Result |
| --- | --- | --- | --- | --- | --- |
| 1 | /es-us/billing-online.html | 200 | yes | 0 | PASS |
| 2 | /en-us/about/company-structure.html | 200 | yes | 0 | PASS |
| 3 | /en-us/about.html | 200 | yes | 0 | PASS |
| 4 | /en-us/ancillary-clearance-service.html | 200 | yes | 0 | PASS |
| 5 | /en-us/billing-online/ltl-freight.html | 200 | yes | 0 | PASS |
| 6 | /en-us/billing-online.html | 200 | yes | 0 | PASS |
| 7 | /en-us/compatible.html | 200 | yes | 0 | PASS |
| 8 | /en-us/create-account/how-to-reset-forgot-password.html | 200 | yes | 0 | PASS |
| 9 | /en-us/custom-critical.html | 200 | yes | 0 | PASS |
| 10 | /en-us/customer-support/call-us.html | 200 | yes | 0 | PASS |
| 11 | /en-us/customer-support.html | 200 | yes | 0 | PASS |
| 12 | /en-us/delivery-manager/business-toolkit.html | 200 | yes | 0 | PASS |
| 13 | /en-us/delivery-manager.html | 200 | yes | 0 | PASS |
| 14 | /en-us/delivery-options/signature-services.html | 200 | yes | 0 | PASS |
| 15 | /en-us/digital/premium-features/sustainability-insights.html | 200 | yes | 0 | PASS |
| 16 | /en-us/electronic-trade-documents.html | 200 | yes | 0 | PASS |
| 17 | /en-us/email.html | 200 | yes | 0 | PASS |
| 18 | /en-us/holiday/consumer-shipping-delivery-guide.html | 200 | yes | 0 | PASS |
| 19 | /en-us/holiday.html | 200 | yes | 0 | PASS |
| 20 | /en-us/home.html | 200 | yes | 0 | PASS |
| 21 | /en-us/how-to-hub.html | 200 | yes | 0 | PASS |
| 22 | /en-us/industry-solutions/automotive.html | 200 | yes | 0 | PASS |
| 23 | /en-us/industry-solutions.html | 200 | yes | 0 | PASS |
| 24 | /en-us/logistics/air-freight-forwarding.html | 200 | yes | 0 | PASS |
| 25 | /en-us/logistics.html | 200 | yes | 0 | PASS |

Intentional app pages/redirects checked: 16, all 200 with a non-empty title and no external fetch hosts: 16/16.

## Remaining issues and notes (non-blocking)

- **Excluded crawl artifacts** (not user-facing pages): `/assets/2f0c4f3a72ae5cd0a0e5f981ba0cc5db9001192124f/`, `/thtunliArzanP0gufvbb-cub/f3D34DuJ5k9fVtOk/AxAqCSofPw/FFEeIhp/yXA0/`, `/_mirror/www.office.fedex.com/default/`, `/_mirror/www.office.fedex.com/default/walmart/`, `/_mirror/www.office.fedex.com/en-us/about.html`, `/_mirror/www.office.fedex.com/en-us/shipping/hold-at-location.html`, `/_mirror/www.office.fedex.com/en-us/shipping/services.html`, `/_mirror/www.office.fedex.com/en-us/small-business.html`.
- **Header/footer navigation coverage:** 52 internal links extracted from the Blade header/footer partials and the mirror home page; 52 resolve locally; 0 missing. Live crawl needed: 0 pages (cap 60 unused). Source list: `nav_missing.csv`.
- **Live crawl:** script ready (`crawl_missing.php`, PHP cURL + bundled certifi CA bundle, cap 60). Last run: queued 0, crawled 0, failed 0. Live fedex.com reachable (verified with the CA bundle); nothing to fetch because the mirror already covers every nav/footer target.
- **Local asset gaps (not external requests):** 1816 distinct root-relative assets referenced by mirror pages; 1307 present in the crawl; 509 not captured (mostly dynamic `/I22OPSFM/` image-service URLs, 4 analytics stub scripts, 3 DAM images, 1 shipadmin image). 508 are served by the controller as local placeholders/stubs (200, no external fetch); the remainder is 1 malformed AEM `{.width}` template URL. Full list: `asset_gaps.csv`.
  - 404 local asset (malformed URL, page still renders): `/en-us/shipping/international/create-documents/_jcr_content/root/responsivegrid/container/column_control_v1_15/col1Par/image.coreimg{.width}.jpeg/1790192176057/apac-en-2026-01-master-web-sbc-streamlining-international-trade-mkt.jpeg`
- **App-owned nav link:** `/portal/admin` (in the Blade header and mirror home) had no route and 404ed; the mirror fallback now 302s it to `/admin` (no route changes). `/office` intentionally serves our Blade Office page instead of the scraped Office home; other office mirror captures are crawl artifacts under the internal `/_mirror/www.office.fedex.com/...` prefix.

## Prioritized fix list

- P2 — 1 malformed AEM image URL still 404s locally (see notes above); harmless, page still renders.
- P3 — optional: crawl the ~500 dynamic `/I22OPSFM/` images (or keep the local placeholder) for pixel-perfect visuals.
- P2 — keep monitor: re-run `php storage/app/extraction/parity/audit.php`, `verify.php`, `nav_missing.php` after mirror crawls.

## Column reference (report.csv)

`url, mirror_file, local_status, title_match, external_refs, external_hosts, external_fetch_refs, external_fetch_hosts, external_nav_refs, external_nav_hosts, external_endpoint_refs, external_endpoint_hosts, external_endpoint_urls, unmirrored_fetch_refs, unmirrored_fetch_urls, page_kind, excluded, redirected_to, app_route, local_title, mirror_title, bytes, mirror_bytes, issue`

`external_refs` counts absolute http(s)/protocol-relative URLs in the rendered local HTML from src/href/srcset/style url()/script/link/input-value; `external_fetch_refs` is the subset the browser would actually request on page load. External navigation links and script-configured endpoint URLs are listed separately: they never fetch on load, per requirement.
