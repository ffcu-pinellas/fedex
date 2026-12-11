# FedEx Management — frontend mirror / rebuild

Reference download of https://www.fedex.com/en-us/home.html and its subpages
(raw HTML = browser **View-Source** equivalent), plus a crawler to re-run it.
Use the mirrored HTML/CSS/JS as the starting point for the rebuilt frontend
to be tested on **Render**, backed by **TiDB** (MySQL-compatible).

> Note: pages are served by Akamai — fetches are slow (~5–11s/page) and
> asset URLs contain session-ish query tokens. The crawl is resumable by
> simply re-running it; already-saved files are overwritten.

## Quick start — single page (View-Source)

```powershell
# Windows curl.exe equivalent of View-Source:
powershell -ExecutionPolicy Bypass -File .\scripts\download.ps1
# custom page:
powershell -ExecutionPolicy Bypass -File .\scripts\download.ps1 -Url "https://www.fedex.com/en-us/shipping.html"

# or raw curl:
curl.exe -L --compressed -A "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0.0.0 Safari/537.36" `
  https://www.fedex.com/en-us/home.html -o fedex-mirror\www.fedex.com\en-us\home.html
```

## Crawl homepage + subpages recursively

```powershell
pip install -r requirements.txt
python -u download_fedex.py                                # 200 pages, depth 3, delay 0.8s, unbuffered log
python -u download_fedex.py --max-pages 50 --max-depth 2   # quick run
python -u download_fedex.py --max-pages 500 --max-depth 4 --delay 1.5
python -u download_fedex.py --no-assets                    # HTML only
```

Options: `--start-url`, `--output fedex-mirror`, `--max-pages`, `--max-depth`, `--delay`

## Output layout

```
fedex-mirror/
  www.fedex.com/en-us/home.html        # raw homepage HTML (View-Source)
  www.fedex.com/en-us/<subpage>.html   # crawled subpages, URL path preserved
  <host>/<path>/*.css *.js *.png ...   # assets referenced by those pages
  manifest.jsonl                       # url, status, file, bytes, content-type per fetch
  pages.txt                            # list of saved HTML page URLs
  crawl.log                            # console log of the last run
```

## Download status (completed 2026-12-11)

- **Phase 1:** 300 pages saved (302 fetch attempts; homepage depth 0, all depth-1
  subpages linked from it, then depth-2 pages in BFS order until the 300 cap —
  the cap was reached at depth 2, mostly `customer-support/faqs/*`).
  Full numbered list: `PAGES_DOWNLOADED.md`; final URLs/files: `fedex-mirror/pages.txt` (425 entries incl. redirects).
- **Auth/targeted fetch:** audit (`audit_links.py`) found 39 linked-but-not-downloaded
  auth/account URLs (incl. `secure-login/`, `register/`, `en-us/create-account.html`
  → `open-account.html`); +23 priority app pages fetched by `fetch_pages.py`
  (61 saved) with assets, 23 redirect-alias stubs, and 2 missing `og:image` assets
  (`fetch_meta_images.py`). Total pages saved: **361**.
- **Phase 2:** 2,271 unique assets processed (CSS/JS/images/fonts incl. CSS
  `url(...)` round) + 804 from the targeted fetch + 60 blog `dims4` images via their
  Brightspot sources. Mirror total: **2,492 files / 287 MB** / `manifest.jsonl` 2,438 entries.
- **Verify:** `python verify_mirror.py` — 15,069 page asset refs + 1,700 CSS refs checked.
  Residual 72 flagged refs are all upstream-404/junk/present-elsewhere: FedExSans
  fonts (present under 5 other clientlib paths), jquery-ui icons (6 files present;
  refs are quoted-encoding artifacts), glyphicons + `FX_calendar` + SFMC `/lib/…`
  images (HTTP 404 upstream), Brightspot `I22OPSFM` icons (404/soft-404 upstream),
  stale `office.fedex.com` Magento images (404 upstream), 2 assets FedEx returns
  HTTP 200 with **0 bytes**, and JS-string junk refs. Nothing obtainable from FedEx is missing.
- **Localized routing (2026-12-11):** `localize_mirror.py` stripped every
  `*.fedex.com` (and mirrored CDN) host reference from HTML/JS/CSS — **0 routing
  refs to fedex.com remain**; dead page links remap to `/`, dead form actions to `#`.
  Apache (`apache-vhost.conf`): `/` serves the homepage internally (URL stays `/`),
  `/portal` = portal landing, `/ping` = keep-alive, host-folder fallbacks serve
  `/en-us/…`, `/etc.clientlibs/…`, `/content/dam/…` etc. locally. See `KEEPALIVE.md`,
  `PORTAL_COMPARISON.md`.
- **Why it took ~2 hours:** Akamai answers each request in ~5–15s (homepage alone:
  11s TTFB via curl). Phase 1 was sequential BFS discovery (300 × ~12s ≈ 62 min);
  Phase 2 was 2,271 assets (8 workers, host-throttled).
- Delay note in `download_fedex.py`: re-run with `--max-pages 600` to continue into
  depth-3 pages if needed (it re-fetches and overwrites existing files).

Homepage stats (first fetch): title *"Track & Ship Online or Find Nearby
Locations | FedEx"*, ~350 KB HTML, 131 `<a>` links (~100 on www.fedex.com),
15 scripts, 8 stylesheets/links, 64 images.

## Next steps (while download runs)

1. **GitHub** — create repo, push this folder. Decide whether to commit the
   full `fedex-mirror/` (can be 100 MB+) or commit it to a `mirror` branch /
   Git LFS and keep `main` for the rebuilt app.
2. **TiDB Cloud** — create cluster, note host/port/user/password.
   TiDB is MySQL-wire-compatible (Laravel `pdo_mysql`, port 4000, as in the
   Frontfield portal). Keep credentials in `.env` / Render env vars only
   (never commit — see `.gitignore`, `.env.example`).
3. **Render Web Service — Language: Docker.** The portal will replicate the
   Frontfield FCU admin/officer portal (Laravel/PHP, roles, DB-backed settings,
   scoped officer dashboard/overview), which runs on Render via Docker
   (`php:8.2-apache`) because PHP is not a native Render runtime. This repo now
   contains that Docker scaffold (`Dockerfile`, `apache-vhost.conf`,
   `docker-entrypoint.sh`, `render.yaml` with `env: docker`) — see
   `PORTAL_PLAN.md` for the full decision table (Docker vs Node/Python/Ruby/
   Elixir/Go/Rust) and module plan. `server.py` remains only as a local
   Python mirror-preview tool; it is not the Render runtime.

## Files

| File | Purpose |
|---|---|
| `scripts/download.ps1` | One-page View-Source download via `curl.exe` |
| `download_fedex.py` | Recursive crawler, 2 phases: (1) all HTML pages depth<=3 (www.fedex.com only, deduped by path), (2) all unique CSS/JS/images/fonts incl. CSS `url(...)` refs, in parallel |
| `server.py` | Local Python preview of the mirror only (not the Render runtime) |
| `Dockerfile` / `apache-vhost.conf` / `docker-entrypoint.sh` / `render.yaml` | Render **Docker** web service (Laravel/PHP + TiDB portal, Frontfield pattern) |
| `index.php` (`fedex-mirror/index.php` copy) | Portal-overview landing served until Laravel is scaffolded |
| `PORTAL_PLAN.md` | Admin/Officer portal architecture mapped from Frontfield FCU |
| `requirements.txt` | `requests`, `beautifulsoup4`, `lxml` |
| `fedex-mirror/` | Downloaded mirror + `manifest.jsonl` |
