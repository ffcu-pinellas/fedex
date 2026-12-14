# FedEx Management — Feature & Improvement Recommendations

**Date:** 2026-12-14
**Basis:** full codebase audit + completed overhaul (Phases A–F) + reference review of YourCPA-Expert staff module and Frontfield FCU Telegram/banking flows.
**Legend:** Impact (★ = low … ★★★★★ = very high) · Effort (S ≤1 day, M ≤1 week, L >1 week).

---

## 1. Admin portal

### 1.1 Operations cockpit (★5, M)
Turn the dashboard into a live work queue: one unified “Needs action” list across exceptions, stuck-in-transit, pending claims, payments awaiting manual charge, documents awaiting review, refunds, failed mail/SMS. Add bulk actions (assign officer, add scan event, notify customer, export CSV) and saved filter presets per admin. The current dashboard links to modules but still requires admins to hunt inside each one.

### 1.2 Customer 360 delivery console (★5, M)
One page per customer combining: profile, KYC/verification state, addresses, delivery preferences, standing instructions, vacation holds, incoming shipments, templates, claims, tickets, payments, sign-in methods, sessions and audit timeline. Most data already exists — this is aggregation + editable panels (delivery prefs/incoming/templates/security already wired via `AdminUserControlsController`; surface them as tabs with save-per-section).

### 1.3 Claims workflow with real money trail (★5, M)
Claims currently change status/notes but do not create a financial record. Add claim → `payment/refund` ledger entry (integer cents), approval limits per admin, payout proof upload, SLA timers (first response, decision deadline), and automatic customer + Telegram notifications on every transition. Add a claims aging report.

### 1.4 Pricing & service management (★4, M)
Rate rules live mostly in service columns (`base_rate`, `per_kg_rate`, `estimated_days`). Add: zone surcharges, fuel surcharge %, residential/remote surcharges, dimensional-weight divisors, insurance rate, COD fee, peak-season windows, per-account discounts. A rate simulator (“quote as customer”) should show the breakdown before saving.

### 1.5 Location management upgrade (★4, M)
Locations are DB-driven now, but the admin form lacks geocoding, embeds a single opening-hours text field, and has no service capability flags. Add address validation/geocode, structured weekly hours, service list (drop-off, print, hold), capacity notes, active/deactivate already exists, import/export CSV, and a map preview. Wire `/portal/locations` to the same data (done) and expose `/locations` API for map/search.

### 1.6 Bulk & import tooling (★4, M)
Shipments/tracking numbers/users/locations need bulk import (CSV with validation preview + dry-run) and bulk actions. Export should be streaming (currently audit export silently caps at 5,000 rows; payments/shipments need CSV/XLSX).

### 1.7 Approval center (★4, S–M)
A single “Approvals” inbox for Telegram-originated and in-app requests: payments, claims, payouts, holds, refunds, feature toggles. The `PendingAction` registry + Telegram approval service already exist — add an in-app view with approve/reject + reason, so Telegram is not the only approval surface.

### 1.8 Audit/observability console (★4, M)
Audit log gets filters (actor, action, IP, date) and a detail drawer (before/after JSON), export, retention policy (currently unbounded). Add failed-job/queue monitor, mail/SMS delivery stats, and a “what did this admin do today” digest.

### 1.9 Role/permission matrix UX (★3, S)
Permissions exist (`perm:`), but most admin routes are not yet permission-guarded and the UI is a raw checkbox sync. Add per-area grids per role with “changes pending” diff, presets (Finance, Operations, Support), and prevent accidental mass-revoke (confirm + undo).

### 1.10 White-label / branding (★3, L)
Several strings/colors are hard-coded FedEx. Add settings for logo, brand colors, support phone/email, footer note (partially exists) so the same app can be re-branded or used as a demo environment without code edits.

---

## 2. User / customer portal

