"""
Download FedEx homepage + subpages (like browser View-Source) and mirror assets.

Usage:
    python download_fedex.py
    python download_fedex.py --max-pages 300 --max-depth 4 --delay 0.8
    python download_fedex.py --start-url https://www.fedex.com/en-us/home.html

Output (mirrors URL paths, httrack/wget style):
    fedex-mirror/www.fedex.com/en-us/home.html
    fedex-mirror/www.fedex.com/en-us/shipping.html
    fedex-mirror/<asset-host>/<path>.css|js|png|...
    fedex-mirror/manifest.jsonl
    fedex-mirror/pages.txt
"""
import argparse
import csv
import hashlib
import json
import mimetypes
import os
import re
import sys
import threading
import time
from collections import deque
from concurrent.futures import ThreadPoolExecutor
from urllib.parse import urljoin, urlparse, urlunparse, parse_qs

try:
    import requests
except ImportError:
    print("Missing dependency: pip install requests beautifulsoup4 lxml")
    sys.exit(1)

try:
    from bs4 import BeautifulSoup
except ImportError:
    print("Missing dependency: pip install requests beautifulsoup4 lxml")
    sys.exit(1)

UA = ("Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
      "AppleWebKit/537.36 (KHTML, like Gecko) "
      "Chrome/126.0.0.0 Safari/537.36")

HEADERS = {
    "User-Agent": UA,
    "Accept": "text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8",
    "Accept-Language": "en-US,en;q=0.9",
    "Referer": "https://www.fedex.com/en-us/home.html",
}

SKIP_SCHEMES = ("mailto:", "tel:", "javascript:", "data:", "sms:", "blob:")

def normalize(url: str) -> str:
    p = urlparse(url)
    # drop fragment, lowercase host
    return urlunparse((p.scheme, p.netloc.lower(), p.path or "/", p.params, p.query, ""))

def is_fedex_host(host: str) -> bool:
    host = host.lower()
    return host == "fedex.com" or host.endswith(".fedex.com")

def page_key(url: str) -> str:
    # Dedupe by path only: FedEx ?method=...&link=1 etc. are session variants of same page
    p = urlparse(url)
    return f"{p.scheme}://{p.netloc.lower()}{p.path or '/'}"

def url_to_local_path(base_out: str, url: str) -> str:
    p = urlparse(url)
    host = p.netloc.lower() or "www.fedex.com"
    path = p.path or "/"
    # Windows-safe: strip leading /
    path = path.lstrip("/")
    if path == "" or path.endswith("/"):
        path = path + "index.html"
    else:
        # /en-us/home.html -> keep; /en-us/home (no ext) -> home/index.html
        basename = path.rsplit("/", 1)[-1]
        if "." not in basename:
            # check if it looks like a page (no asset extension)
            if not re.search(r"\.(css|js|png|jpe?g|gif|svg|ico|woff2?|ttf|eot|xml|json|pdf|mp4|webm|webp|avif)$", basename, re.I):
                path = path.rstrip("/") + "/index.html"
    # query string -> short hash suffix so ?a=1 and ?a=2 don't collide
    if p.query:
        h = hashlib.md5(p.query.encode()).hexdigest()[:8]
        root, ext = os.path.splitext(path)
        path = f"{root}__q_{h}{ext or '.html'}"
    # sanitize windows-illegal chars (%XX kept as-is is fine; replace <>:"|?*)
    path = re.sub(r'[<>:"|?*]', "_", path)
    # decode %20 etc for filenames? keep encoded to avoid surprises, except spaces
    path = path.replace("%20", " ")
    return os.path.join(base_out, host, *path.split("/"))

def ext_from_ct(ct: str, url: str) -> str:
    ext = os.path.splitext(urlparse(url).path)[1]
    if ext:
        return ext
    guess = mimetypes.guess_extension(ct.split(";")[0].strip())
    return guess or ""

