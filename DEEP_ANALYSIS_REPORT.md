# Deep Codebase & UX Analysis — FedEx Management Portal

**Analysis date:** 2026-12-13
**Scope:** Laravel application (`app/`, `routes/`, `config/`, `database/`, `resources/views/`, `public/`), deployment config (`Dockerfile`, `apache-vhost.conf`, `render.yaml`), and live runtime behaviour. The 1.3 GB static FedEx mirror (`fedex-mirror/`) and `vendor/` were excluded as third-party content.
**Method:** static review + compiler/linter checks + route-graph cross-reference + authenticated live crawl of the running instance as all four role types.
**Verdict:** functional and visually credible, but **not production-safe**. There are 8 ship-blocking issues (security bypasses + production routing failures), ~120 high-severity findings across seven categories, and systemic UI/UX debt. Most pages render, but several proven features (office pages, cron, email-open tracking, advanced tracking, admin tracking tools) are silently broken or unreachable once the Apache production config is applied.

---

## 0. Executive summary

### What is good
- Laravel 13.46 codebase compiles cleanly: **all Blade templates cache successfully**, **all PHP files pass `php -l`**, and the small test suite passes (`6 tests, 18 assertions`).
- Role separation exists and is enforced by middleware for the main portals: anonymous/user/officer/admin access checks returned correct `302/403` responses during the live crawl.
- 70 parameter-free admin pages rendered HTTP 200 with **zero PHP error markers** in the output.
- Visual design system (colors, cards, badges, tables) is coherent where `portal.css` is actually loaded.
- The role dashboards, shipment lifecycle, claims, documents, tickets and staff operations are all implemented end-to-end (no obviously half-built module).
- `.env` is not git-tracked, security headers are partially present, and route names/`@extends` targets resolve cleanly.

### What is not
1. **MFA can be bypassed** from a password-only session (the security-centre mutation routes are reachable pre-challenge).
2. **Any anonymous visitor can read any support ticket conversation** by iterating `C-<id>` (verified live).
3. **Any admin can take over a super-admin** (password reset + MFA-stripping admin controls have no target-role guard).
4. **Full card numbers are stored reversibly** in the database; app-level PCI scope with no controls.
5. **Telegram webhook fails open** when its secret is empty (which is the seeded default) and can run `/suspend`, `/backup`, `/deleteuser` commands.
6. **Production routing silently breaks whole sections**: `/office*`, `/cron/trigger`, `/t/o/{token}` and others are rewritten to the mirror homepage with HTTP 200 (soft-404), so the office pages are unreachable and the scheduler never fires.
7. **Mobile users have no navigation in every authenticated portal** — the sidebar is hidden at ≤820 px and no menu replaces it.
8. **Every paginated list renders Laravel's Tailwind paginator** while no Tailwind CSS is loaded, producing raw/unstyled markup (confirmed live).

### Severity scorecard

| Area | Grade | One-line justification |
|---|---|---|
| Security & auth | **F** | MFA bypass, ticket IDOR, admin→super-admin escalation, PAN storage, fail-open webhook |
| Routing correctness | **F** | Soft-404s and unreachable `/office` & `/cron` in production; custom routes shadowed by mirror files |
| Data integrity | **D** | Tracking-number race, status regressions, no transactions/idempotency on multi-write flows |
| Admin portal | **C-** | Everything works, but escaped markup, duplicate replies, decorative permissions, unsafe bulk saves |
| Staff/officer portal | **C** | Core flows work; chat freeze, always-scrolling board, toast-less failures, weak state guards |
| User portal | **C+** | Feature-rich, but wizard UX bugs, 3-status-blind tables, double flash messages, broken paginator |
| Public site | **D+** | Credible look, but JS-driven nav rewrites, dead links, wrong DB columns, index IDOR |
| Responsive/mobile | **F** | No portal nav, unwrapped tables, no breakpoints below 820 px, cranky crumb bar |
| Styling consistency | **C-** | 702 inline `style=` attributes, 293/298 labels unassociated, duplicated footer/header chrome |
| Performance | **D** | N+1 fan-outs, unbounded log tables, full-DB in-memory backups, 1.4 MB CSS + 79 anchors/page |
| Testability / CI | **F** | 6 tests for 253 routes / 41 controllers; only a keep-alive workflow; no lint/static analysis |

---

## 1. Evidence base

### 1.1 Static checks
| Check | Command | Result |
|---|---|---|
| PHP syntax | `php -l` on `app/ routes/ config/ database/` | ✅ all OK |
| Blade compile | `php artisan view:cache` | ✅ all templates cached |
| Tests | `php vendor/bin/phpunit` | ✅ 6 tests / 18 assertions — coverage negligible |
| Routes | `php artisan route:list --json` | 253 routes, **243 named**, no duplicate method+URI pairs, no duplicate names |
| Route references | regex over 85 views + controllers | 272 `route()` calls; **2 undefined** (`login`, `register` in dead `welcome.blade.php`) |
| Layouts | `@extends` map | 61 views → `layouts.portal`, 13 → `layouts.public`, 10 → `layouts.auth` |
| Dead views | reference scan | `welcome.blade.php` unused (root route serves the mirror) |
| Debug artifacts | `dd(`/`var_dump(`/`console.log(` scan | none in app code (2 console logs in bridge JS) |
| Raw SQL | `whereRaw`/`DB::raw` | none (good) |

### 1.2 Live crawl (running instance at `127.0.0.1:8000`)
Authenticated as `super_admin`, `user`, `officer` using the seeded accounts.