### 2.1 Notification centre upgrades (★4, S–M)
Preferences exist but are coarse. Add per-event controls (out for delivery, exception, delivered, claim update, payment), channel matrix (email/SMS/Telegram/in-app), digest option, quiet hours, and one-click unsubscribe tokens that work without login. Avoid e-mailing `recipient_email` without consent (flagged in audit).

### 2.2 Delivery management actions (★5, M)
Beyond instructions/vacation hold: “deliver to neighbour”, “leave at location”, “pickup at FedEx Office”, “reschedule”, “signature release”, “delivery window”, “hold until date”, each with eligibility rules by shipment status. Persist as a request + officer approval flow, and notify the recipient.

### 2.3 Real proof-of-delivery (★4, M)
Customers see “photo on file” but cannot view it. Add authenticated download/thumbnails for POD photo/signature, delivery photo gallery, and a “dispute delivery” action that opens a claim prefilled with the shipment.

### 2.4 Address book + validation (★4, M)
Address book already imports/exports CSV. Add FedEx-style address validation (or a deterministic checker), autocomplete, default sender/recipient flags, labels, and import preview with row-level errors (current import can 500 on malformed CSV).

### 2.5 Payment methods & invoices (★5, M)
Add saved payment methods (tokenized; full PAN only until the switch), invoices with PDF, payment history per shipment, retry failed payments, and a “pay now” link for pending balances. Switch to last-4-only storage when testing completes (one config flag + remove `fullNumber()`).

### 2.6 Self-service profile & security (★4, S)
Profile editing now exists (name/phone). Add e-mail change with verification, password change, session/device list with revoke, MFA enrolment nudges, recovery codes download, and “sign out everywhere”. Add account deletion request flow with 30-day grace (tombstone already exists).

### 2.7 Shipment wizard polish (★4, M)
Remaining wizard gaps: step-restore after validation, non-US state/province inputs (currently US-only selects in the logged-in wizard), quote error surfaces, draft autosave, multi-piece package editor, and address-book autofill for both sender and recipient.

### 2.8 Claims & support (★4, S–M)
Claims centre is rebuilt; add evidence uploads (photos/invoices), claim status timeline notifications, SLA messaging, and a “contact support about this claim” deep link. Support tickets should show attachment upload + canned replies.

### 2.9 Mobile PWA (★4, M)
Fix offline behaviour: service-worker cache versioning, network-first HTML, offline page, install prompt, push notifications for shipment events (Web Push), and SMS fallback.

---

## 3. Staff / officer portal

### 3.1 Scheduling & roster (★5, M)
Positions/clock/ledger are in; add shift templates, weekly roster builder with drag/drop, availability requests, swap requests, no-show alerts, and overtime warnings. Feeds timesheets and payouts.

### 3.2 Task kanban + SLA (★4, S–M)
The task review flow exists (submit → approve/return). Add kanban columns, due-date filters, SLA badges, recurring tasks, bulk assign, and attachments preview.

### 3.3 Chat upgrade (★4, M)
Current staff chat is DM + poll. Add channels (dispatch, branch, support), read receipts, typing indicators, @mentions, attachment previews, and Telegram two-way bridge (reply-to-thread) so officers can answer from their phone.

### 3.4 Timesheet & payroll (★5, M)
Payout holds and ledger exist. Add weekly timesheet view with edit/approve, break-aware overtime rules, pay-period locking, paystub PDFs (print view exists), direct-deposit export (ACH CSV), and tax/withholding placeholders.

### 3.5 Roster-based permissions UX (★4, S)
17 seeded positions + custom positions are in. Add a “position card” UI showing permission chips, clone-position action, and guardrails when a permission is removed from a position with active staff.

### 3.6 Field/courier app polish (★4, M)
Courier screen exists. Add barcode scanning (camera), offline scan queue, signature capture, photo compression + upload retry, route list with map link, and “arrived” geofence check.

---

## 4. Telegram bot

### 4.1 Production webhook (★5, S)
Bot token and chat ID are configured and outbound + inbound verified locally. On deploy: set the public URL and click **Admin → Settings → Telegram ops → Register webhook** (secret is already generated and enforced). Keep the secret out of URLs; rotate if leaked.

