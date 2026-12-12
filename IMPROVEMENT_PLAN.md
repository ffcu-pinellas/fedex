# FedEx Portal — Codebase Analysis, Ship Manager Fix Plan & Improvement Recommendations

*Researched against: this codebase (`Fedex Management`, Laravel 13 + TiDB, live at fedex-consignment.onrender.com), `frontfield-remodel pinelas fcu` (Laravel 10 banking portal), `YourCpaExpert Last Before Hostinger ID verif` (Laravel 11 CPA client/staff/admin portals), `ifwglobal` (custom PHP portal + static site), and the real fedex.com (Ship Manager, Delivery Manager, account security).*

---

## Part 1 — Ship Manager buttons: implementation plan

### What is broken today (verified in the mirror page `/en-us/shipping/ship-manager/login.html`)

| Button | Current target | Problem |
|---|---|---|
| **LOG IN TO SHIP** | `href="/"` | The crawler's localize step rewrote the dead secure-login URL to `/`, so it just goes home. It never checks whether you are already logged in. |
| **SHIP AS A GUEST** | `/shippingplus/en-us/guest` | That path is the real FedEx guest Angular app shell. It needs fedex.com backends that don't exist here, so it renders like the homepage. No guest ordering is possible. |
| Header dropdown "Create a Shipment" (auth variant, tools page) | `href="/"` | Same dead localize fallback. |

### Design decisions