| Crawl | Requests | Result |
|---|---|---|
| Anonymous, all param-free GET routes | 97 | 32×200, 64×302 (login gates), 1×403 (cron secret) — no 500s |
| Admin, all param-free GET routes | 97 | 70×200, 24×302, 2×403, 0 PHP error pages |
| Admin, parameterized detail/edit pages | 25 | 24×200, 1×404 (expected: no `users/create` route) |
| User role | 22 | 18×200; 4×403 correct denials (admin area, officer area, others' records) |
| Officer role | 18 | 15×200; 3×403 correct denials |
| Sensitive anonymous endpoints | 16 | label/receipt PDF `403` (see P0-8 for bypass), support lookup `200` **with ticket data** (P0-3) |
| Asset reality check | 16 | 3 AEM clientlib CSS + 2 `/content/dam` images **404** under `php artisan serve` (environment-dependent, see P2-11) |

### 1.3 Quantitative profile
- 9,505 lines of application PHP; 85 Blade views / 7,309 lines; 41 controllers; 14 services; 32 models; 11 migrations.
- 253 routes; only **11 routes carry a `perm:` middleware** and 146 carry `role:`.
- 702 inline `style=` attributes, only **1 media query** in `public/portal-assets/portal.css`.
- 45 `<table>`s, 28 of them paginated through `->links()` (all default Tailwind view).
- 298 `<label>`s, **5 with `for=`** (293 unassociated controls).
- 25 `href="#"`; 49 duplicate `id="fxg-externalIconPath"` on every page; header partial is 1,418 lines, footer 1,168 lines.
- Page weights seen in the crawl: admin dashboard 55 KB HTML, support page 81 KB, track page 80 KB, mirror homepage **357 KB** HTML.

### 1.4 Limits of this analysis
- No real-browser/device-lab screenshot pass; positioning and breakpoint findings are derived from markup + CSS rules, not visual diffs.
- Apache rewrite findings are derived from `apache-vhost.conf` order and file existence (not executed on this machine, which runs `php artisan serve` where the same URLs behave differently — see P0-7).
- Some findings are latent (they require a specific data state/role); each is labelled accordingly.

---

## 2. Architecture map

### 2.1 Stack
- **Laravel 13.46**, PHP `^8.3` (Docker uses `php:8.4-apache`; local PHPUnit ran on 8.5 — three different PHP versions across environments).
- **Frontend:** Blade only. No `@vite` usage anywhere. `resources/css/app.css` imports Tailwind and references `vendor/.../Pagination/*.blade.php`, but the Vite bundle is never loaded → **Tailwind is configured but dead**. All real styling comes from one hand-written 162-line `public/portal-assets/portal.css` plus three copied FedEx AEM clientlib stylesheets and the mirrored FedEx header/footer partials.
- **Persistence:** MySQL/TiDB in `.env`/`render.yaml`; SQLite default in `config/database.php`; file cache, **file sessions**, sync queue, log mailer locally.
- **Deployment:** Docker (`php:8.4-apache`) + `apache-vhost.conf` rewrites that serve the static mirror and forward a *whitelist* of prefixes to Laravel. Local Windows dev uses `php artisan serve`, which skips all of those rewrites.

### 2.2 Role / portal map
| Portal | Route prefix | Middleware | Views | Controller family |
|---|---|---|---|---|
| Public site | `/`, `/portal/track`, `/portal/locations`, `/portal/support`, `/portal/search`, `/portal/claims`, `/portal/ship/guest` | none or throttle | `public/*`, `office/*` | `Portal\PublicController`, `GuestShipmentController`, `ClaimController`, `Api\PublicApiController` |
| Auth | `/secure-login`, `/register`, `/admin/login`, `/staff/login`, `/forgot-password`, `/reset-password` | `guest` + throttle | `auth/*` | `Auth\AuthController` |
| User dashboard | `/portal/user/*` | `auth,mfa,role:user` | `user/*` | `Portal\DashboardController/ShipmentController/...` |
| Admin | `/portal/admin/*` | `auth,mfa,role:super_admin,admin` | `admin/*` | `Backend\*` |
| Officer | `/portal/officer/*` | `auth,mfa,role:officer,admin,super_admin` | `officer/*` | `Portal\OfficerBoardController/...` |
| Staff portal | `/portal/staff/*` | `auth,mfa,role:officer,admin,super_admin` | `staff/*` | `Portal\StaffController` |
| Office (print/market) | `/office*` | **none** | `office/*` | `Portal\PublicController` |
| Security centre | `/portal/security/*` | **`auth` only** (see P0-1) | `portal/security/*` | `Portal\SecurityController` |

### 2.3 Request/chrome flow
```
Browser
  → Apache vhost (whitelist → index.php; everything else → mirror files or homepage fallback)
  → Laravel router (253 routes) → middleware stack (SecureHeaders, TrackActivity global;
       web: SetLocale/StartSession/VerifyCsrf; route: auth, mfa, role, perm, throttle)
  → Controller (Backend/* or Portal/*) → Service (Shipment, PdfLabel, Mailer, Mfa, Backup…)
  → Blade view → layouts.portal (61 pages) | layouts.public (13) | layouts.auth (10)
       ↳ layouts.partials.fedex-header (1,418 lines, 32 duplicate IDs, no AEM JS)
       ↳ portal.css (162 lines, 1 breakpoint) + 3 AEM clientlibs + fedex-bridge.js (383 lines)
```

---

## 3. P0 — Ship-blockers (fix before any production use)

### P0-1 · MFA bypass via the security centre
**Where:** `routes/web.php:178-194`, `app/Http/Middleware/MfaChallenge.php:20-27`, `app/Http/Controllers/Portal/SecurityController.php`
The whole `/portal/security` group is protected by `auth` only — **not** by `mfa` — and `MfaChallenge` additionally allow-lists every path starting with `portal/security`. A session that has passed password auth but not the MFA challenge can therefore call:
- `POST /portal/security/totp/enable` — enrol the attacker's own authenticator;
- `POST /portal/security/methods/{method}/remove` — drop TOTP/passkey/PIN/email after only the account password;
- `POST /portal/security/recovery/regenerate` — mint fresh recovery codes;
- `DELETE /portal/security/passkeys/{id}` — remove passkeys with **no re-authentication at all**;
- `POST /portal/security/pin`, `POST /portal/security/sessions/revoke`.
Result: complete MFA bypass and account lockout for the legitimate owner.
**Fix:** expose only the challenge GET/verify endpoints pre-MFA; require `mfa`/step-up on every mutation; permit first-time enrolment only when the user has zero factors; audit actor+IP on every change.

### P0-2 · Passkey registration is not MFA-gated → second bypass
**Where:** `routes/web.php:43`, `vendor/laragear/webauthn/src/Http/Routes.php:22`, `app/Http/Controllers/WebAuthn/WebAuthnLoginController.php:27`, `WebAuthnRegisterController.php:20`
The package routes are registered with only the `web` group. A password-only, pre-MFA attacker can register their own passkey, then call `POST /webauthn/login`; `WebAuthnLoginController` sets `mfa_verified_for`, satisfying the challenge. It also logs in **without checking `is_active`**, so suspended accounts authenticate, and there is no throttle or failure audit on assertions. Registration uses `Discouraged` user verification (`fastRegistration`).
**Fix:** add an authenticated + recent-password/step-up gate to `webauthn/register*`; keep only assertion endpoints public; verify `is_active` and role after login; use `secureRegistration()`; throttle and audit failures.

### P0-3 · Public support-ticket IDOR (verified live)
**Where:** `routes/web.php:127`, `app/Http/Controllers/Portal/PublicController.php:102-157`, `resources/views/public/support-lookup.blade.php:24-37`
`GET /portal/support/lookup?t=C-<n>` resolves **any sequential ticket id** and renders the full conversation (`$ticket->messages`, subject, status, sender roles). It is linked from `public/support.blade.php:65`. The fallback branch also runs `SupportTicket::where('subject','like','%'.$q.'%')` with unvalidated `q` (enumeration/DoS) and bypasses the public-tracking setting.
**Verified:** `/portal/support/lookup?t=C-30001` returned a 200 page titled *"Support ticket C-30001 — Open"* with the conversation section.
**Fix:** require ticket id **plus** a matching, verified e-mail or a signed expiring token; drop message bodies from the public view; escape/cap `q`; throttle.

### P0-4 · Admin → super-admin takeover chain
**Where:** `app/Http/Controllers/Backend/UserController.php:86-98`, `app/Http/Controllers/Backend/AdminUserControlsController.php:82-105`, `routes/web.php:245-263`
- `resetPassword()` has **no target-role guard**: any `admin` can reset a `super_admin` password, and the new **temporary password is flashed into the success message**.
- `controls/security` (route line 247, no `perm:`) accepts `remove_totp`, `remove_passkeys`, `remove_pin`, `remove_email_otp`, `clear_lock` against **any** user, including super-admins.
- Only `users/{user}` DELETE and `impersonate` have permission middleware; create/update/toggle/reset/force-logout/controls require only the admin role, so the configurable permission catalogue is decorative.
Chain: admin resets super-admin password → logs in as super-admin → has already stripped MFA if needed.
**Fix:** `abort_unless(!$target->isSuperAdmin() || $actor->isSuperAdmin())` on every destructive user action; add `perm:users.*` to all user routes; never flash or store readable temporary passwords (send a signed reset link); audit explicit actor.

### P0-5 · Full PAN stored reversibly — PCI DSS exposure
**Where:** `app/Services/PaymentCaptureService.php:61-74`, `app/Models/PaymentCapture.php:11`, `app/Http/Controllers/Backend/PaymentAdminController.php:45-62`, `app/Services/BackupService.php:34-56`, `TelegramWebhookController.php:463`
The full card number is stored with `Crypt::encryptString()` in `payment_captures.encrypted_number` and is decryptable by the app (`fullNumber()`), so APP_KEY compromise = full PAN theft. Card capture is a manual "charge later by ops" flow with no gateway tokenization, so the app is in PCI scope, and the number is further exposed by whole-DB backups copied to `storage/` and uploaded to Telegram. CVC is accepted but not stored (still in scope).
**Fix:** never persist PAN/CVC — tokenize at a gateway and store only brand/last4/expiry; purge existing PANs; stop uploading backups off-host; document PCI scope.

### P0-6 · Telegram webhook fails open and executes destructive commands
**Where:** `app/Http/Controllers/Api/TelegramWebhookController.php:41-53`, `database/seeders/FeaturesSeeder.php:44`, `routes/api.php:6`
The signature check is `if ($secret !== '' && !hash_equals(...))`. The seeded default `telegram_webhook_secret` is **empty**, so by default **any unauthenticated POST is accepted**. Chat identity is trusted from the attacker-controlled payload (`$message['chat']['id']`), and `/suspend`, `/activate`, `/backup` (uploads the DB to a chat), `/reply`, approvals and COD release run without a PendingAction gate. There is no `update_id` de-duplication (Telegram retries re-execute commands) and exceptions are returned as HTTP 200 so failures are never retried or alerted.
**Fix:** fail closed when no secret is configured; require `X-Telegram-Bot-Api-Secret-Token`; bind to a server-side chat allow-list; use `update_id` idempotency; gate every mutating command behind PendingAction + role check; return 5xx on failure.

### P0-7 · Production routing: whole sections unreachable / soft-404s as HTTP 200
**Where:** `apache-vhost.conf:29`, `apache-vhost.conf:61-64`
The Laravel forward rule whitelists only:
`portal|ping|up|secure-login|register|admin|staff|fedextrack|wtrk|forgot-login-password|forgot-password|reset-password|fdmenrollment`
It **omits** `office`, `cron`, `t`, `find-location`, `default`, `shippingplus`. Anything unmatched is then caught by lines 61-64 and rewritten to `/www.fedex.com/en-us/home.html` **with HTTP 200**. Consequences in production:

| URL | Expected | Actual with vhost applied |
|---|---|---|
| `/office`, `/office/print-products`, `/office/services` | Office print portal | FedEx **homepage**, HTTP 200 |
| `/cron/trigger` | Scheduler webhook | **Homepage 200** — cron never runs, scheduled jobs/queues/mail drain silently stop |
| `/t/o/{token}` | Open-tracking pixel | Homepage 200 — e-mail open tracking silently broken |
| `/find-location`, `/default/*` redirects (`routes/web.php:119-121`) | Redirect | Homepage 200 |
| `/shippingplus/en-us/guest` | Guest-ship redirect | Mirror guest page (file-exists rule wins) |
| `/en-us/tracking/advanced.html`, `/en-us/shipping/drop-off-package.html` | Custom controllers | Static mirror page — `advancedTrackPage`/`dropOffPage` are dead code in prod |
| Any typo / unknown `.html` or one-segment URL | 404 | Homepage 200 (SEO + trust + silent failures) |
**Fix:** add the missing prefixes to both whitelists, put the self-hosted page rules before the mirror file rules (or move the two advanced pages to `/portal/track/advanced`), and terminate the chain with `index.php` so Laravel returns a real 404.

### P0-8 · Shipment label/receipt IDOR via `?email=`
**Where:** `routes/web.php:139,143`, `app/Http/Controllers/Portal/PdfController.php:13-22`
Routes sit outside any auth group. `authorizeShipment()` authorizes when the query string contains **any** sender/recipient/guest e-mail on the shipment — i.e. anyone who knows an e-mail can download labels/receipts (full addresses, barcodes, brand/last-4, payment amount) for **sequential shipment IDs**, with no throttle and no audit.
**Fix:** authenticated access or `URL::temporarySignedRoute()`; remove the query-param bypass; throttle; audit downloads.

---

## 4. P1 — High severity

### 4.1 Authentication, sessions & authorization
| # | Location | Issue | Fix |
|---|---|---|---|
| 1 | `Auth/AuthController.php:232` | `revokeUserSessions()` deletes rows from the `sessions` DB table, but sessions use the **file driver** (`SESSION_DRIVER=file`) → admin "force logout", password reset and deletion report success while terminating nothing. | DB/Redis sessions, or a per-user session-version column enforced by middleware. |
| 2 | `Auth/AuthController.php:215` | Password reset does not rotate `remember_token` and does not kill live sessions. | Rotate token, purge sessions, notify user. |
| 3 | `Backend/UserController.php:73` | `toggleActive()` (suspend) never revokes sessions, and no middleware re-checks `is_active`. A suspended user keeps full access until session expiry. | Session revocation + `is_active` check in auth middleware. |
| 4 | `bootstrap/app.php:16` | `trustProxies(at: '*')` trusts arbitrary `X-Forwarded-For`; rotating spoofed IPs defeats `throttle:10,1` login limits and the custom rate limiter, and poisons audit data. | Trust known proxy ranges only. |
| 5 | `Auth/AuthController.php:161` | Registration creates a usable account with **no e-mail verification**; `incoming()` matches shipments by `recipient_name` (`ShipmentController.php:172-185`), so anyone can claim an arbitrary e-mail/name and see other customers' shipments. | Signed verification link; match incoming on verified e-mail only. |
| 6 | `bootstrap/app.php:35` + `Http/Middleware/TrackActivity.php:17` | Inactivity timeout is dead code: the middleware is appended **globally**, so it runs before `StartSession` and `$request->user()` is always null; `inactivity_minutes` is never enforced. | Register on the `web` group after auth, or enforce inside auth middleware. |
| 7 | `Models/User.php:14` | `$fillable` includes `role`, `is_active`, `two_factor_secret`, `pin_hash`, `otp_code`, `deleted_at` (without `SoftDeletes`). Any future `update($request->all())` is privilege escalation. | Remove privileged attributes from fillable; explicit DTOs. |
| 8 | `Auth/AuthController.php:103` | Role-mismatch and tombstone errors reveal the account's real role and whether it was deleted → account/role enumeration after a password guess. | Single generic failure + e-mailed guidance. |
| 9 | `Auth/AuthController.php:96` | Failure paths use `back()->withInput()`, flashing the **plaintext password** into `_old_input` in an unencrypted file session. | `withInput($request->only('email'))`. |
| 10 | `Auth/AuthController.php:82` | `back()` follows the raw `Referer` header → open redirect after failed login/reset. | Redirect to explicit routes / same-host validation. |
| 11 | `MfaService.php:43` | `challengeEnforced()` returns false for `required_all`/`staff` users with no enrolled method (seeded default `mfa_mode=staff`), so staff MFA is never enforced until voluntary enrolment. | Fail closed / force enrolment. |
| 12 | `MfaService.php:47,176` (SecurityController) | Last-factor removal is only blocked in **strict** mode; in `staff`/`required_all` modes a user can remove their last method and bypass mandatory verification. | Block last-method removal whenever challenge is required. |
| 13 | `MfaService.php:243` | `stepUpFresh()`/`markStepUp()` exist but nothing calls them; sensitive routes (payment reveal, backups, settings, deletion) have no recent re-auth. | Step-up middleware on destructive endpoints. |
| 14 | `routes/web.php:154` | `/portal/reset-password` POST has **no throttle** while `/reset-password` does. | `throttle:6,1`. |
| 15 | `routes/web.php:180-193` | Security/challenge endpoints have no throttle; `enableEmailOtp` can be spammed to flood e-mail. | Per-user/IP throttles. |
| 16 | `Models/User.php:21` | `ROLES` omits `customer` while `login()` accepts it and `dashboardPath()` handles it; a legacy `customer` row logs in but is redirected to a `role:user` area → 403/redirect loop. | Unify role enum + dashboard map. |
| 17 | `Http/Middleware/SecureHeaders.php` | No CSP at all; `Referrer-Policy: no-referrer-when-downgrade` leaks full URLs (password-reset tokens) cross-origin; HSTS is sent on plain HTTP too. | Add CSP, `strict-origin-when-cross-origin`, secure-only HSTS. |
| 18 | `config/session.php:172,50` | Session cookie `secure` is unset in `.env`/`.env.example`/`render.yaml`, and `encrypt` is false while sessions hold MFA/impersonation state and flashed passwords. | Force Secure in production, `SESSION_ENCRYPT=true`. |
| 19 | `UserController.php:86`, `AdminUserControlsController.php:82` | See P0-4. | — |
| 20 | `AdminUserControlsController.php:53` | `templateStore` copies sender/recipient PII from **any** shipment (by tracking number) into **any** user's templates, no ownership/consent check. | Restrict source to the target user's shipments, audit. |
| 21 | `Backend/TrackingEventController.php:30,41` | Nested event update/delete never verifies `$event->shipment_id === $shipment->id` → IDOR across shipments. `$data['city'] ?: ...` also raises undefined-key 500s when only `location_id` is sent. | `scopeBindings()`/explicit abort; `$data['city'] ?? null`. |
| 22 | `Backend/EmailTemplateController.php:45` | Any `admin` can rewrite lifecycle e-mails (incl. password reset) while only `/test` requires `perm:email.manage` — phishing from the app's domain. | Apply `perm:email.manage` to CRUD + sanitize. |
| 23 | `routes/web.php:219-299` | Shipments, tracking, locations, services, claims, payments, tickets, documents, audit routes have **no `perm:`** — the permission matrix has no effect there. | Apply permissions consistently. |
| 24 | `Backend/AuditLogController.php:20`, `DeletedAccountController.php:17` | Audit log + export and deleted-account listing are open to any admin despite catalogue entries. | Add `perm:audit.view` / `perm:users.delete`. |
| 25 | `config/filesystems.php:36` | `local` disk has `'serve' => true` → framework auto-registers `storage/{path}` GET/PUT routes. Intended? Signed URLs mitigate, but private documents should not be routable. | Set `serve => false` unless deliberately wanted. |
| 26 | `UserDeletionService.php:34-74` | Deletion is not transactional; sessions/credentials/documents destroyed before `delete()`; payment PANs and documents uploaded by the user are left behind. | `DB::transaction`, purge PII, delete by user OR uploader. |
| 27 | `database/seeders/DemoSeeder.php:19-25` | Demo/super-admin fallback passwords (`ChangeMe123!`/`Demo1234!`) and `updateOrCreate` reset the super-admin password on every re-seed; 20 pool numbers added per run. | Opt-in demo seeding; refuse defaults when `APP_ENV=production`. |

### 4.2 Routing, miswiring & navigation
| # | Location | Issue | Fix |
|---|---|---|---|
| 1 | `public/portal-assets/fedex-bridge.js:40` (loaded on **every** portal page, `layouts/portal.blade.php:110`) | Capture-phase submit handler hijacks **any** form containing `input[name="number"]`/`trackingNumber` and redirects to `/portal/track?number=…`. This breaks: admin **Add custom tracking number** (`admin/tracking/generate.blade.php:34-46`), admin **Validate number** (`admin/tracking/validate.blade.php:8-10`), staff **Courier lookup** (`staff/courier.blade.php:14-16`), and public **Get e-mail updates** (hidden `name=number`, `public/track.blade.php:122-129` — subscription POST can never fire). | Do not load the public-site bridge in the portal layout; otherwise allow-list form ids/methods. |
| 2 | `fedex-bridge.js:68-74` | Any form with `input[name="q"]` whose action/inner HTML matches `/locat/i` is redirected to `/portal/locations?q=`. The admin Locations filter action `/portal/admin/locations` contains "locat" → **admin filter never works**. | Same scoping fix. |
| 3 | `fedex-bridge.js:140` | Capture-phase click handler rewrites any anchor whose text is exactly "Locations" to `/portal/locations` → the admin sidebar link **Admin → Locations** (`layouts/portal.blade.php:46`) is dead in English. | Same scoping fix. |
| 4 | `fedex-bridge.js:116,137,388-413` | Click handlers hijack "Shipping" tab links, send guest "Create a Shipment" to the static `ship-manager/login.html`, and a 1.2 s delayed pass rewrites nav URLs **by visible label**, fighting server routes. | Server-render correct hrefs; JS enhancement only, scoped to public chrome. |
| 5 | `layouts/portal.blade.php:43-87` + 61 views | All portals include the full 44-link FedEx **marketing** header for signed-in users, with no sign-out in the header. | Compact authenticated header (logo, user menu, sign out). |
| 6 | `layouts/partials/fedex-header.blade.php:1978` | Mobile nav is dead: AEM CSS collapses the nav under 1023 px and only `.fxg-nav--mobile-menu-open` (set by AEM JS that is never loaded) reveals it; the hamburger has no handler. | Load AEM JS or implement a toggle in the bridge/portal JS. |
| 7 | `fedex-header.blade.php:1686` | "Administrative tools" links `/portal/admin` which has **no route** (`/portal/admin/login`, `/portal/admin/dashboard` only) → 404, and admin/staff links are shown to signed-out visitors. | Correct route + `@auth` gating. |
| 8 | `fedex-header.blade.php:658,844,897,950,1083,1739,1792`; `fedex-footer.blade.php:217,270,398,504,720` | 12+ nav links are hardcoded `href="/"` and only become correct after the JS label-rewrite runs → without JS everything routes to the homepage. | Write real destinations in the partials. |
| 9 | `fedex-header.blade.php:1988` | Header search is `method="POST" action="#"` with no CSRF and no `name` → 419/405 if the JS interceptor fails. | `GET /portal/search` + `name="q"`. |
| 10 | `routes/web.php:66,111,113` | `register/{path}` and `fedextrack|wtrk/track/{path}` catch-alls return 200 for arbitrary paths (soft-404) and the captured path is unused. | Remove or 404 when unused. |
| 11 | `routes/web.php:92-94` | `POST /portal/admin/login` is unreachable (the form posts to `/admin/login`); `GET /portal/staff/login` has no POST counterpart. | Align alias pairs or delete. |
| 12 | `routes/web.php:70-73,151-154` | Password reset duplicated: the broker names/emails use `/reset-password`, while the portal forms post `/portal/reset-password`; the e-mailed link therefore never hits the portal route and vice-versa. | Single canonical flow. |
| 13 | `routes/web.php:45-51` + `resources/views/welcome.blade.php:1` | The Laravel starter page is dead code referencing undefined `route('login')`/`route('register')`/`/dashboard`. | Delete it. |
| 14 | `resources/views/office/*` | Office pages are public (`layouts.public`, no auth) despite being named a portal; every CTA (`marketplace:10,11`, `print-products:30-43`, `services:30-43`) points to `#quote` or drops its `product`/`deadline` fields (controller validates none of them) and then redirects out to `/portal/support`. | Decide public vs staff; real destinations + validation. |
| 15 | `PublicController.php:51-76`, `public/search.blade.php:21` | Location pages use `$l->address_line1`, a column that does not exist (`Location` has `address`) → blank street line. `/portal/locations` also injects results into the mirrored page via `str_replace('</body>')`, rendering them after the mirror's own chrome. | Use `$l->address`; render a real Blade view. |
| 16 | `public/track.blade.php:61` | `$shipment->pod_by->name` treats the integer FK as a relation (`podBy()` exists) → PHP warning, blank "Signed for by". | `$shipment->podBy?->name`. |
| 17 | `public/track.blade.php:109-110` | Public tracking page shows "Print shipping label / Download receipt" links that `PdfController` rejects with 403 for anonymous visitors, and leaks sequential shipment IDs. | Gate on auth/signed URL or hide. |
| 18 | `public/claim-show.blade.php:2` | `@section('title', 'Claim CL-{{ $claim->id }} | FedEx')` — Blade does not interpolate inside a string argument, so the tab title prints literal `{{ $claim->id }}`. | `'Claim CL-'.$claim->id.' | FedEx'`. |
| 19 | `layouts/auth.blade.php:94-101`, `layouts/public.blade.php:22`, `fedex-footer.blade.php:1365+` | The copyright bar is rendered **three times** on auth/public pages (one inside `<main>`, one outside `<footer>`), with duplicate `href="#"` privacy links. | One footer partial. |
| 20 | `public/portal-assets/search-index.json:1` | All 264 search entries are `/en-us/*.html` mirror URLs; no portal page (track, locations, support, claims, office, register) is indexed. | Append portal URLs when generating the index. |
| 21 | `public/portal-assets/fedex-bridge.js:16-21,25-33` | Extra session probe on every page (silently treats logged-in users as guests on failure) and client-side redirects duplicating server rules (`/fdmenrollment`, ship-manager) → double redirects/race with the server. | Server-side redirects only; cache session state. |
| 22 | `public/sw.js:1-25` | Service worker caches `/portal-assets/*` cache-first under a never-bumped cache name, registered with scope `/`; stale CSS/JS persists for returning users, and a `.catch(() => hit)` can resolve `undefined` offline. | Version cache per release, network-first for HTML. |

### 4.3 Data integrity & business logic
| # | Location | Issue | Fix |
|---|---|---|---|
| 1 | `Services/ShipmentService.php:32-44` | Tracking-number allocation is read-then-update with no row lock/atomic claim; concurrent shipments select the same "available" row, the loser hits the unique constraint (500), and `claimTrackingNumber()` can return `null` against a non-nullable return type (TypeError). | Atomic `UPDATE … WHERE status='available' AND id=?`/`lockForUpdate`, retry loop. |
| 2 | `Services/ShipmentService.php:108` | `addEvent()` maps any event type directly to `shipments.status` with no transition rules and no `event_at` monotonicity → a back-dated event can regress `delivered` → `in_transit`, and `delivered_at` is not cleared. | Explicit transition map, terminal states immutable, event ordering. |
| 3 | `Portal/ShipmentController.php:128-141`, `GuestShipmentController.php:66` | `assertValidCard()` is always called, but card rules are only merged when `card_capture_enabled` → turning card capture off makes **every** shipment fail validation. | Call card validation only when capture is enabled. |
| 4 | `Services/PaymentCaptureService.php:61` | No idempotency/duplicate guard (no unique shipment constraint, no existing-capture check) → double submit produces multiple `pending_manual` captures that ops can charge twice. | Unique index on `shipment_id`, `firstOrCreate`/`lockForUpdate`. |
| 5 | `Services/PaymentCaptureService.php:47` | Card expiry is built as the **1st of month+1**, so December cards are rejected all December and other cards are accepted past expiry; CVC strips non-digits (`abc123` passes) and ignores 3-vs-4 digit brand lengths. | End-of-month expiry, strict CVC regex, brand-aware lengths. |
| 6 | `Portal/ShipmentController.php:141` | Shipment is committed before photo store, payment capture and template save (all outside the service transaction) → partial records and duplicates on retry. | One transaction + idempotency key. |
| 7 | `Services/CronService.php:70`, `MailerService.php:130` | `runDue()`/`drainQueue()` have no lock or claim state; overlapping `/cron/trigger` or admin "run now" double-sends e-mails and creates duplicate backups. | `Cache::lock`/DB claim (`FOR UPDATE SKIP LOCKED`), idempotent job keys. |
| 8 | `Portal/ClaimController.php:89-111` | Claim access is inferred with `messages.body LIKE '%(email)%'`, while `store()` writes attacker-supplied e-mail into the body and `%`/`_` are unescaped → cross-account claim access; customer replies reopen closed/paid claims with no rule and stale `decided_by`. | Verified claimant column/token, exact compare, transition guard. |
| 9 | `Portal/OfficerBoardController.php:84-102` | POD `signature` is only `nullable|string`, then `base64_decode`d straight to disk at `pods/{id}` → unbounded memory/disk DoS, arbitrary binary saved as `.png`, empty canvas accepted. | Size cap, `data:image/png;base64` enforcement, image validation, non-blank check. |
| 10 | `Portal/StaffController.php:154` | `$data['user_id'] === $request->user()->id` compares validated **string** with **int** → non-admin staff always get 403 creating their own task. | `(int)`/`integer()`. |
| 11 | `Portal/StaffController.php:45,73` | Clock-in / break-start are check-then-create with no unique open-shift constraint → double-click creates two open shifts. | Partial unique index / atomic conditional insert. |
| 12 | `Portal/StaffController.php:195-206` | Payout review accepts any target status (`paid`→`rejected`), and staff can request any amount with no cap vs logged hours. | Transition map, approval ceilings, server-computed amount. |
| 13 | `Portal/StaffController.php:228` | "Delivered today" uses `updated_at` instead of `delivered_at` → courier metric wrong. | `delivered_at`. |
| 14 | `Portal/DocumentController.php:59,100` | Any `isStaff()` user can fetch **every** document including `visibility='internal'`; the owner then cannot download their own after staff flips visibility; "requested" docs are created with `path => ''` into a NOT NULL column → phantom entries and 404 downloads. | Separate owner/staff authorization; nullable path + explicit requested state. |
| 15 | `Portal/TemplateController.php:28` | Staff can copy **another customer's** shipment (including recipient PII) into their own template. | Admin-only or strip PII. |
| 16 | `Portal/AddressController.php:96,78,44` | CSV import throws `ValueError` when a row has more cells than the header (500); export writes values verbatim → CSV/formula injection; clearing other defaults + create is un-transacted → two defaults. | Normalize rows, prefix risky cells, transaction. |
| 17 | `Services/UserDeletionService.php:52-74` | Multi-table deletion outside a transaction; documents uploaded by the user are orphaned (only `user_id` purged); failures leave a half-deleted account. | Transaction, delete by user OR uploader. |
| 18 | `Backend/TicketController.php:update` + `admin/tickets/show.blade.php:32` | Reply textarea is pre-filled with the stored `admin_reply`, and any non-empty value creates a **new** `TicketMessage` + customer notification on every status/priority save → duplicated replies/e-mails. | Blank reply box, only create on change. |
| 19 | `Services/NotifyService.php:57`, `MailerService.php:143` | Event type is passed as the e-mail template code; types without a template fall back to `<p>{{message}}</p>`, which is rendered literally → customers receive `{{message}}`. | Explicit event→template map, assert at boot. |
| 20 | `Services/AuditLog.php:28` / `IpLocationService.php:20` | Every audited action synchronously does GeoIP (plain HTTP `ip-api.com`, 3 s) plus Telegram (20 s), and all errors are swallowed → slow requests, invisible audit failures, privacy exposure. | Queue the fan-out, HTTPS provider, log failures. |
| 21 | `Services/BackupService.php:24,39` | Dump is MySQL-only (silently skips every table on SQLite yet reports success); escaping only `'` corrupts `\`, newlines, NUL; whole DB stays in memory plaintext. | Driver-aware, `mysqldump --single-transaction` or proper escaper, streaming, encrypt. |
| 22 | `TelegramWebhookController.php:370` | `/track` prints `$e->status` (column does not exist) and interpolates `$e->location` (relation object) → "Object could not be converted to string", swallowed by the webhook catch → command silently fails. | `typeLabel()`/`locationLabel()`. |
| 23 | `TelegramWebhookController.php:245` | `/dellocation` hard-deletes locations referenced by `shipments.hold_location_id`/`tracking_events.location_id` with no FK → dangling references. | Deactivate or add nullOnDelete FKs. |
| 24 | `Models/PendingAction.php:21` | `isPending()` ignores `expires_at`; callers must remember `isExpired()`. Combined with non-atomic approval, actions can execute twice. | Fold expiry in; conditional `update where status='pending'`. |
| 25 | `Models/Shipment.php:67` | COD release only checks `delivered && cod>0` and zeroes `cod_amount` without creating a payment/collection record → COD money movement is unreconcilable. | Create COD collection record + audit. |

### 4.4 Admin, staff & officer portal defects
| # | Location | Issue |
|---|---|---|
| 1 | `admin/users/index.blade.php:41` | Status cell outputs `{{ '<span class="badge green">Active</span>' }}` — **verified live**: the table shows the literal text `&lt;span class=&quot;badge green&quot;&gt;Active&lt;/span&gt;`. Use an `@if` or `{!! !!}`. |
| 2 | `staff/chat.blade.php:16` + `StaffController.php:102` | Chat loads the **first 200 messages ever** (`oldest()->limit(200)`) and never scrolls to the newest → after 200 messages the channel appears frozen. |
| 3 | `officer/board.blade.php:8` | `.board{grid-template-columns:repeat(5,minmax(240px,1fr))}` ≈ 1,256 px minimum → horizontal scroller even on desktop, unusable on phones. |
| 4 | `officer/board.blade.php:48` | Signature canvas has no label/ARIA or keyboard alternative; empty captures are saved as POD. |
| 5 | `OfficerBoardController.php:70` | `remark_visible` is formatted from the **old** status before `addEvent()` updates it → timeline says "Status updated to <previous status>". |
| 6 | `OfficerBoardController.php:50,83` | Any officer can move/claim any unassigned shipment straight to `delivered` without POD, and POD is allowed for `cancelled`/`returned` (re-delivering them, overwriting POD files). |
| 7 | `OfficerBoardController.php:130` | `releaseRequest()` authorization omits `officer_id === null` (unlike move/POD), so unassigned holds cannot be released by the officer holding them. |
| 8 | `admin/settings/index.blade.php:15-53` | All sections are one giant POST with a single Save button ~40 fields down; number settings render as text inputs; anchors jump under the non-sticky header. |
| 9 | `admin/permissions/index.blade.php:10` | Save syncs **every unchecked permission away** with no confirmation or "revoke all" warning → one mis-click strips a role. |
| 10 | `admin/payments/show.blade.php:33` | Reveal `fetch` has no `r.ok` check (403/410 renders an empty styled box); it is a **GET** that writes an audit entry → prefetch/double-click duplicates. |
| 11 | `admin/users/index.blade.php:43`, `admin/jobs/index.blade.php:37` | Edit forms live in per-row `<details>` blocks inflating row height and table min-width; edit belongs on the detail page. |
| 12 | `staff/tasks.blade.php:28` | Non-admin officers see the whole staff list in "Assign to", but the controller aborts 403 unless assigning to self or admin. |
| 13 | `admin/users/index.blade.php:56`, `admin/telegram/setup.blade.php:31` | Suspend/Activate and webhook deletion have no confirmation while lower-risk reset/impersonate do. |
| 14 | `admin/claims/index.blade.php:13`, `admin/payments/index.blade.php:15`, `admin/jobs` `:57`, most `admin/users/show` tables, `staff/dashboard:56`, `staff/payouts:23`, `staff/team:7` | Bare `<table>` without `class="tbl"` → loses header/border/badge styling. |
| 15 | `admin/dashboard.blade.php:25,35` + `portal.css:159` | `.bar-row` fixed at 130 px while value+bar+label need ~149 px → tall bars overflow upward over the card heading. |
| 16 | `staff/chat.blade.php:31`, `staff/courier.blade.php:36`, `officer/board.blade.php:46` | `input[type=file]`/date inputs are not normalized by `portal.css` → native widgets of different heights sit next to 40 px styled inputs. |
| 17 | `admin/users/show.blade.php:36` | No back link on a 156-line deep page; repeated panel headings without anchors. |
| 18 | `admin/deleted-accounts/index.blade.php:17` | Temporary password displayed in a `type="text"` field. |
| 19 | `admin/users/index.blade.php:57-60` + 7 other views | Values interpolated into single-quoted `onsubmit="…'{{ $u->email }}'…"` break with apostrophes. |
| 20 | `admin/tracking/index.blade.php:51` | "Track" opens `/portal/track?number=…` in the same tab, dropping the admin out of the tool. |

### 4.5 User portal defects
| # | Location | Issue |
|---|---|---|
| 1 | `layouts/portal.blade.php:102` + `user/ship-form.blade.php:26`, `portal/security/*`, `public/claim-create.blade.php:7` | Flash/error blocks are rendered **twice** (layout + view) → every validation/success state appears duplicated. |
| 2 | `user/ship-form.blade.php:565` | `showStep(1)` always runs on load → after a server-validation redirect the wizard reopens on step 1 even when the error is on step 6, and card fields are cleared (no `$v()`), forcing re-entry through 5 clicks. |
| 3 | `user/ship-form.blade.php:88,152`, `:21-22` | Sender/recipient "State or province" selects contain **only US states** while 50 countries are offered → CA/UK/AU/MX addresses cannot enter a province; address-book autofill silently drops non-US states. |
| 4 | `user/ship-form.blade.php:409,400-407` | `buildReview()` concatenates names/company/address/contents into `innerHTML` without escaping → DOM XSS from template/address-book data. |
| 5 | `user/ship-form.blade.php:526-543` | Submit handler never disables `#payBtn`/sets `aria-busy` → double-click submits twice (two shipments/charges). |
| 6 | `user/ship-form.blade.php:231` | Submitted `service_id` is a `required` select hidden via `position:absolute;left:-9999px` + `tabindex="-1"`; empty value triggers "invalid form control is not focusable" with no visible error. |
| 7 | `user/ship-form.blade.php:439-456` | Service change binds two listeners + a debounce → 2-3 identical `/portal/ship/quote` requests per change; `fetchQuote` ignores `r.ok` and swallows errors, so quote failures are invisible. |
| 8 | `user/ship-form.blade.php:342-354` | Step change moves focus nowhere (clicked button becomes hidden → focus lost to `<body>`); `scrollTo({top:0})` jumps to the document top, not the wizard. |
| 9 | `user/shipment-show.blade.php:26-37` | POD card says "photo/signature on file" but never renders or links the image → customers are told evidence exists but cannot see it. |
| 10 | `user/shipment-show.blade.php:55` | Eloquent query inside the Blade template; no empty state when no pickup locations exist → required form cannot submit. |
| 11 | `user/incoming.blade.php:12,17,19` | Hard-coded `/portal/track?number=` with `urlencode` (spaces → `+`) instead of named route/`rawurlencode`; empty state hard-codes the user's e-mail. |
| 12 | `user/templates/index.blade.php:12` | A partial payload prints `→ · — kg · 1 pkg`. |
| 13 | `user/dashboard.blade.php:9` | KPI "recent support" shows paginated page count, not total; KPI cards are not links; table paginates with no "View all". |
| 14 | `user/claims/index.blade.php:4`, `claims/show.blade.php:4` | No `h1.page` (page starts with `.card`), breaking the heading hierarchy used everywhere else. |
| 15 | `user/notifications/index.blade.php:14` | Read/unread conveyed only by `●` + font weight, no text/ARIA. |
| 16 | `user/addresses/index.blade.php:40` | File label is a 13 px bold paragraph listing 12 CSV columns → wraps badly on mobile and reads like an error. |

### 4.6 Responsive shell (affects every portal)
| # | Location | Issue |
|---|---|---|
| 1 | `portal.css:58` + `layouts/portal.blade.php:40-92` | At ≤820 px `.sidebar{display:none}` and **nothing replaces it** (no hamburger, drawer, or bottom nav). Phones lose all navigation: dashboards, shipments, claims, documents, security, account and sign-out are unreachable except through inline page links. This is the single worst UX defect in the app. |
| 2 | `portal.css:29` + `layouts/portal.blade.php:19-38` | Crumbbar is a nowrap flex row holding breadcrumb + clock + notifications + locale form + user name + logout; at ≤1000 px items compress and Sign out/locale clip off-screen. |
| 3 | `portal.css:34` | `.main{max-width:1180px}` has no `margin-inline:auto` → on ≥1600 px screens content hugs the 244 px sidebar with ~500 px of dead gutter. |
| 4 | `portal.css:23` | `.layout{min-height:calc(100vh - 54px)}` uses a 54 px header budget, but the AEM header is up to 75 px plus a 35 px crumbbar → every page scrolls even when almost empty. |
| 5 | `portal.css:13-22` | `.topbar/.topnav/.brand/.trackmini/.who` are dead rules (layout renders the AEM header), so there is **no sticky header** as designed. |
| 6 | `portal.css:56` | `.frow/.frow3` collapse only at 820 px, but the 244 px sidebar is still present above 820 → at 821-1100 px fields are ~110-150 px wide. |
| 7 | 14 views incl. `admin/dashboard:72,83`, `admin/claims:13`, `admin/payments:15`, `admin/telegram/setup:8,37`, `admin/users/show` (7 tables), `staff/dashboard:56`, `staff/payouts:23`, `staff/team:7`, `user/notifications:9-25`, `user/tickets:8-21`, `portal/security/index:27-117` | Tables have **no `overflow-x` wrapper** → page-wide horizontal scrolling instead of table scrolling. |
| 8 | `portal.css:43-45` | `table.tbl td` has no `overflow-wrap` → long e-mails/tracking numbers/notes widen tables and defeat wrappers. |
| 9 | `portal.css:53` | Input normalization omits `date`, `file`, `tel`, `search`, `url`, checkboxes → inconsistent native widgets and misaligned rows. |
| 10 | `portal.css:46-52` | No `:focus-visible` styles for `.btn`, `.sidebar a`, `.crumbbar a`; touch targets `.btn.sm` ≈30 px, logout ≈32 px. |

### 4.7 Accessibility
- 293 of 298 `<label>` elements are unassociated with a control (only 5 have `for=`); 115 `aria-*` attributes across 85 views.
- `layouts/partials/fedex-header.blade.php:8` "Skip to main content" is `href="javascript:Void(0)"` (capital V → ReferenceError) and there is no `<main id>` target on public pages.
- 49 duplicate `id="fxg-externalIconPath"` on every page (32 header + 17 footer) — invalid HTML and ambiguous `getElementById`.
- Flash messages lack `role="status"`/`role="alert"`; active sidebar links lack `aria-current="page"`; sidebar `<nav>` unlabeled.
- Auth pages use `<fdx-label>` custom elements without the component JS → **no auth input has an accessible name**.
- `<html lang="en">` is hard-coded while the ES locale switcher changes content; many labels are untranslated English beside `__()` strings.
- Public pages have no `<main>` landmark, no meta description/canonical/OG; auth pages are indexable and duplicated across three aliases.
- Status is color-only in badges; notifications use a glyph only; emoji used as icons without `aria-hidden`.

### 4.8 Positioning / styling inconsistencies
- 702 inline `style=` attributes; layout-level one-offs for notification badge, locale select, sign-out button; repeated `style="margin-top:0"`, `style="margin:0"`, `style="padding:0;overflow-x:auto"`.
- Duplicate component systems: `.btn.light` vs `.btn.secondary`, `.steps/.step` vs page-local `.ship-steps/.ship-step`, two secondary-button patterns.
- Hard-coded brand hexes (`#00674f`, `#b9002b`, `#f4eefb`, `#FF6200`, `#007ab7`, `#dfe0e8`) instead of the CSS variables that exist; `.layout` background `#eef0f5` vs `--bg:#f4f4f7`.
- Footer/copyright duplicated in three layouts; `.footer-note` renders an empty padded paragraph when the setting is blank.
- Page titles use `— Portal` while public pages use `| FedEx`; detail pages show `TRACKINGNUMBER — Portal` with no site context; breadcrumbs never extend beyond one level.
- `<style>` blocks emitted inside `<body>` in `fedex-header.blade.php:2027`, `public/track.blade.php:4`, `portal/security/totp-setup.blade.php:45`, `staff/courier.blade.php:4`, `officer/board.blade.php:7`.

### 4.9 Pagination (global, confirmed live)
28 lists call `->links()`. Laravel 13 defaults to `pagination::tailwind`; no Tailwind build is loaded (no `@vite`) and no custom pagination view exists, while `.pager` only sets `margin-top`. Live proof: `/portal/admin/audit-log` emits `nav aria-label="Pagination Navigation"` with `sm:hidden`, `hidden md:flex`, `w-5 h-5` classes and SVGs without width/height → oversized raw arrows and duplicated mobile/desktop blocks.
**Fix:** publish `resources/views/pagination/portal.blade.php` using `.pager/.btn sm` and set `Paginator::defaultView()` (e.g. in `AppServiceProvider`), or build/load the Tailwind bundle.

---

## 5. Miswired & misrouted pages — consolidated catalog

### 5.1 Production-only failures (Apache rules)
| Source | Destination | Result |
|---|---|---|
| Header "Design & Print"/office nav (`office/marketplace.blade.php:10-11`, `Fedex-header` office links) | `/office*` | HTTP 200 FedEx homepage (never reaches Laravel) |
| External scheduler | `/cron/trigger` | Homepage 200 → **cron never executes**; queued mail, digests, stale-shipment jobs stop |
| E-mail open pixel | `/t/o/{token}` | Homepage 200 → open tracking broken |
| `routes/web.php:121` | `/find-location` | Homepage 200 |
| `routes/web.php:119-120` | `/default/*` redirects | Homepage 200 |
| `routes/web.php:80-81` | `/shippingplus/en-us/guest` | Static mirror guest page, route never runs |
| `routes/web.php:114-115` | `/en-us/tracking/advanced.html`, `/en-us/shipping/drop-off-package.html` | Static mirror page → `advancedTrackPage`/`dropOffPage` dead |
| Any unknown URL | — | Homepage 200 (soft-404) |

### 5.2 In-app wrong links / dead destinations
| Source | Link/problem |
|---|---|
| `fedex-header.blade.php:1686` | `/portal/admin` → 404 (no such route); shown to guests |
| `fedex-header.blade.php` 7× + `fedex-footer.blade.php` 5× | `href="/"` until JS rewrites by label after 1.2 s |
| `fedex-footer.blade.php:323` | `href=""` → reloads current page |
| footer `:1512`, `public.blade.php:22`, `auth.blade.php:99` | `href="#"` "Your Privacy Choices" (no-op, duplicated) |
| `fedex-header.blade.php:8` | `javascript:Void(0)` skip link |
| header tabs `:26,589,817,1003,1136,1552`, search/close `:1974,1997,2000` | `href="#"`/`javascript:void(0)` — keyboard Enter does not open menus |
| `fedex-footer.blade.php:1056` | language dropdown needs Bootstrap JS (not loaded) → Español unreachable |
| `public/support.blade.php:11` | Lookup form has no `method`/`action` (JS-only) |
| `public/advanced-track.blade.php:10`, `dropoff.blade.php:17`, `support-lookup.blade.php:9` | `@csrf` inside `GET` forms → token leaks into URL/history/referrer |
| `public/track.blade.php:104,106` | "Report missing package"/"Obtain POD" both go to generic support |
| `public/support.blade.php:37` | `/portal/ship` (auth-only) offered to guests; guest equivalent is `/portal/ship/guest` |
| `office/*` CTAs | `#quote` anchors only; quote fields silently dropped |
| `login.blade.php:79` vs `forgot.blade.php:11` | Inconsistent alias sets (4 login / 3 register / 4 forgot URLs), no canonical/301 |

### 5.3 Bridge-script hijacks (JS-level miswiring)
- Any form with `input[name="number"]` → `/portal/track` (breaks admin tracking manual/validate, staff courier, public subscribe).
- Any form with `input[name="q"]` and "locat" in action/HTML → `/portal/locations` (breaks admin locations filter).
- Anchor text "Locations" → `/portal/locations` (kills admin sidebar Locations link).
- "Shipping" tab click → ship-manager static page instead of opening the menu.
- Guest "Create a Shipment" → static `ship-manager/login.html`.
- Nav hrefs rewritten by visible label every load (server routes become secondary to JS).

### 5.4 Dead / unreachable code
- `resources/views/welcome.blade.php` (unused; undefined `route('login')`/`route('register')`).
- `public.locations` and `public.advanced-track`/`dropoff` controllers effectively dead in production (mirror wins).
- `routes/web.php:94` `GET /portal/staff/login` with no POST; `POST /portal/admin/login` unreachable.
- `office` pages described as a portal but public and unauthenticated.
- `TrackActivity` inactivity logic never executes (global middleware ordering).
- `stepUpFresh()`/`markStepUp()` never called.
- `public/portal-assets/search-index.json` indexes no app pages.

---

## 6. Portal-by-portal assessment

### 6.1 Public site (marketing mirror + tracking/support/claims/guest ship)
**Strengths:** tracking, advanced tracking, locations, drop-off, support lookup, claim create/show, guest shipping, office print pages all exist and render; throttles on public APIs; tracking API + session probe are clean JSON.
**Problems:** soft-404 and unreachable routes (see 5.1); support-lookup IDOR (P0-3); location street line blank (`address_line1`); search only indexes the mirror; advanced-track form loops back to the static page in prod; public tracking page links to 403 PDFs; claim title literal Blade; office pages unreachable in prod and their quote forms lose data; no meta/canonical/OG; no `<main>`; duplicate footers; 357 KB homepage with 79 anchors and 1.4 MB CSS.

### 6.2 Auth screens
**Strengths:** visually close to FedEx login; role-specific banners and cross-links; throttled login/register/reset.
**Problems:** no accessible labels (custom `<fdx-label>` without JS); no `<h1>`; password-reset route duplication; error text cleared on focus (`login.blade.php:136-137`); `withInput()` stores plaintext password; role/deleted-account enumeration; Terms checkbox has no `name` (consent never submitted, `register.blade.php:163,318`); auth pages indexable and triplicated; `data-beasties-container` build leftover and ignored cache meta tags.

### 6.3 User dashboard
**Strengths:** complete feature set (ship wizard, incoming, addresses, templates, documents, tickets, claims, security, account, notifications); timeline and cards are clear; ownership checks rejected other users' records correctly in the crawl.
**Problems:** duplicate flash blocks; wizard UX/responsiveness/XSS/double-submit issues; 5 tables unreadable on mobile (3 without wrappers); no filters on any list; status badges mostly one color; broken Tailwind paginator; POD card with no evidence; double-echoed labels; mixed EN/ES; broken state selects for non-US; hidden required `service_id`; KPI counts wrong.

### 6.4 Admin portal
**Strengths:** broad coverage (dashboard, shipments + events, tracking numbers + validation/export, users + controls + impersonation, locations, services, claims, payments/reveal, tickets, e-mail templates, scheduled jobs, backups, permissions, settings, audit, deleted accounts, documents review, Telegram setup). Live crawl: 24/25 pages 200; no PHP errors.
**Problems:** P0-4 privilege chain; escaped badge text (verified); duplicate ticket replies; single giant settings form; destructive permissions sync without confirmation; 14 tables without overflow wrappers; bare tables missing `.tbl`; bar-chart overflow; inline `<details>` edit forms; GET with side effects on payment reveal; bridge hijack of tracking/locations tools; no `perm:` on most routes; audit export silently capped at 5,000 rows; no sort on any list.

### 6.5 Staff / officer portal
**Strengths:** shift clock in/out, breaks, courier view, tasks, chat, team, payouts, dispatch board, POD capture, document review, support queue — real operational tooling, and the courier screen is the most mobile-friendly page (single column, big buttons).
**Problems:** chat first-200 freeze; board always horizontal; empty-canvas POD; status regressions and no POD requirement for delivery; payout transition holes; task assignment string/int bug; wrong "delivered today" metric; unwrapped tables; unstyled native widgets; bridge hijack of courier lookup; no per-role menu differences beyond the sidebar.

### 6.6 Office (print & services)
**Strengths:** attractive catalog/marketplace pages.
**Problems:** public (no auth) despite portal framing; unreachable in production (5.1); every CTA points to `#quote`; quote forms drop product/deadline because the controller validates neither; success redirects out to support; near-identical duplicated pages with 31/14/14 inline styles and 17/8/8 hardcoded colors; heading order h1→h3.

---

## 7. Responsive breakpoint matrix (condensed)

| Surface | ≤820 px | ≤600 px |
|---|---|---|
| Portal shell | Sidebar hidden, **no navigation**; AEM header nav collapsed/inert | Crumbbar items overrun; Sign out/locale clipped; content width ≈264 px |
| Dashboard | KPI grid stacks; 3 tables unwrapped | 7-column tables unreadable; bar charts collide |
| User lists | Notifications & tickets scroll the page; shipments/documents scroll inside cards | 7-column tables need horizontal scroll; paginator oversized |
| Rate & Ship | Step chips wrap to 2 rows; grids 1-col | 6 stacked step chips; hidden required `service_id`; card row tight; errors appear at top of a very long form |
| Security centre | 3 unwrapped tables with full-width inputs/buttons | Horizontal page overflow |
| Admin lists | Wrapped tables scroll; per-row edit forms widen rows | Action column cramped; paginator raw |
| Admin settings/users-show | Bare tables overflow; giant single form | Very long unscannable form; anchors under header |
| Officer board | 5×240 px horizontal scroller | Same inside 319 px viewport; POD canvas off-screen |
| Staff chat | Bubbles fit; input row cramped | Opens at oldest message; file input unstyled |
| Staff courier | Works best; 2-col buttons tight | "Out for delivery" wraps; bridge breaks lookup |
| Office/public | Grids collapse; double gutters on claim pages | Hero wraps; CTAs no-op |
| Any 821-1100 px | 244 px sidebar + 3-col grids → 110-150 px inputs | — |

---

## 8. Data model & performance observations

**Missing indexes / FKs:** `shipments.officer_id`, `shipments.updated_at`, `shipments.delivered_at`, `support_tickets.user_id/assigned_to`, `notifications(user_id, read_at)`, `claims.tracking_number`; FKs absent on `documents.user_id/shipment_id`, `ticket_messages.ticket_id`, `addresses.user_id`, `shipment_templates.user_id`, `shipments.officer_id/hold_location_id`, `tracking_events.location_id`, `claims.decided_by`, `payment_captures.processed_by`. Deletion leaves orphans (partially mitigated by `UserDeletionService`).

**Type defects:** `documents.path` NOT NULL used as `''` for requested documents; `users.deleted_at` dead (no `SoftDeletes`); `payment_captures.exp_month/exp_year` varchar; `shipment_templates.payload` longText JSON with no validation; legacy `customer` role not in `ROLES`.

**N+1 / hot paths:** `PublicController::advancedTrackPage` (up to 30 lookups × events), `TrackingNumberService::generatePool` (one `exists` per candidate), `User::mfaMethods` (query per call, several per page), `DashboardController::user` (4 counts), `NotifyService` subscriber queries per event, `TelegramWebhookController::paymentsText`, `layouts.public.blade.php:20` settings query per render, locations page re-reads mirror HTML from disk each request.

**Unbounded tables / retention:** `audit_logs`, `search_logs`, `login_activities`, `email_logs`, `cron_logs`, `notifications` grow forever; backup builds the whole DB in memory → OOM risk; audit export capped silently at 5,000.

**Duplication:** 1,418-line header + 1,168-line footer partials copied from the mirror; 3 AEM stylesheets duplicated per layout; 3 copies of the copyright bar; near-duplicate office pages; `.topbar`/`.btn.secondary` dead patterns.

---

## 9. Deployment, operations & quality engineering

| # | Item | Evidence |
|---|---|---|
| 1 | **`APP_DEBUG=true` shipped in `.env.example`** (and current `.env`); no custom error pages → any 500 can expose stack traces/env details if debug leaks to production. | `.env.example:4`, `bootstrap/app.php:38` |
| 2 | **Ephemeral APP_KEY each container boot** when unset (`docker-entrypoint.sh`) — every redeploy invalidates sessions/encrypted data. | `docker-entrypoint.sh` APP_KEY block |
| 3 | `php artisan migrate --force \|\| true` in entrypoint → **silent schema failures**; deploy "succeeds" with a broken DB. | `docker-entrypoint.sh` |
| 4 | Docker runs as root with `chmod -R 777 storage bootstrap/cache`; no opcache tuning. | `Dockerfile:38-42` |
| 5 | `Dockerfile` uses `php:8.4` while `render.yaml` comment says 8.2 and composer requires `^8.3`; local runs 8.5 → three runtime versions, no CI matrix. | `Dockerfile:9`, `composer.json`, PHPUnit output |
| 6 | Dev/prod asset gap: the three AEM clientlibs + `/content/dam` images exist only in `fedex-mirror/` and are exposed by Docker symlinks; `php artisan serve` renders unstyled chrome (verified 404s). No `public/` copies for non-Apache hosts (Render health check is fine, but any other host breaks). | `Dockerfile:62-73`, live asset check |
| 7 | `SESSION_DRIVER=file` with multi-instance/scale-out would break sessions; admin revoke operations no-op (see P1-1). | `config/session.php`, `.env` |
| 8 | Queue `sync` → e-mail/Telegram/PDF work inside request/cron; cron double-run risk amplified. | `.env`/`render.yaml` |
| 9 | No staging, no CI beyond `.github/workflows/keep-alive.yml`; no Pint/PHPStan/ESLint gates; 6 tests for 41 controllers. | `.github/`, `phpunit.xml` |
| 10 | `DemoSeeder` + `FeaturesSeeder` re-grant permissions and reset super-admin password on re-seed; `PortalSeeder` overwrites admin-edited settings. | `database/seeders/*` |
| 11 | Audit trail is unreliable: actor attribution errors (impersonation attributed to victim, deletion actor stored as subject), swallowed failures, 20 s synchronous Telegram calls. | `AuditLog.php:28`, `UserController.php:163`, `UserDeletionService.php:66` |
| 12 | Mirrored FedEx analytics/consent/ad scripts and external references remain in the partials/pages (AEM, DataDome, Optimizely references); for a clone this is a legal/brand dependency and adds weight. | `fedex-mirror/` + header partial |
| 13 | Local `.env` contains live-looking TiDB credentials (not git-tracked, but present on disk) — rotate if this workspace is shared. | `.env` (values intentionally not reproduced) |

---

## 10. Remediation roadmap

### Phase 0 — Stop the bleeding (0-3 days)
1. Close MFA bypass: add `mfa`/step-up to all `/portal/security` mutations; restrict `MfaChallenge` allow-list to challenge+verify only; gate `webauthn/register*` behind step-up; check `is_active` in `WebAuthnLoginController`.
2. Fix support-lookup IDOR (ticket id + verified e-mail/token; remove message bodies).
3. Add target-role guards to `resetPassword`, `controls/security`, `forceLogout`, `toggleActive`; stop flashing temporary passwords; add `perm:users.*`.
4. Fail-closed Telegram webhook; require secret header + chat allow-list + `update_id` idempotency; gate `/backup`, `/suspend`, `/deleteuser`.
5. Remove PAN storage (tokenize; store last4/exp only); disable Telegram backup upload; purge existing PANs.
6. Fix `apache-vhost.conf`: add missing prefixes to both allow-lists, move advanced-track/dropoff to portal paths or exclude them from mirror rewrite, end the chain with `index.php` (real 404s).
7. Replace `?email=` PDF authorization with auth/signed URLs; throttle + audit.
8. Add a mobile drawer to `.crumbbar`/sidebar for ≤820 px (aria-expanded/controls, Esc/overlay close, focus trap, all sidebar links + sign out).

### Phase 1 — High-severity hardening (1-2 weeks)
- Session/security: DB sessions or session-version revoke; rotate remember token on reset; re-check `is_active`; trusted-proxy ranges; add CSP + referrer/cookie hardening.
- Authorization consistency: apply `perm:` to all admin resources; scope nested bindings; fix claim/incoming ownership matching; document visibility rules.
- Bridge isolation: stop loading `fedex-bridge.js` in the portal layout (or scope every handler to public chrome/allow-listed forms); server-render correct nav hrefs.
- Fix escaped badge, duplicate ticket replies, chat pagination/scroll-to-latest, officer board layout, status transition map, tracking allocation atomic claim, card-validation gate, payment idempotency/expiry/CVC, POD size/validation, staff task int/string bug, payout/clock-in guards.
- Pagination: publish styled pagination view and set `Paginator::defaultView`.
- Replace duplicated flash rendering; fix wizard step restore + hidden required `service_id`; escape `buildReview`; single submit guard; non-US provinces.
- Wrap all tables; extend `portal.css` input normalization; add focus-visible + touch targets; associate labels.
- Delete dead code: `welcome.blade.php`, duplicate footer bars, dead `.topbar` rules, unused office duplicates.

### Phase 2 — Quality & polish (2-4 weeks)
- Responsive overhaul of the shell (centered main, real header height, crumb bar wrapping, breakpoints below 820, board stacking, security tables → cards).
- Accessibility pass (labels/for, landmarks, aria-current, flash roles, focus management, auth `<label>`s, skip link, lang attribute + translations).
- Styling consolidation: tokenize colors, remove inline styles, one button/badge/wizard system, one footer/header partial, move `<style>` blocks out of `<body>`.
- E-mail/SMS correctness (event→template map, unsubscribe/consent, per-user prefs incl. `sms`, verify subscriptions).
- Performance: add indexes/FKs, fix N+1s, retention jobs for log tables, cache mirror page reads, stream/encrypt backups, queue GeoIP/Telegram/audit fan-out.
- Observability & ops: custom 404/500/419 pages, real health check, structured logging, cron runbook + external scheduler with header auth, backup/restore test, `APP_DEBUG=false` everywhere, secret rotation, remove demo seeding from production.
- Testing/CI: target ≥60% coverage on auth/authz/PdfController/ShipmentService/PaymentCapture/Claim/SupportTicket; PHPStan/Larastan; Pint; route smoke test (all GET routes for each role); browser smoke (Playwright) for the mobile shell and the ship wizard; CI matrix PHP 8.3/8.4.

---

## Appendix A — Live crawl summary (parameter-free GET routes)

| Role | 200 | 302 | 403 | 404 | 500 | Notes |
|---|---|---|---|---|---|---|
| Anonymous | 32 | 64 | 1 | 0 | 0 | 403 = `/cron/trigger` without secret; all protected pages redirect to the role-appropriate login |
| User | 18 | 0 | 4 | 0 | 0 | 403s are correct ownership/role denials (admin area, officer area, other users' shipment/ticket) |
| Officer | 15 | 0 | 3 | 0 | 0 | officer dashboard/board/shipments/tickets/documents/staff pages all 200 |
| Super-admin | 70 | 24 | 2 | 0 (25 param pages: 1 expected 404) | 0 | all admin modules, officer dashboard and staff pages reachable |
| Sensitive anon probes | — | — | label/receipt 403 | claims/1 404 | — | `/portal/support/lookup?t=C-30001` leaked a full conversation |

## Appendix B — Verified positives worth preserving
- Blade/PHP compile clean, no `dd()`/raw SQL/debug leftovers in app code.
- Role middleware boundaries work for normal flows; no duplicate routes/names.
- All 272 `route()` references resolve except two in dead code.
- 131 CSRF tokens over 148 forms (the remainder are GET forms).
- Real module breadth: 41 controllers/14 services/32 models implementing a full shipping lifecycle.
- Security headers exist (nosniff/frame-deny/HSTS), login/register/reset throttled, health endpoint `/up`.
- `.env` untracked; `git status` clean.

## Appendix C — Reproduction commands
```powershell
# baseline
php artisan view:cache
php artisan route:list --json
php vendor/bin/phpunit
# route-reference cross-check (expects only login/register in dead welcome.blade)
# live smoke (requires a running server)
curl.exe -s -o NUL -w "%{http_code}" http://127.0.0.1:8000/ping
curl.exe -s "http://127.0.0.1:8000/portal/support/lookup?t=C-30001"   # P0-3 proof
curl.exe -s -b admin.jar http://127.0.0.1:8000/portal/admin/users      # escaped badge proof
# count unassociated labels / inline styles
```
```sql
-- suggested index/constraint audit after phase 1
SELECT table_name, index_name FROM information_schema.statistics
WHERE table_schema = DATABASE() ORDER BY table_name, index_name;
```

---

*Report generated from static source review plus a live authenticated crawl of the running instance. Findings are labelled by severity; items marked "verified live" were reproduced against the running app. No application files were modified during the analysis.*