### 4.2 Notification tuning (★4, S)
All audited actions now notify with IP + geo. Add per-event enable/disable (`telegram_events` setting exists), quiet hours, digest mode for low-priority events, and a per-admin chat mapping so different teams get different alerts.

### 4.3 Command surface expansion (★4, M)
Already: status/health/pending/approve/reject/locations/claims/staff/payments/backup/broadcast/reply/track/stats/users/.. Add: `/shipment <id> status <status>`, `/hold`, `/claim`, `/payout`, `/timesheet`, `/roster`, `/mail` and multi-step wizards with inline keyboards (create user/staff, compose e-mail), plus pagination for long lists.

### 4.4 Security hardening (★5, S)
- Encrypt `type=secret` settings at rest (bot token, webhook secret, mail/SMS keys are currently plaintext in DB/backups).
- Bound the webhook processing time and add per-chat rate limits.
- Approved-action audit should include the Telegram chat/user identity, not only "system".

---

## 5. Platform / engineering

### 5.1 Close the security backlog from the audit (★5, M)
Prioritized list still open: pre-MFA security mutations, WebAuthn registration step-up, support-lookup IDOR (now hardened but needs token/email verification), PDF `?email=` authorization, admin→super-admin target guards, session revocation under file driver, `trustProxies('*')`, CSRF exceptions, PAN encryption at rest, full-address/PAN retention policy, rate limits on reset/security endpoints, CSP + cookie hardening.

### 5.2 Test & CI (★5, M)
79 tests/1,721 assertions is a good base. Add: Playwright smoke for mobile drawer + wizard + tracking + guest ship; route authorization matrix test (every route × role); PDF structural test in CI; Telegram fixture test in CI; PHPStan/Larastan level 6; Pint; dependency audit. GitHub Actions currently only has a keep-alive workflow.

### 5.3 Deployment hardening (★5, S)
- Remove `php artisan migrate --force || true` silent failure in the entrypoint.
- Fail fast when `APP_KEY` missing instead of generating an ephemeral key.
- Run as non-root, storage 775 (not 777).
- Add `/up` diagnostics (DB, cache, queue, storage) and Sentry/structured logging.
- Publish real 404/419/500/503 pages.

### 5.4 Performance & data lifecycle (★4, M)
Add indexes/FKs flagged in the audit; retention jobs for `audit_logs`, `search_logs`, `login_activities`, `email_logs`, `telegram_updates`, `cron_logs`; queue Telegram/GeoIP/audit fan-out; cache mirror pages; compress images; streamed/encrypted backups (currently whole DB in memory, plaintext, and optionally uploaded to Telegram).

### 5.5 Internationalization finish (★4, M)
Translation layer (1,421 keys, EN/ES parity) is in. Remaining: replace app flash-message fragments with parameterized keys, translate validation (vendor lang publish), translate e-mail templates, add ES mirror header/footer variant, hreflang + localized URLs, and an ES QA sweep for layout overflow.

### 5.6 Account/session model (★3, M)
Move to database/Redis sessions for real revocation, add session versioning, device trust, and “remember me” token rotation. This unlocks admin force-logout and password-reset session kill (currently a no-op with file sessions).

---

## 6. Suggested next 30 / 60 / 90 days

**Next 30 days (highest value, low risk):** production webhook registration; secret-at-rest encryption; close the 8 P0 security items; Playwright smoke + CI; customer POD download + delivery actions; payment methods/invoices; admin approvals inbox; notification preferences.

**60 days:** rates/surcharges engine; claims financial ledger; roster/scheduling; chat channels + Telegram bridge; staff timesheets/paystubs; performance indexes + retention jobs; real error pages + monitoring.

**90 days:** multi-piece shipping + address validation; PWA push notifications; white-label settings; ES e-mail templates + mirror chrome; direct-deposit/ACH export; advanced reporting (revenue by service/route/customer, claims aging, staff utilisation).

---

## 7. Delivered in this pass — portal polish slice (2026-12-14)

