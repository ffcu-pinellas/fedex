"""Retry-download assets flagged by verify_mirror.py (verify_missing.txt).

Resolves each missing ref to an absolute URL, fetches it with the same
URL->local-path mapping as download_fedex.py (long-path safe), and prints
status per URL. Refs that are junk (contain spaces/quotes, JS string
fragments, fragment-only) or return HTTP >=400 upstream are reported, not hidden.
"""
import os, re, sys, threading
from concurrent.futures import ThreadPoolExecutor
from urllib.parse import urljoin, urlparse, urlunparse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from download_fedex import Downloader, normalize, url_to_local_path  # noqa

MIRROR = "fedex-mirror"
dl = Downloader(MIRROR, 0, 0, 0, download_assets=True, workers=8)

def lp(p):
    return "\\\\?\\" + os.path.abspath(p)

def save_long(url, data):
    local = url_to_local_path(MIRROR, url)
    os.makedirs(lp(os.path.dirname(local)), exist_ok=True)
    with open(lp(local), "wb") as f:
        f.write(data)
    return local

def resolve(line):
    # "missing asset for PAGE: REF" / "missing CSS asset in CSS: REF"
    m = re.match(r"missing (?:asset for|CSS asset in) (.+?): (.+)$", line)
    if not m:
        return None
    base, ref = m.group(1).strip(), m.group(2).strip()
    if " " in ref or "%22" in ref or "'" in ref or ref.startswith("#"):
        return None
    if base.startswith("http"):
        abs_url = urljoin(base, ref)
    else:  # css rel path like www.fedex.com/etc.../x.css
        abs_url = urljoin("https://" + base, ref)
    p = urlparse(abs_url)
    # strip fragment (?#iefix, #svg) - file is the pre-fragment URL
    abs_url = urlunparse((p.scheme, p.netloc, p.path, p.params, p.query, ""))
    if " " in abs_url:
        return None
    return normalize(abs_url)

def main():
    try:
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    except Exception:
        pass
    lines = [l.strip() for l in open("verify_missing.txt", encoding="utf-8") if l.strip()]
    urls = sorted({u for u in (resolve(l) for l in lines) if u})
    print(f"verify_missing lines={len(lines)} resolvable-unique-urls={len(urls)}")
    results = []
    def one(u):
        # skip if already present under crawler mapping
        local = url_to_local_path(MIRROR, u)
        if os.path.isfile(lp(local)) and os.path.getsize(lp(local)) > 0:
            return (u, 200, os.path.getsize(lp(local)), "already-present")
        r = dl.fetch(u, binary=True)
        if r is None:
            return (u, 0, 0, "")
        if r.status_code >= 400 or not r.content:
            return (u, r.status_code, 0, r.headers.get("Content-Type", ""))
        save_long(u, r.content)
        return (u, r.status_code, len(r.content), r.headers.get("Content-Type", ""))

    with ThreadPoolExecutor(max_workers=8) as ex:
        results = list(ex.map(one, urls))
    ok = [r for r in results if 200 <= r[1] < 300 and r[2] > 0]
    bad = [r for r in results if r not in ok]
    print(f"\nOK ({len(ok)}):")
    for u, s, n, ct in ok:
        print(f"  {s} {n:>8}B {u}")
    print(f"\nFAILED/UPSTREAM ({len(bad)}):")
    for u, s, n, ct in bad:
        print(f"  HTTP {s} {u} {ct}")
    with open("verify_missing_retry.txt", "w", encoding="utf-8") as fh:
        for u, s, n, ct in bad:
            fh.write(f"HTTP {s} {u}\n")

if __name__ == "__main__":
    main()