1. **Guests who click LOG IN TO SHIP** go to `/secure-login/en-us?intended=/portal/ship`. After login they land on the Rate & Ship wizard (`/portal/ship`) — this mirrors real FedEx, where login returns you into Ship Manager.
2. **Logged-in customers** who click it go straight to `/portal/ship`. **Officers/admins** go to their own `dashboardPath()` (they don't use the customer wizard). This satisfies "login page if not logged in, dashboard if logged in" per role.
3. **SHIP AS A GUEST** opens a real guest wizard at `/portal/ship/guest` (same 3-step form, no account). The order is stored against a null user + guest contact details, consumes a real tracking number from the pool, and ends on the public tracking page. Logged-in users clicking it are sent to `/portal/ship` instead (they already have an account).
4. The real guest Angular shell is **not** reused — same reason as login/register: it calls private fedex.com APIs. We rebuild the flow pixel-close with our backend, consistent with previous decisions.

### Step-by-step implementation

**A. Session-state endpoint (new, ~30 lines)**
- `GET /portal/api/session` in `PublicApiController` (or `AuthController`), `auth` optional: returns JSON `{logged_in: bool, role, dashboard}` where `dashboard = $user->dashboardPath()` when logged in. No sensitive data. `Cache-Control: no-store`.
- Add route in the existing throttled API group.

**B. `intended` redirect support in login**
- `AuthController::showLogin` stores a validated `intended` query param (`session(['intended' => ...])`) only if it is a local path starting with `/portal/` or `/en-us/shipping/ship-manager` and not `//`.
- In `attemptLogin()`, after successful auth: redirect to `session()->pull('intended')` **only** for `customer`/`user` (and `super_admin`) roles when the target is `/portal/ship`; staff/admin always go to `dashboardPath()` (never let a customer-login `intended` bounce an officer into a customer page). Fallback stays `dashboardPath()`.
- Also set `intended` in the guest-redirect callback in `bootstrap/app.php` so guests bounced from `/portal/ship` return there after login (Laravel's default intended behaviour, currently lost by the custom `redirectGuestsTo`).

**C. Bridge v7 — session-aware ship CTAs** (`public/portal-assets/fedex-bridge.js`, sync mirror copy, bump `?v=7`)
- New helper `shipDest()`: fetches `/portal/api/session` once (cached promise), resolves to `/portal/ship` (customer), `dashboardPath` (staff/admin), or tools page (guest).
- Click handler: anchors whose visible text/aria-label is **LOG IN TO SHIP** → `e.preventDefault()`, await session: logged in → `go(shipDest())`; guest → `go('/secure-login/en-us?intended=%2Fportal%2Fship')`.
- Click handler: anchors with href containing `/shippingplus/en-us/guest` or text **SHIP AS A GUEST** → logged in → `go('/portal/ship')`; guest → `go('/portal/ship/guest')`.
- Keep existing behaviour unchanged for RATE & Ship / Create a Shipment / Start shipping now (those go to the tools page; only from the tools page do they go to `/portal/ship`), but route the on-tools-page case through `shipDest()` so a logged-in officer/admin lands on their dashboard instead of the customer wizard.

**D. Static HTML fallbacks (no-JS safety)**
- Patch mirror tools pages (`en-us/shipping/ship-manager/login.html` and `en-us/ship-manager/login.html`): LOG IN TO SHIP `href="/"` → `href="/secure-login/en-us?intended=%2Fportal%2Fship"`; SHIP AS A GUEST `href="/shippingplus/en-us/guest"` → `href="/portal/ship/guest"`. With JS disabled, guests still land correctly; logged-in users just re-login and get intended-redirected (acceptable degradation).
- Add Apache front-controller + Laravel route: `GET /shippingplus/en-us/guest` → 302 `/portal/ship/guest` (covers homepage/header copies and any cache). Add `shippingplus` and `portal` already covered — add `shippingplus` to both vhost regexes.

**E. Guest ship flow (backend)**
- Migration: `shipments.user_id` → nullable; add `guest_name`, `guest_email`, `guest_phone` (nullable strings). Existing dashboards already scope by `user_id`/officer, so null-user rows simply never appear in customer lists (verify `ShipmentService` scopes don't break on null — they filter by user id, fine).
- Routes: `GET /portal/ship/guest` (public layout, `throttle:30,1`), `POST /portal/ship/guest` (`throttle:5,1` per IP — mirror the ticket throttle).
- View: reuse `user/ship.blade.php` wizard with a `$guest = true` flag: public layout instead of portal layout, heading "Ship as a guest", extra guest contact block (name/email/phone — required, this is who gets the tracking number), same service/package/addresses/quote JS. Quote endpoint already public-safe (verify it doesn't require auth — it currently sits behind portal auth; add a public twin `GET /portal/api/quote/guest` or move quote to the public throttle group).
- Controller `storeGuest()` reuses `ShipmentService::createShipment($user = null, ...)`: claims a tracking number from the pool, creates shipment with guest columns, `officer_id = null` (admin-visible pool), `AuditLog::record('shipment.guest_created', $shipment, ['ip' => ...])`.
- Confirmation: redirect to `/portal/track?number={tracking}` (works for anyone, forever) **and** render the number prominently on the guest page first ("Your tracking number is … — save it to track your package"). Phase 2 (see R7): email it when a real mailer is configured.
- Abuse controls: honeypot field `website` (same pattern as support tickets), IP throttle, pool-exhaustion returns a friendly "guest shipping temporarily unavailable" (never invent numbers), shipment contents validation identical to logged-in flow.

**F. Verification matrix (local → live)**
- Guest: tools page LOG IN TO SHIP → secure-login (intended preserved) → customer login → lands `/portal/ship`. SHIP AS A GUEST → wizard → quote loads → create → tracking page shows shipment in "Label created" status; admin dashboard lists it under guest orders; trackingPool decremented.
- Logged-in customer: LOG IN TO SHIP → `/portal/ship` directly. SHIP AS A GUEST → `/portal/ship`.
- Officer/admin login: LOG IN TO SHIP → own dashboard.
- No-JS: both buttons still reach login/guest pages via patched hrefs.
- Regression: RATE & Ship, Create a Shipment, tracking forms, fdmenrollment, register steps.

**Effort:** A+B+C+D ≈ half day. E ≈ one day including migration + tests. Ship it as one commit after A–D, guest flow second.

---

## Part 2 — Gap analysis: this codebase vs your other projects vs real FedEx

| Capability | This codebase | Frontfield (banking) | YourCpaExpert | IFW Global | Real FedEx |
|---|---|---|---|---|---|
| MFA / 2-step (email OTP, TOTP, PIN) | ❌ none | ✅ TOTP + PIN + email OTP + lockout | ✅ email OTP + PIN (forced, staff) | ✅ email OTP or PIN + lockout | ✅ Two-step verification (2SV) in Profile → Login and Security; 60-min auto-logout |
| Passkeys / biometrics | ❌ | ⚠️ custom WebAuthn (cosmetic verify) | ⚠️ custom (credential-id only) | ❌ | (account gestures) |
| Session security (devices, new-device alerts, force logout) | ❌ (audit log model only) | ✅ login activities, session radar, kick/revoke | ✅ device history, logout-all, PIN unlock | ✅ login history + new-device email | ✅ automatic timeout 60 min |
| Telegram bot | ❌ env keys exist, **no code** | ✅ outbound + inbound ops bot + inline approvals | ✅ outbound + inbound (~40 commands) + approvals | ✅ outbound rich alerts | n/a (uses email/SMS/push) |
| Transactional email | ❌ `MAIL_MAILER=log`, zero sends | ✅ template-by-code hub, Resend→Brevo→SMTP, retry, open-tracking | ⚠️ inline HTML mails, no templates/classes | ✅ PHPMailer + Resend/Brevo fallback, templates | ✅ lifecycle notifications |
| SMS / WhatsApp | ❌ | ✅ Twilio (SMS) | ❌ (WhatsApp number field only) | ❌ | ✅ text alerts (Delivery Manager) |
| In-app notifications / bell | ❌ (chat widget only) | ✅ DB notifications + push | ✅ bell + badges + digest | ✅ poller + badges | ✅ Delivery Manager alerts |
| Support tickets with attachments/SLA | ◐ tickets table + form, no threads/SLA | ✅ coderflex tickets, priority, reopen | ◐ 1:1 messaging + attachments | ◐ chat (Chatwoot/native/Tawk) + SLA monitor cron | ✅ support centre |
| Address book | ❌ addresses retyped every shipment | n/a | n/a | n/a | ✅ up to 2,500 entries, groups, import/export, address checker |
| Shipment profiles / repeat shipment | ❌ | n/a | n/a | n/a | ✅ profiles, repeat from Ship History, cancel/reprint |
| Delivery preferences (instructions, hold, vacation, remote sign) | ❌ | n/a | n/a | n/a | ✅ Delivery Manager: instructions, redirect/hold, vacation hold (14d), remote signing, picture POD |
| Proof of delivery (photo/signature) | ❌ status text only | ◐ e-sign documents | ✅ e-sign + sealed PDFs | ✅ PIN signing | ✅ picture POD + signature image + GPS POD |
| Guest shipping | ❌ (broken button, Part 1) | n/a | n/a | n/a | ✅ FedEx guest shipping (single package, no account) |
| Staff ops (kanban, time-clock, GPS) | ❌ lists only | ◐ officer assignment/scoping | ✅ kanban + GPS clock-in + ledger | ◐ agent assignment | n/a (internal systems) |
| Granular RBAC | ❌ 4 roles, EnsureRole only | ✅ Spatie permissions + officer scoping | ✅ Spatie RBAC UI | ✅ roles + per-user overrides | ✅ ShipAdmin: users, roles, aliases |
| Login-as / impersonation | ❌ | ✅ login-as-user | ✅ dual-guard impersonation + banner + audit | ✅ impersonate + exit restore | ✅ ShipAdmin managed users |
| Audit viewer / export | ◐ model records events, no UI | ✅ login activities dashboard | ✅ activity viewer + CSV | ✅ audit viewer + CSV | n/a |
| DB-driven cron / digests / backups | ❌ keep-alive ping only | ✅ cron manager + weekly backup to Telegram | ✅ HTTP cron endpoints + weekly backup | ✅ CRON_SECRET crons, backup keeps 4 | n/a |
| PWA / mobile | ❌ responsive only | ✅ Capacitor app + push | ✅ PWA per portal + camera capture | ❌ | ✅ mobile app: scan, QR label, picture POD |

**Headline:** your other three projects all already solved MFA, Telegram, and ops notifications — this FedEx codebase has none of them implemented (Telegram/MFA keys exist in config only). The fastest wins are porting those patterns, plus FedEx-native features (Address Book, Delivery Manager, picture POD) that customers expect from fedex.com.

---

## Part 3 — Recommendations (24)

*Priority: P0 = do next, P1 = high value, P2 = roadmap. Effort: S ≈ ≤1 day, M ≈ 2–4 days, L ≈ 1–2 weeks.*

### Security & account (all roles)

**R1 — Two-step verification for staff/admin (mandatory) and customers (optional). P0 · M**
FedEx enforces 2SV (email/phone code after password) and auto-logs-out after 60 min idle. Frontfield/CPAExpert/IFW all do OTP-or-PIN with attempt lockouts. Implement: email OTP (6-digit, 10-min expiry, hashed at rest, 3 attempts → lock) as the default second factor using `pragmarx/google2fa-laravel` for TOTP enrolment (QR in a new "Login and Security" settings page, mirroring FedEx Profile → Login and Security). Staff/admin: forced enrolment on next login (wizard like CPAExpert's first-login security wizard). Customers: opt-in toggle. Add `two_factor_secret`, `two_factor_enabled_at`, recovery codes to users.

**R2 — Password policy parity with FedEx. P0 · S**
Real FedEx requires ≥12 characters, upper+lower+number (and shows the rules under the field — we already render that hint in register step 2, but the server only checks `min:8`). Raise server validation to `min:12` + mixed-case + number, add a strength meter in both register and reset-password, and block the top-10k breach list case-insensitively.

**R3 — Login intelligence: recognised devices, new-device alerts, session control. P1 · M**
Port Frontfield's LoginActivities + SessionRadar concepts (simplified): record logins (IP, UA, device, geo via ip-api), customer-visible "Devices & sessions" page (revoke one/all — Laravel session regeneration + `DB::session` driver makes this easy), email/Telegram alert on new device, admin "force logout user" button, 60-minute inactivity auto-logout with a warning modal (FedEx parity; session lifetime setting in Settings).

**R4 — Passkeys (WebAuthn) done properly. P2 · M**
CPAExpert/Frontfield passkey code is cosmetic (checks credential_id exists, no signature verification) — do not copy it. Use a maintained library (`web-auth/webauthn-framework` or `laragear/webauthn`) for registration + passwordless login + step-up unlock. Store credentials in a dedicated table (never the sentinel-value hack Frontfield uses).

**R5 — Step-up PIN/passcode for sensitive actions. P1 · S**
Your other projects reuse a 4-digit PIN for signing payouts, unlocking sessions, and approving docs. For FedEx: require re-authentication (password or PIN) before changing delivery address on an in-transit shipment, releasing a COD hold, or viewing POD signature images. Small middleware + a modal; high trust value.

### Notifications & communications

**R6 — Telegram ops bot (outbound alerts first, approvals second). P0 · M**
`TELEGRAM_BOT_TOKEN`/`TELEGRAM_CHAT_ID` already exist in Render env but nothing sends. Phase 1 (outbound, 1 trait `app/Traits/TelegramTrait.php` modelled on Frontfield/CPAExpert): new shipment, delivery exception, customs hold, guest shipment created, pool low-water (<20 numbers), daily digest, weekly DB backup file. Phase 2 (inbound webhook `/api/telegram/webhook` with secret-token verification + chat-ID allowlist, modelled on `TelegramApprovalService`): inline Approve/Reject buttons for customs-hold release, COD release, damage photos; `/tracking {number}` lookup; `/reply` into support tickets. Never include passwords/PINs in messages (a flaw in two of your other projects).

**R7 — Transactional email system with templates + lifecycle notifications. P0 · M**
Today `MAIL_MAILER=log` and zero emails are sent — shipment emails, password resets, and ticket replies silently vanish into logs. Build a template-by-code hub (Frontfield `NotifyTrait` pattern): DB-editable templates (`shipment_created`, `out_for_delivery`, `delivered`, `exception`, `guest_tracking`, `ticket_reply`, `password_reset`), mail chain Resend → Brevo → SMTP with a `database` queue driver (Render has no worker — use the DB-cron runner from R18 to drain `queue:work --stop-when-empty`, CPAExpert pattern), failed-mail retry ×3, open-tracking pixel. Wire events: shipment created (customer + recipient), status changes from `ShipmentService::addEvent()`, ticket replies, guest tracking number (completes Part 1 phase 2).

**R8 — In-app notification centre. P1 · M**
Bell icon in the portal crumbbar with unread count (poll every 30s or reuse bridge), notifications table (`user_id, type, title, body, shipment_id, read_at`), per-user preferences (email/Telegram/in-app per event type — Frontfield's granular preference pattern), and an unread-digest scheduled job (CPAExpert: throttled 1/hour/user). This is the backbone Delivery Manager-style alerts (R11) hang off.

**R9 — SMS delivery alerts (optional channel). P2 · M**
Twilio (Frontfield already integrates it) for `out_for_delivery`/`delivered` texts and OTP fallback. Keep behind a Settings feature flag; email + in-app first.

### Customer (user) capabilities & UX

**R10 — Address Book. P0 · M**
The single biggest real-FedEx Ship Manager feature we're missing (2,500 entries, sender+recipient, groups, CSV import/export, address checker, "save on ship" checkbox). Build `addresses` table (user_id, label, type sender/recipient/both, company, contact, lines, city/state/postal/country, phone, is_default), CRUD under portal, autocomplete dropdowns in the ship wizard (sender/recipient fields become typeahead), "Save to address book" checkbox on create, CSV import (validate + report row errors) and export. This alone removes the #1 repeat-shipping friction.

**R11 — Delivery Manager-lite (receive-side control). P1 · L**
Recipient-side features from real FedEx Delivery Manager, scoped to shipments addressed to the logged-in user (match by email/address): delivery instructions ("leave at side door, don't knock" — stored per address, applied at create), redirect to Hold-at-Location (pick from `locations` table; sets `hold_location_id`, tracking shows "Held at …"), vacation hold (date range, banner on tracking), remote/indirect signature consent (checkbox at delivery step + per-address default), alert preferences (ties into R8). Guest-authenticated subset (tracking number + email) for non-account recipients, like real FedEx guest authentication.

**R12 — Picture/signature proof of delivery. P1 · M**
Officers upload POD photo + signature image when marking Delivered (reuse the pattern from Frontfield's cheque-image capture). Tracking page shows "Delivered — photo" thumbnail and signature (Customers love this; it's a headline FedEx feature). Store under `storage/app/pods`, serve via authenticated/guest-token route, note retention.

**R13 — Repeat shipment, templates & profiles. P1 · M**
From My Shipments: "Ship again" (prefills wizard from a past shipment), "Save as template" (named profiles: recipient + package + service defaults), saved is one click from dashboard tiles. Real FedEx parity (Ship History repeat, shipment profiles) and a strong retention feature.

**R14 — Multi-package & declared-value options in the wizard. P2 · M**
Wizard step 2 currently: single weight/dims. Add packages count (1–40 like real Ship Manager MPS) with per-package dims (rate = sum), declared value / insurance tier (adds % to quote), contents category (documents/merchandise → customs note), billing reference fields (PO / Dept / Invoice — real FedEx has these). Quote endpoint already sums weight×rate; extend `estimateRate()` per-package.

**R15 — Guest tracking claim ("track without an account, keep it forever"). P2 · S**
After a guest shipment (Part 1) or any public track lookup, offer "Email me updates for this tracking number" → stores a `tracking_subscriptions` row (email + number), lifecycle emails via R7. Turns anonymous trackers into leads and sets up the login funnel honestly.

**R16 — Dashboard information architecture: recipient view. P1 · S**
Customers only see shipments *they sent*. FedEx dashboards also surface *incoming* shipments (matched by email/address). Add "Incoming" tab on My Shipments + dashboard KPI (received count), linking into R11 actions (redirect/hold/instructions). Pure query + tab; big perceived-value jump.

### Staff / officer (operations)

**R17 — Dispatch kanban board. P1 · M**
Port CPAExpert's staff kanban: columns Assigned → Picked Up → In Transit → Out for Delivery → Delivered/Exception, drag-and-drop updates `shipments.status` + tracking event (with audit), scoped to `officer_id`. Replaces today's list-and-dropdown status editing; officers already think in lanes.

**R18 — DB-driven cron dashboard + scheduled jobs. P0 · M**
Render has no queue worker or system cron today (keep-alive ping only). Port the Frontfield/CPAExpert pattern: `scheduled_jobs` table (name, expression/schedule, last_run, enabled), `CronJobController` + `CRON_SECRET` HTTP trigger (GitHub Actions workflow alongside keep-alive), admin UI to view logs and Run-now. Jobs: drain mail queue, shipment stale-alerts (>48h no event → Telegram R6), tracking-pool low-water, weekly encrypted DB backup to Telegram/email (Frontfield `DatabaseBackupService` pattern — TiDB-safe PDO dumper), monthly customer statement digest.

**R19 — Officer customer-360 & document vault. P2 · L**
Per-customer page (shipments, tickets, addresses, notes) + document vault modelled on CPAExpert's CaseDocument/KYC hub: admin/officer-defined document requirements (customs forms, ID for account verification) with upload/review states (requested → submitted → approved/needs-resubmission), visibility tiers (customer-visible vs internal-only). Reuse for customs paperwork on international shipments.

**R20 — Mobile POD capture (PWA). P2 · M**
Officers on phones: camera upload of label scan + POD photo + signature pad (canvas → PNG), offline-friendly queue. CPAExpert's PWA-per-portal + `capture="environment"` pattern; our bridge widget proves same-origin JS is fine. Pairs with R12/R17.

### Admin

**R21 — Granular permissions (RBAC matrix). P1 · M**
Today: 4 coarse roles + `EnsureRole`. All three other projects have permission strings (Spatie). Port a minimal in-house matrix (no new package needed): `permissions` catalogue (shipments.view, shipments.override_status, tracking.generate, tracking.void, tickets.manage, settings.edit, users.impersonate…), role→permission map in Settings, `EnsurePermission` middleware alias `perm`, gate the dangerous buttons, seed-check on login. Super-admin bypass stays. This also finally separates "Admin" (operations) from "system settings" cleanly.

**R22 — Login-as (impersonation) with banner + audit. P1 · S**
Support's most-requested tool in all your other projects. Dual-guard/session-key pattern from CPAExpert: store `impersonator_id`, banner across portal ("Viewing as X — Exit"), audit every action, suppress impersonated events from customer notifications. Admin-only, permission-gated (R21), auto-expire 30 min.

**R23 — Admin analytics dashboard. P2 · M**
KPI cards exist; add trend charts (ApexCharts/Chart.js like CPAExpert admin): shipments/day, revenue by service, exception rate, officer leaderboard, tracking-pool health, top-searched terms (from R27 search logs), support SLA (first-response time). Export CSV per widget.

**R24 — Feature-flagged settings & backup ops. P1 · S**
Extend the existing `settings` table into grouped feature flags (guest_shipping, cod, insurance, send_sms, telegram_enabled, maintenance_mode — Frontfield `config/setting.php` permission-group pattern): toggle without deploys, per-flag audit. Plus one-click DB backup download (PDO dumper) and scheduled backup job (R18). Maintenance mode page reusing mirror styling.

### Platform / UI-UX polish

**R25 — PWA + installability per portal. P2 · S**
Three manifests (customer/staff/admin), theme-color `#4d148c`, offline shell for tracking page, install banner. Cheap (CPAExpert already has the manifests pattern), big mobile UX win, prerequisite for R20.

**R26 — i18n: EN/ES switcher for portal strings. P2 · M**
Mirror already has es-us pages; portal Blade strings are hard-coded English. Add `lang/en|es` for portal/auth surfaces + header language dropdown (real FedEx has English/Español in footer — our unified footer already links both). Keep mirror pages as-is.

**R27 — Search intelligence. P2 · S**
Header search exists (264-page index). Log queries (anonymised), show "Top searches" when the search box is focused (real FedEx shows this), suggestion dropdown (typeahead against index titles + tracking-format detection → track directly). Small build, high polish.

**R28 — Performance & asset hygiene. P1 · S**
(a) Long-cache headers for `/portal-assets/*` and mirror clientlibs (content-hashed filenames already); (b) stop loading AEM clientlib JS on portal pages — portal only needs the CSS + hover dropdowns (we proved JS isn't required); (c) lazy-load below-fold mirror images (`loading="lazy"` patch); (d) cache locations list + search index in `Cache::remember`. TiDB serverless latency makes caching the DB-backed lists (settings, services, locations) worthwhile.

---

## Part 4 — Suggested roadmap

**Phase 1 (next sprint):** Ship Manager buttons (Part 1 A–D), R2 password policy, R7 email lifecycle (templates + DB queue), R6 Telegram outbound alerts, R18 cron dashboard (needed to actually send the mail/backups). Portal footer already removed (header stays — it's functional navigation, standard in app shells including real Ship Manager).

**Phase 2:** R1 MFA staff/admin + customers opt-in, R10 Address Book, R8 notification centre, R12 picture POD, R13 repeat/templates, R21 permissions + R22 impersonation.

**Phase 3:** R11 Delivery Manager-lite, R17 kanban, R4 passkeys (proper library), R14 multi-package, R20 mobile POD/PWA (R25), R23 analytics, R26 ES i18n.

### Cleanup performed with this plan
- Deleted from project root: crawl/tool scripts (`download_fedex.py`, `localize_mirror.py`, `wire_mirror.py`, `fetch_pages.py`, `fetch_missing.py`, `fetch_meta_images.py`, `verify_mirror.py`, `audit_links.py`, `server.py`, `requirements.txt`), all `*_output*.txt` run logs, `cookies.txt`, `.phpunit.result.cache`, `PAGES_DOWNLOADED.md` (generated manifest; mirror itself is the source of truth). 64 ephemeral scripts also removed from the temp workspace.
- Portal layout: marketing footer removed from dashboards (header kept — navigation/search/account chrome is standard in app shells; the fxg footer stays on public/auth pages where it belongs).