**Scope:** Admin / User / Officer portals only. Public tracking, guest-ship, Telegram webhook/controller, `resources/views/staff/*`, `AdminStaffController` and `lang/en|es/ui.php` were not modified. New copy lives in `lang/{en,es}/fedex.php` (388 keys each, EN/ES parity verified). Everything below is implemented and covered by `tests/Feature/PortalPolishTest.php` plus a live crawl.

### 1.7 Approval centre — delivered (in-app Approvals inbox)
- New **Admin → Approvals** inbox: `GET /portal/admin/approvals` (`admin.approvals.index`) with status tabs (Pending · Expired · Approved · Rejected · All) and counts, action-type filter, search across ID/action/subject/requester/payload, pagination, requester, linked record, safe payload summary (secrets/card data stripped like the Telegram cards), live expiry countdown (JS + server fallback) and per-row **Approve** / **Reject** (optional reason prompt).
- Approve/Reject call `TelegramApprovalService::execute()/reject()` — `lockForUpdate`, status re-check, idempotent handlers, audit (`telegram_pending_executed` / `telegram_pending_rejected`). Decisions are echoed in plain text to the Telegram ops chat in the existing `Action #N approved by X.` shape (the original approval card is edited in place when present). Expired rows cannot be approved and are closed with a reason.
- Sidebar **Approvals** link with live pending badge; admin dashboard **Approvals pending** KPI (with expired warning) linking to the inbox; `DashboardController` counts.
- New `approvals.manage` permission (catalogue + admin default + migration `2026_12_14_200002_add_approvals_permission`) guards the routes alongside `role:super_admin,admin`. `PendingAction` gained display helpers (action label, requester, safe payload summary, status/expiry labels/colour).
- Tests: list/filter, approve-once + replay refusal + audit, reject + reason, expired refusal, role/perm guards, dashboard KPI.

### 1.2 Customer 360 — delivered (tabbed console)
- `admin/users/show` rebuilt as **Customer 360** with tabs: Account & profile · Delivery preferences · Incoming shipments · Templates · Claims & tickets · Payments · Sign-in security · Activity & audit; at-a-glance stat strip; `.card` sections; explicit save buttons; responsive tables; keyboard/hash-friendly tabs.
- Every previous management action preserved and re-homed: profile edit (name/phone/role/branch/supervisor), suspend/activate, reset password, force logout, impersonate, delivery prefs/standing instructions/vacation/locale/remote-sign default, staff details, template add/delete, admin sign-in security actions, permanent delete (typed email + reason, permission-gated and hidden for self), claims, sign-in history, audit trail.
- New data surfaced: payments, support tickets, active/delivered/incoming/claim/ticket/charged counts, audit rows where the account is the subject, supervisors list for the edit form. Duplicated legacy inline-styled blocks (Account / Security / Recent shipments) removed; danger zone moved to a red confirmed card; `super_admin` target guards shown in the UI.
- Backlog: KYC/verification state and address-book panels (rest of 1.2); address book remains its own module.

### 2.3 Proof of delivery — delivered
- Authenticated `GET /portal/user/shipments/{shipment}/pod/{photo|signature}` (`user.shipments.pod`; `?download=1` for attachment) served from the private `local` disk with per-shipment ownership checks (owner, admin, assigned officer; everyone else 403; missing file 404), MIME-derived safe extension, `nosniff` and `Cache-Control: private`.
- Thumbnails + view/download links on `user/shipment-show`; POD thumbnail/link on `user/shipments`; POD cards added to admin and officer shipment pages. **Dispute this delivery** deep-links to the claim form prefilled with the tracking number.
- Tests: owner 200 (photo/signature/download), other customer 403, unassigned officer 403, assigned officer + admin 200, missing 404, page/list rendering.

