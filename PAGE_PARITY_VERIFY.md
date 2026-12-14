# Mirror parity verification

Generated: 2026-12-14T11:41:31+00:00 against `http://127.0.0.1:8000`

Sample: 25 mirror pages across 51 sections, plus 16 intentional app pages. Failures: 0.

## Sample pages (mirror)

| # | URL | Status | Title match | External fetch hosts | External nav hosts | Inert/remaining hosts after stripping blocked attrs | Result |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | /es-us/billing-online.html | 200 | yes | 0 | secure2.billtrust.com,www.facebook.com,twitter.com,www.instagram.com | - | PASS |
| 2 | /en-us/about/company-structure.html | 200 | yes | 0 | fedexcares.com,www.facebook.com,twitter.com,www.instagram.com | www.w3.org | PASS |
| 3 | /en-us/about.html | 200 | yes | 0 | fedexcares.com,www.facebook.com,twitter.com,www.instagram.com | www.w3.org | PASS |
| 4 | /en-us/ancillary-clearance-service.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 5 | /en-us/billing-online/ltl-freight.html | 200 | yes | 0 | www.fedexfreight.com,www.facebook.com,twitter.com,www.instagram.com | - | PASS |
| 6 | /en-us/billing-online.html | 200 | yes | 0 | www.fedexfreight.com,www.facebook.com,twitter.com,www.instagram.com | - | PASS |
| 7 | /en-us/compatible.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | www.w3.org | PASS |
| 8 | /en-us/create-account/how-to-reset-forgot-password.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 9 | /en-us/custom-critical.html | 200 | yes | 0 | www.fedexfreight.com,www.facebook.com,twitter.com,www.instagram.com | - | PASS |
| 10 | /en-us/customer-support/call-us.html | 200 | yes | 0 | www.fedexfreight.com,www.facebook.com,twitter.com,www.instagram.com | - | PASS |
| 11 | /en-us/customer-support.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 12 | /en-us/delivery-manager/business-toolkit.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 13 | /en-us/delivery-manager.html | 200 | yes | 0 | play.google.com,apps.apple.com,www.facebook.com,twitter.com | www.w3.org | PASS |
| 14 | /en-us/delivery-options/signature-services.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 15 | /en-us/digital/premium-features/sustainability-insights.html | 200 | yes | 0 | fedexevents.splashthat.com,www.facebook.com,twitter.com,www.instagram.com | - | PASS |
| 16 | /en-us/electronic-trade-documents.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 17 | /en-us/email.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 18 | /en-us/holiday/consumer-shipping-delivery-guide.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 19 | /en-us/holiday.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 20 | /en-us/home.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 21 | /en-us/how-to-hub.html | 200 | yes | 0 | youtube.com,www.facebook.com,twitter.com,www.instagram.com | - | PASS |
| 22 | /en-us/industry-solutions/automotive.html | 200 | yes | 0 | isell.my.site.com,www.facebook.com,twitter.com,www.instagram.com | - | PASS |
| 23 | /en-us/industry-solutions.html | 200 | yes | 0 | www.facebook.com,twitter.com,www.instagram.com,www.linkedin.com | - | PASS |
| 24 | /en-us/logistics/air-freight-forwarding.html | 200 | yes | 0 | nam11.safelinks.protection.outlook.com,www.facebook.com,twitter.com,www.instagram.com | www.w3.org | PASS |
| 25 | /en-us/logistics.html | 200 | yes | 0 | nam11.safelinks.protection.outlook.com,www.facebook.com,twitter.com,www.instagram.com | www.w3.org | PASS |

`External fetch hosts` must be empty (nothing the browser requests on load). `External nav hosts` are click-only links (social/partner/app-store) and are allowed. The final host column is what remains after excluding `xmlns`, JSON-LD metadata, `data-blocked-*`/`data-external-*` attributes and external anchor hrefs: typically `www.w3.org` and `schema.org` (inert), never a fetchable resource.

## Intentional app pages / redirects

| URL | Purpose | Status | Final URL | Title | External fetch hosts | Endpoint config hosts | Result |
| --- | --- | --- | --- | --- | --- | --- | --- |
| / | Home (mirror home via route closure) | 200 | / | Track & Ship Online or Find Nearby Locations | FedEx | 0 | - | PASS |
| /office | FedEx Office (Blade) | 200 | /office | FedEx Office | Marketplace | 0 | - | PASS |
| /fdmenrollment/ | Delivery Manager enrollment -> registration | 200 | /register | FedEx user ID and account registration | 0 | - | PASS |
| /fedextrack/no-results-found.html | Tracking catchall (app) | 200 | /fedextrack/no-results-found.html | Track a package | FedEx | 0 | - | PASS |
| /forgot-login-password/en-us/ | Forgot password (app) | 200 | /forgot-login-password/en-us/ | Forgot Your User ID or Password | 0 | - | PASS |
| /shippingplus/en-us/guest/ | Guest shipping (app) | 200 | /portal/ship/guest | Guest shipping — FedEx Ship Manager | 0 | - | PASS |
| /ecap/ | Claim app shell -> /portal/claims | 200 | /portal/claims | File a Claim | FedEx | 0 | - | PASS |
| /eclaims/ | Claim app shell -> /portal/claims | 200 | /portal/claims | File a Claim | FedEx | 0 | - | PASS |
| /payment/ | Billing app shell -> /portal/support (guest) | 200 | /portal/support | Support | FedEx | 0 | - | PASS |
| /online/billing/ | Billing app shell -> /portal/support (guest) | 200 | /portal/support | Support | FedEx | 0 | - | PASS |
| /profile/en-us/ | Profile shell -> /portal/login (guest) | 200 | /portal/login | Login | 0 | - | PASS |
| /preferences/ | Preferences shell -> /portal/login (guest) | 200 | /portal/login | Login | 0 | - | PASS |
| /apps/shipadmin/ | Ship admin shell -> /portal/admin/dashboard | 200 | /admin/login | Login | 0 | - | PASS |
| /wtrk/fedextracking/ | Tracking shell -> /portal/track | 200 | /portal/track | Track a package | FedEx | 0 | - | PASS |
| /shippingplus/en-us/tradeplanner/ | Ship Manager shell -> /portal/ship/guest | 200 | /portal/ship/guest | Guest shipping — FedEx Ship Manager | 0 | - | PASS |
| /accountupdate/ | Account update shell -> /portal/account | 200 | /portal/login | Login | 0 | - | PASS |

`Endpoint config hosts` are third-party API endpoints carried in hidden inputs by the shared Blade header partial (Coveo search) or the `/` route closure; they are not fetched on page load and the runtime network guard blocks them. 

## Grep check

Rendered HTML of every sampled mirror page: zero external fetch-triggering references. Remaining absolute hosts are limited to inert `www.w3.org` xmlns declarations, `schema.org` JSON-LD context, external navigation links (social/partner), and blocked `data-*` attributes that preserve the original URL for traceability.

Re-run: `php storage/app/extraction/parity/verify.php`
