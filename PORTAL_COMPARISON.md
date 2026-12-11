# Three-portal comparison → FedEx Management portal blueprint

Compared 2026-12-11:
`YourCpaExpert Last Before Hostinger ID verif` ·
`frontfield-remodel pinelas fcu` ·
`ifwglobal`

## Summary table

| Aspect | YourCpaExpert | Frontfield FCU | IFW Global |
|---|---|---|---|
| Stack | Laravel **11**, PHP 8.2, Livewire 3, Jetstream, Sanctum, Tailwind | Laravel **10**, PHP 8.2, Blade, Sanctum, Breeze | **Custom vanilla PHP** (no framework), `config.php` globals, MySQL |
| Routing | `routes/web.php` (62 KB, closure-heavy) + `api.php`; role-split controllers: `GuestView` / `ClientView` / `StaffView` / `Admin*` | `routes/web.php` (40 KB) + separate **`routes/admin.php`** (32 KB); `Backend/*Controller` resource pattern, `Frontend/*` for customer side | **File-based**: slug dirs + `.htaccess` pretty URLs (`/about` → `/about-us.php`), `admin/*.php` screen-per-file, `api/*.php` endpoint-per-file |
| Roles / areas | Guest · Client · Staff · Admin (separate controller namespaces) | Customer(User) · Account Officer (query-scoped to own `staff_id`) · Super-Admin (unrestricted, institution scope) via spatie/laravel-permission | Admin · Staff · Client (custom session/roles.php, `admin/roles.php` screen) |
| Overview | Admin dashboard + daily Telegram digest | `Backend/DashboardController` KPI overview, officer-scoped | `admin/index.php` dashboard, chat/SSE, audit logs |
| Configurability | **spatie/laravel-settings**: typed settings (General, Header/Footer, SEO, SMTP, Social, Logo, PageSection…), `AppSettingsController`/`PageSettingsController`, installer package | DB `Setting` model + settings screens (site/mail/sms/theme/custom CSS/nav/language/social), dotenv-editor, multi-institution branding by env (`DEFAULT_INSTITUTION`) | `config.php` (18 KB) + `admin/settings.php` (35 KB) DB-backed settings, `globalize_settings.php` |
| Telegram | **Full**: `POST /api/telegram/webhook`, `/telegram/setup-webhook`, two-way chat (`telegram_message_id`, `is_telegram_reply`, `telegram_reply_enabled` toggle), `TelegramApprovalService` (approve invoice proof etc. from Telegram, audit-logged), daily digest + weekly DB backup **to Telegram** | Telegram webhook + notifications wired into Auth/Institution/Transaction/Backup/St
aff flows; env `TELEGRAM_BOT_TOKEN/CHAT_ID` | Env `TELEGRAM_BOT_TOKEN/CHAT_ID` in render.yaml; chat unread-reminder cron; notifications polling |
| Cron / keep-alive | **`/ping` endpoint** labelled “external cron (Render free-tier sleep prevention)”; secret-guarded `GET /cron/weekly-backup`, `/cron/daily-digest` (`CRON_SECRET` + `hash_equals ?key=`); Artisan commands invoked through those routes; `healthCheckPath: /ping` in render.yaml | Laravel scheduler (`disable:inactive_users` daily, `transfer:process-scheduled` everyMinute) + `CronJobController` endpoint pattern; GitHub Actions only for Android build | Standalone `cron_*.php` scripts (backup, chat unread reminders, invoice reminders, SLA monitor) meant to be hit by external cron |
| Deployment | Docker `php:8.2-apache`, docroot `public/`, entrypoint: bind `$PORT`, `storage:link`, `migrate`, config/view cache; TiDB `pdo_mysql:4000`; env secrets `sync:false` | Docker `php:8.2-apache`, docroot repo root, entrypoint binds `$PORT`, `migrate`; TiDB; multi-service render.yaml per institution | Docker (adapted for Render), `.htaccess` security (block `.git`, no-exec uploads), same TiDB + `CRON_SECRET`/Telegram env pattern |
| Root URL | Laravel `public/index.php` — `/` is the GuestView homepage | Laravel front controller — `/` is customer frontend | `/` = `index.php` homepage (307 KB), DirectoryIndex |

## Common pattern (all three)

1. **Docker web service on Render** (`php:8.2-apache`, bind `$PORT`, `migrate` on boot, TiDB via `pdo_mysql:4000`, SSL CA env).
2. **Secrets never in git**: `sync:false` env vars in render.yaml (`DB_PASSWORD`, `APP_KEY`, `CRON_SECRET`, `TELEGRAM_*`).
3. **External cron** does the scheduling — Render free has no scheduler: hit a `/ping` keep-alive every few minutes + secret-guarded `/cron/*` endpoints for digests/backups/reminders.
4. **Telegram as an admin channel**: bot token/chat id env, webhook, two-way replies, approvals, digests/backups pushed to Telegram.
5. **DB-backed settings editable by Super-Admin only** — typed settings classes (YourCpa) or Setting screens (Frontfield/IFW); officers/staff see a scoped subset.
6. **Role-scoped areas**: Guest(public) / Client(User) / Staff-Officer(scoped) / Admin(full) — separate route groups & controllers per area.

## Adopted for FedEx Management (this repo)

- **Stack:** Laravel (latest, YourCpa pattern: docroot `public/`, entrypoint migrate+cache) — scaffold next; Docker already in place serving the mirror.
- **Routing:** `/` = public homepage (mirrored FedEx site now; Blade later), `/portal` → admin/officer landing, future groups: `guest/` public, `user/` customer, `staff/` officer-scoped, `admin/` Super-Admin (Frontfield `routes/admin.php` separation).
- **Keep-alive:** static `/ping` file now (`pong`), Laravel `GET /ping` JSON later + `healthCheckPath: /ping`; GitHub Action every 10 min (`.github/workflows/keep-alive.yml`) **plus** recommended external cron-job.org/UptimeRobot every 5 min (`KEEPALIVE.md`).
- **Cron jobs (planned, secret-guarded `/cron/*`):** daily digest → Telegram, weekly DB backup → Telegram, shipment/pickup reminders, SLA monitor — mirroring YourCpa `SendDailyPracticeDigest`/`SendWeeklyDatabaseBackup` and IFW `cron_*` scripts.
- **Telegram (planned):** `POST /api/telegram/webhook`, `TelegramApprovalService` pattern (approve shipments/refunds from Telegram, audit-logged), two-way staff/customer chat replies, `TELEGRAM_BOT_TOKEN`/`TELEGRAM_CHAT_ID`/`CRON_SECRET` as Render `sync:false` env vars.
- **Configurability:** spatie/laravel-settings-style typed DB settings (site, rates, pickup windows, packaging, email/SMS templates, Telegram toggles) editable only by Super-Admin; Officers get scoped dashboards only (Frontfield officer scoping).