### 2.2 Delivery management actions — partial (coherent "Request a delivery change" panel)
- `user/shipment-show` now has one **Request a delivery change** panel (deep-linked from the page-head action): delivery instructions + remote signature release (per shipment), hold at a FedEx location with picker, and an explicit reschedule/hold note with a support CTA. Closed shipments show a "changes no longer available" notice instead of dead forms.
- Backlog: deliver to neighbour, leave at location, pickup-at-FedEx-Office selection, hold-until date picker, eligibility rules by status, officer approval flow.

### 2.1 Notification centre — delivered (per-event channel matrix)
- `user/notifications` rebuilt: activity list plus an event × channel matrix (**In-app / Email / SMS** × Shipment created, Status changes, Out for delivery, Delivered, Delivery exceptions, Proof of delivery, Support replies), category guide, SMS + quiet hints, SMS-not-configured note. No Telegram column: per-user Telegram delivery is not supported (alerts go to the ops chat), so a note explains that instead of showing a no-op toggle.
- Backend: `NotificationController::prefs` saves per-event-per-channel cells (`delivered_email`, …), derives channel master switches from the matrix, keeps legacy event flags in sync, and preserves the ops-only `telegram` pref untouched. `NotifyService` routes in-app/email/SMS per cell (`event_channel`) with legacy fallback; SMS fan-out moved into `push()` so every opted-in event works and no double-send remains.
- Fixed toggles: `sms` was missing from the saved pref keys (silent no-op) and the hidden Telegram toggle was being reset on every save.
- Backlog: quiet hours, digest option, one-click unsubscribe tokens, claim/payment event groups.

### Global portal polish + mobile QA — delivered (this pass)
- `portal.css`: tabs, stat strip, approvals inbox, status pills, POD gallery/thumbnails, preference matrix, check-row helpers, danger card, `.kpi.amber`, sidebar nav-count, method-row/inline-form overflow fixes; ≤640 rules for scrollable tabs, 2-col stat strip, 1-col POD, full-width reject form, compact matrix, `.table-scroll` in `.card.flush`, full-width page-head actions; ≤420 button wrapping. Existing classes preserved.
- `portal.js`: progressive-enhancement tabs (hash deep links, arrow/Home/End keys, stat-card `data-tab-link`), live expiry countdown; drawer, table wrapping, flash roles/dismiss and confirm logic retained — the mobile drawer works from every portal page via the shared layout.
- Tables: every admin/user/officer/portal table now has `class="tbl"` and a server-rendered `.table-scroll` wrapper (19 views wrapped, plus Jobs log, Telegram setup and Security tables styled). No unwrapped or unstyled portal tables remain.
- Page headers/actions: Approvals nav + dashboard KPI; Audit Log export moved into `.page-head`; Scheduled Jobs, Users and Telegram Setup got `.page-head`; Telegram Setup links to Approvals/Settings; admin shipment show + officer shipment show got `.page-head` and POD cards; officer board inline `<style>` moved into the design system and got `.page-head`; Sign-in security rebuilt with h1 + page-head, styled method rows, labelled PIN form and wrapped device table.
- **Not finished / left as backlog:** a few secondary admin pages keep their original `h1 + subtitle` structure without a `.page-head` wrapper (backups, deleted accounts, email templates, locations, services, settings, permissions, tickets, tracking, staff console) — their tables are wrapped/styled, headers unchanged; all `resources/views/staff/*` and `AdminStaffController` intentionally untouched; all other recommendations above remain backlog.

**Verification (this pass):** `php -l` clean on changed PHP; `php artisan view:cache` OK; full `php vendor/bin/phpunit` → **107 tests, 1998 assertions, OK** (15 new tests); live HTTP checks with fresh admin/user/officer/other-customer logins → Approvals 200, approve #3 + reject #4 executed via the shared service (rows done/rejected, replay refused, expired refused, audit written; test rows + audit + Telegram fixture cleaned up), POD 200 for owner + 403 for another customer, Customer 360 200, notification prefs 302 + persisted, 57-page crawl all 200; mobile CSS grep: no un-overridden fixed widths ≥100 px, `.filters`/`.reject-form` reset at ≤640, media queries at 420/640/820/900/1024/1200.
