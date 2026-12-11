"""Targeted fetch of pages discovered by audit_links.py but not downloaded:
all auth/account-related URLs (39) + most-linked missing en-us/app entry pages.
Saves pages with the crawler's URL->path mapping, downloads their assets
(existing assets are skipped), and appends to manifest.jsonl + pages.txt.
"""
import json, os, re, sys, time
from urllib.parse import urljoin, urlparse
from bs4 import BeautifulSoup

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from download_fedex import Downloader, normalize, url_to_local_path

MIRROR = "fedex-mirror"
SKIP = ("mailto:", "tel:", "javascript:", "data:", "sms:", "blob:")

# Most-linked missing en-us / app entry pages from audit_output.txt (excluding
# .do session variants whose redirect finals are already downloaded, es-us dupes handled by auth filter)
PRIORITY = [
    "https://www.fedex.com/fedextracking/",
    "https://www.fedex.com/swab/AddressMain.do?locale=en_US",
    "https://www.fedex.com/en-us/blog.html",
    "https://www.fedex.com/lite/lite-ship.html",
    "https://www.fedex.com/en-us/customer-support/faqs/receiving.html",
    "https://www.fedex.com/en-us/customer-support/faqs/business/freight-shipping.html",
    "https://www.fedex.com/ltl-rates/?locale=en_us",
    "https://www.fedex.com/cgi-bin/ship_it/interNetShip?origincountry=us&locallang=us&urlparams=us",
    "https://www.fedex.com/en-us/customer-support/faqs/shipping.html",
    "https://www.fedex.com/en-us/industry-solutions.html",
    "https://www.fedex.com/preferences/",
    "https://www.fedex.com/en-us/shipping/express.html",
    "https://www.fedex.com/en-us/shipping/store/shipping-services.html",
    "https://www.fedex.com/ratefinder/home?cc=US&language=en&locId=express",
    "https://www.fedex.com/apps/printonline/",
    "https://www.fedex.com/en-us/shipping/international-economy.html",
    "https://www.fedex.com/en-us/shipping/freight-services/freight-1-3-business-day.html",
    "https://www.fedex.com/en-us/service-guide/dangerous-goods/how-to-ship.html",
    "https://www.fedex.com/en-us/shipping/packing/how-to-pack.html",
    "https://www.fedex.com/shippingplus/es-us/guest",
    "https://www.fedex.com/es-us/customer-support.html",
    "https://www.fedex.com/en-us/printing.html",
    "https://www.fedex.com/es-us/printing.html",
]

def main():
    try:
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    except Exception:
        pass
    auth_re = re.compile(r"login|sign-?in|sign-?up|register|account|profile|join|auth", re.I)
    missing = [l.strip() for l in open("missing_pages.txt", encoding="utf-8") if l.strip()]
    auth = [u for u in missing if auth_re.search(urlparse(u).path)]
    targets = list(dict.fromkeys(auth + PRIORITY))
    print(f"Auth targets: {len(auth)}  Priority targets: {len(PRIORITY)}  Total unique: {len(targets)}", flush=True)

    dl = Downloader(MIRROR, 0, 0, 0.3, download_assets=True, workers=8)
    saved = 0
    for i, url in enumerate(targets, 1):
        url = normalize(url)
        print(f"[{i}/{len(targets)}] {url}", flush=True)
        r = dl.fetch(url)
        time.sleep(0.3)
        if r is None:
            print("  -> fetch failed", flush=True); continue
        final = normalize(r.url)
        ct = r.headers.get("Content-Type", "")
        is_html = "text/html" in ct or r.text.lstrip()[:20].lower().find("<!doctype") >= 0
        local = dl.save(final, r.content)
        dl.log(final, r.status_code, local, len(r.content), ct)
        print(f"  -> HTTP {r.status_code} final={final} file={os.path.relpath(local, MIRROR)} bytes={len(r.content)}", flush=True)
        if r.status_code >= 400 or not is_html:
            continue
        saved += 1
        soup = BeautifulSoup(r.text, "lxml")
        for tag, attr in [("script", "src"), ("link", "href"), ("img", "src"), ("source", "src"), ("video", "src"), ("audio", "src"), ("embed", "src")]:
            for el in soup.find_all(tag):
                v = el.get(attr)
                if v and not v.startswith(SKIP) and v != "false":
                    dl.asset_urls.add(normalize(urljoin(final, v)))
        for el in soup.find_all(srcset=True):
            raw = el.get("srcset", "")
            if "data:" in raw: continue
            for part in raw.split(","):
                u = part.strip().split(" ")[0]
                if u and not u.startswith(SKIP):
                    dl.asset_urls.add(normalize(urljoin(final, u)))

    print(f"\nPages saved (HTTP<400 html): {saved}  Unique assets collected: {len(dl.asset_urls)}", flush=True)
    dl.download_all_assets()

    with open(os.path.join(MIRROR, "manifest.jsonl"), "a", encoding="utf-8") as fh:
        for e in dl.manifest:
            fh.write(json.dumps(e, ensure_ascii=False) + "\n")
    with open(os.path.join(MIRROR, "pages.txt"), "a", encoding="utf-8") as fh:
        for e in dl.manifest:
            if e.get("file") and e["file"].lower().endswith((".html", ".htm")) and e["status"] < 400:
                fh.write(e["url"] + "\n")
    print(f"Appended {len(dl.manifest)} entries to manifest.jsonl", flush=True)

if __name__ == "__main__":
    main()
