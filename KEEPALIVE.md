# Keep-alive setup (Render free tier)

Render **free** web services spin down after ~15 minutes without traffic and
take ~1 minute to wake. All three reference portals (YourCpaExpert, Frontfield,
IFW Global) solve this with an **external cron hitting a lightweight endpoint** —
YourCpaExpert literally labels its route *"Lightweight keep-alive endpoint for
external cron (Render free-tier sleep prevention)"*. Do BOTH of these:

## 1. External cron (primary, do this yourself — free account)

Use https://cron-job.org (or UptimeRobot https://uptimerobot.com):

1. Sign up (free), create a cron job / monitor:
   - **URL:** `https://fedex-consignment.onrender.com/ping`
   - **Interval:** every **5 minutes** (cron-job.org free allows 1 min; 5 is enough)
   - **Method:** GET, follow redirects
2. Optional second job every 30 min to `/` (homepage) as a smoke check.

`/ping` here is a static file served by Apache with body `pong` — cheapest
possible wake-up hit, no PHP/DB work. Later, the Laravel `GET /ping` JSON route
replaces it at the same URL (add `healthCheckPath: /ping` in render.yaml, as
YourCpaExpert does).

## 2. GitHub Actions backup (already added)

`.github/workflows/keep-alive.yml` pings `/ping` + `/` every 10 minutes from
GitHub's schedulers. GitHub cron can be delayed under load and scheduled
workflows pause after 60 days without repo activity — treat it as a backup
only, not the primary mechanism.

## Secret-guarded cron endpoints (when the Laravel portal lands)

Mirror YourCpaExpert: `GET /cron/daily-digest?key=<CRON_SECRET>`,
`GET /cron/weekly-backup?key=<CRON_SECRET>` (guard: `hash_equals(env CRON_SECRET)`),
each also pinged by the same external cron at its own schedule. Never expose
these without the secret.
