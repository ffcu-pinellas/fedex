# FedEx Management portal — build plan (from the Frontfield FCU admin/officer portal)

Reference implementation examined:
`C:\Users\USER\Downloads\frontfield-remodel pinelas fcu`
(Laravel 10 / PHP 8.2, Blade, `routes/admin.php` + `web.php`,
`app/Http/Controllers/Backend/*`, `resources/views/backend/*`,
deployed on Render as **Docker** `php:8.2-apache` → TiDB `pdo_mysql:4000`.)

## Runtime decision: Docker (Render Web Service → Language: Docker)

| Option | Verdict for this portal |
|---|---|
| **Docker + Laravel/PHP** | **CHOSEN.** Exact Frontfield pattern: server-rendered Blade admin, DB-backed settings, spatie roles/permissions, TiDB-MySQL — all proven in production on Render. PHP is not a native Render runtime, so Docker is the supported way to run it. |
| Node | Viable full-stack JS, but discards the working Laravel admin patterns and splits maintenance from the existing portal codebase. |
| Python 3 (Django/FastAPI) | Django-admin is strong for CRUD, but a parallel stack to the team's Laravel portal; settings/roles/overview would be rebuilt differently. (Python here remains the download/mirror tooling only.) |
| Ruby (Rails) | Fast scaffolding, same parallel-stack problem, no existing codebase to reuse. |
| Elixir (Phoenix) | Excellent LiveView admin, but smallest ecosystem for TiDB/MySQL CRUD portals and no team codebase. |
| Go / Rust | Performance irrelevant for a CRUD admin portal; slowest to build full configurability; TiDB drivers/ecosystem weaker for this use. |

## Portal pattern to replicate (Frontfield → FedEx Management)

**Roles & scoping** (`spatie/laravel-permission`, `auth('admin')` guard)
- `Super-Admin` — unrestricted: all modules, all settings, institution/branch scope.
- `Account Officer` equivalent → **`Officer`** — queries scoped to own assigned
  shipments/customers (`staff_id = current officer`), exactly like
  Frontfield `DashboardController` officer scoping.
- Further staff roles (e.g. Support, Billing) via the same permission-gate pattern
  (`permission:site-setting|email-setting` style middleware per module).

**Overview dashboard** (`Backend/DashboardController` + `backend/dashboard.blade.php`)
- KPI cards + charts: shipments today/in-transit/delivered/exceptions, pickups due,
  active customers, revenue; officer sees only their scoped numbers (cache + scope filters).

**Full configurability** (`SettingController`, `Setting`/`PageSetting` models,
DB settings table edited from the admin UI, `SettingServiceProvider` loads them
globally; env-level config via `.env` edited in-dashboard/.env-editor)
- Site/branding, rates & surcharges, packaging/supplies catalogue, pickup windows,
  email/SMS templates, navigation/menus, language, themes/custom CSS.
- Rule: anything an admin can change in Frontfield's *Settings* screens must be
  changeable here from the DB — no code edits, no redeploys for config changes.

**Manageability modules** (one `Backend/*Controller` + Blade CRUD views each, like
Frontfield's User/Branch/Transaction/Loan controllers + `routes/admin.php`)
- Customers, Shipments (create/track/exceptions), Pickups, Rates/Quotes,
  Packages & Supplies, Locations/Branches, Delivery Manager, Support Tickets,
  Notifications (email/SMS templates), Users/Roles, Audit/Activity log.

**Multi-tenant config** (`InstitutionController`, `DEFAULT_INSTITUTION` env)
- Same codebase serves multiple brands/branches by env + DB scope
  (`admin_institution_id`, allowed-institutions list) — directly reusable.

**Deployment** (already scaffolded in this repo: `Dockerfile`, `apache-vhost.conf`,
`docker-entrypoint.sh` binding Apache to Render `$PORT` and running
`artisan migrate --force` when Laravel lands, `render.yaml` env: docker)
- TiDB Cloud via `DB_CONNECTION=mysql`, port 4000, SSL CA — credentials only in
  Render env vars / local `.env` (never committed).

## Next build steps
1. Scaffold Laravel 10 in this repo (`composer create-project laravel/laravel`)
   keeping `Dockerfile`/`render.yaml`; point DocumentRoot to `public/`.
2. TiDB migrations: `settings`, roles/permissions, officers, customers,
   shipments, pickups, rates, packages, locations, tickets, notifications.
3. Port Frontfield patterns: scoped Dashboard, SettingController + settings UI,
   RoleController, officer onboarding/gate middleware.
4. Rebuild the public frontend from `fedex-mirror/` (pages + assets already
   downloaded) as Blade views under the same routes.