class Downloader:
    def __init__(self, out_dir, max_pages, max_depth, delay, download_assets=True, workers=8):
        self.out_dir = out_dir
        self.max_pages = max_pages
        self.max_depth = max_depth
        self.delay = delay
        self.download_assets = download_assets
        self.workers = workers
        self._local = threading.local()
        self._lock = threading.Lock()
        self.visited_pages = set()   # page_key()s
        self.queued_pages = set()    # page_key()s already in BFS queue
        self.visited_assets = set()
        self.asset_urls = set()      # collected during page crawl, downloaded in phase 2
        self.start_host = None
        self.manifest = []
        os.makedirs(out_dir, exist_ok=True)

    def _session(self):
        # requests.Session is not thread-safe: one per thread, same headers/cookies-less
        if not hasattr(self._local, "session"):
            s = requests.Session()
            s.headers.update(HEADERS)
            self._local.session = s
        return self._local.session

    def _mark_asset(self, url):
        with self._lock:
            if url in self.visited_assets:
                return False
            self.visited_assets.add(url)
            return True

    def fetch(self, url, binary=False):
        for attempt in range(3):
            try:
                r = self._session().get(url, timeout=30, allow_redirects=True)
                if r.status_code in (429, 500, 502, 503, 504) and attempt < 2:
                    time.sleep(2 * (attempt + 1) + self.delay)
                    continue
                return r
            except requests.RequestException as e:
                if attempt == 2:
                    print(f"  ! FAILED {url[:200]} -> {e}", flush=True)
                    return None
                time.sleep(1.5 * (attempt + 1))
        return None

    def save(self, url, content_bytes):
        local = url_to_local_path(self.out_dir, url)
        os.makedirs(os.path.dirname(local), exist_ok=True)
        with open(local, "wb") as f:
            f.write(content_bytes)
        return local

    def download_asset(self, url):
        """Download one asset; RETURN sub-URLs found in CSS (no recursion here)."""
        if not url or url.startswith(SKIP_SCHEMES):
            return []
        url = normalize(url)
        if not self._mark_asset(url):
            return []
        subs = []
        # Already downloaded in a previous run? Reuse it, still parse CSS for subs.
        local_existing = url_to_local_path(self.out_dir, url)
        if os.path.isfile(local_existing) and os.path.getsize(local_existing) > 0:
            if urlparse(url).path.lower().endswith(".css"):
                try:
                    text = open(local_existing, encoding="utf-8", errors="ignore").read()
                    subs = [urljoin(url, m) for m in re.findall(r"url\(\s*['\"]?([^)'\"]+)['\"]?\s*\)", text) if not m.startswith("data:")]
                except Exception:
                    pass
            return subs
        r = self.fetch(url, binary=True)
        if r is None:
            return []
        if r.status_code >= 400:
            self.log(url, r.status_code, "", 0, r.headers.get("Content-Type", ""))
            return []
        data = r.content
        if not data:
            return []
        ct = r.headers.get("Content-Type", "")
        local = self.save(url, data)
        self.log(url, r.status_code, local, len(data), ct)
        if "text/css" in ct or urlparse(url).path.lower().endswith(".css"):
            try:
                text = data.decode("utf-8", errors="ignore")
                subs = [urljoin(url, m) for m in re.findall(r"url\(\s*['\"]?([^)'\"]+)['\"]?\s*\)", text) if not m.startswith("data:")]
            except Exception:
                pass
        return subs

    def download_all_assets(self):
        """Phase 2: download every collected asset (CSS/JS/images/fonts) in parallel,
        expanding CSS url(...) refs (fonts/icons) in further parallel rounds."""
        pending = sorted(self.asset_urls)
        seen = set()
        print(f"\n=== Phase 2: assets === unique assets collected from pages: {len(pending)}", flush=True)
        round_no = 0
        while pending:
            round_no += 1
            batch = [u for u in pending if normalize(u) not in seen]
            for u in batch:
                seen.add(normalize(u))
            if not batch:
                break
            print(f"Asset round {round_no}: downloading {len(batch)} files with {self.workers} workers "
                  f"(done so far: {len(seen)}) ...", flush=True)
            def _one(au):
                try:
                    return self.download_asset(au) or []
                except Exception as e:
                    print(f"  ! asset failed {au[:160]}: {e}", flush=True)
                    return []
            with ThreadPoolExecutor(max_workers=self.workers) as ex:
                results = list(ex.map(_one, batch))
            pending = []
            for subs in results:
                for s in subs:
                    if normalize(s) not in seen:
                        pending.append(s)
            # dedupe next round
            pending = list(dict.fromkeys(pending))
        print(f"Phase 2 done. Unique assets processed: {len(seen)}", flush=True)

    def log(self, url, status, local_path, size, ct):
        rel = ""
        if local_path:
            try:
                rel = os.path.relpath(local_path, self.out_dir)
            except ValueError:
                rel = local_path
        entry = {"url": url, "status": status, "file": rel, "bytes": size, "content_type": ct, "time": time.strftime("%Y-%m-%dT%H:%M:%S")}
        with self._lock:
            self.manifest.append(entry)

    def crawl(self, start_url):
        start_url = normalize(start_url)
        self.start_host = urlparse(start_url).netloc.lower()
        queue = deque()
        queue.append((start_url, 0))
        self.queued_pages.add(page_key(start_url))
        pages_done = 0

        while queue and pages_done < self.max_pages:
            url, depth = queue.popleft()
            url = normalize(url)
            key = page_key(url)
            if key in self.visited_pages:
                continue
            self.visited_pages.add(key)
            print(f"[{pages_done+1}/{self.max_pages}] depth={depth} {url}", flush=True)
            r = self.fetch(url)
            time.sleep(min(self.delay, 0.3))
            if r is None:
                self.log(url, 0, "", 0, "")
                continue
            ct = r.headers.get("Content-Type", "")
            final_url = normalize(r.url)
            self.visited_pages.add(page_key(final_url))
            is_html = "text/html" in ct or final_url.lower().endswith((".html", ".htm")) or r.text.lstrip()[:20].lower().find("<!doctype") >= 0 or r.text.lstrip()[:20].lower().find("<html") >= 0
            self.log(final_url, r.status_code, "", len(r.content), ct)
            if r.status_code >= 400:
                print(f"  -> HTTP {r.status_code} ({ct})")
                continue
            if not is_html:
                # treat as asset file
                local = self.save(final_url, r.content)
                self.manifest[-1]["file"] = os.path.relpath(local, self.out_dir)
                continue

            # Save RAW html exactly as served = View-Source equivalent
            local = self.save(final_url, r.content)
            self.manifest[-1]["file"] = os.path.relpath(local, self.out_dir)
            pages_done += 1

            soup = BeautifulSoup(r.text, "lxml")

            # --- collect assets on this page (downloaded later, phase 2) ---
            if self.download_assets:
                asset_urls = []
                for tag, attr in [("script", "src"), ("link", "href"), ("img", "src"), ("source", "src"), ("video", "src"), ("audio", "src"), ("embed", "src")]:
                    for el in soup.find_all(tag):
                        v = el.get(attr)
                        if v and not v.startswith(SKIP_SCHEMES):
                            asset_urls.append(urljoin(final_url, v))
                # srcset (note: naive comma-split breaks data: URIs -> skip any data: entry)
                for el in soup.find_all(srcset=True):
                    raw = el.get("srcset", "")
                    if "data:" in raw:
                        continue
                    for part in raw.split(","):
                        u = part.strip().split(" ")[0]
                        if u and not u.startswith(SKIP_SCHEMES):
                            asset_urls.append(urljoin(final_url, u))
                # inline style url(...)
                for el in soup.find_all(style=True):
                    for m in re.findall(r"url\(\s*['\"]?([^)'\"]+)['\"]?\s*\)", el.get("style", "")):
                        if not m.startswith("data:"):
                            asset_urls.append(urljoin(final_url, m))
                for au in asset_urls:
                    self.asset_urls.add(normalize(au))

            if depth >= self.max_depth:
                continue

            # --- collect page links (BFS, same host as start URL only) ---
            for a in soup.find_all("a", href=True):
                href = a["href"].strip()
                if not href or href == "#" or href.startswith(SKIP_SCHEMES):
                    continue
                full = normalize(urljoin(final_url, href))
                p = urlparse(full)
                if p.scheme not in ("http", "https"):
                    continue
                if p.netloc.lower() != self.start_host:
                    continue
                if re.search(r"\.(pdf|zip|exe|dmg|docx?|xlsx?|pptx?)$", p.path, re.I):
                    continue
                k = page_key(full)
                if k not in self.visited_pages and k not in self.queued_pages:
                    self.queued_pages.add(k)
                    queue.append((full, depth + 1))

        print(f"\n=== Phase 1 done: {pages_done} pages, {len(self.asset_urls)} unique assets collected ===", flush=True)
        if self.download_assets:
            self.download_all_assets()

        # write manifest + page list
        man_path = os.path.join(self.out_dir, "manifest.jsonl")
        with open(man_path, "w", encoding="utf-8") as f:
            for e in self.manifest:
                f.write(json.dumps(e, ensure_ascii=False) + "\n")
        pages_path = os.path.join(self.out_dir, "pages.txt")
        with open(pages_path, "w", encoding="utf-8") as f:
            for e in self.manifest:
                if e["file"] and e["file"].lower().endswith((".html", ".htm")):
                    f.write(e["url"] + "\n")
        total_bytes = sum(e["bytes"] for e in self.manifest)
        print(f"\nDone. Pages={pages_done} Assets tried={len(self.visited_assets)} "
              f"Manifest entries={len(self.manifest)} Total bytes={total_bytes/1024/1024:.2f} MB")
        print(f"Manifest: {man_path}")
        print(f"Page list: {pages_path}")
        return pages_done

def main():
    ap = argparse.ArgumentParser(description="Mirror fedex.com homepage + subpages (View-Source style)")
    ap.add_argument("--start-url", default="https://www.fedex.com/en-us/home.html")
    ap.add_argument("--output", default="fedex-mirror")
    ap.add_argument("--max-pages", type=int, default=200)
    ap.add_argument("--max-depth", type=int, default=3)
    ap.add_argument("--delay", type=float, default=0.8, help="seconds between page requests")
    ap.add_argument("--no-assets", action="store_true", help="only HTML pages, skip CSS/JS/images")
    ap.add_argument("--workers", type=int, default=8, help="parallel workers for asset phase")
    args = ap.parse_args()

    print(f"Start URL : {args.start_url}")
    print(f"Output    : {os.path.abspath(args.output)}")
    print(f"Max pages : {args.max_pages}  Max depth: {args.max_depth}  Delay: {args.delay}s  Assets: {not args.no_assets}  Workers: {args.workers}\n")

    dl = Downloader(args.output, args.max_pages, args.max_depth, args.delay, download_assets=not args.no_assets, workers=args.workers)
    dl.crawl(args.start_url)

if __name__ == "__main__":
    main()
