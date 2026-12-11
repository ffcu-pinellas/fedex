"""Audit: which www.fedex.com page links inside downloaded HTML were NOT downloaded,
especially login/signup/register/account pages. Also lists mirror host folders."""
import json, os, re, sys
from collections import Counter
from urllib.parse import urljoin, urlparse, urlunparse
from bs4 import BeautifulSoup

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from download_fedex import normalize, page_key, url_to_local_path

MIRROR = "fedex-mirror"
def lp(p): return "\\\\?\\" + os.path.abspath(p)

hosts = sorted(d for d in os.listdir(MIRROR) if os.path.isdir(os.path.join(MIRROR, d)))
print("Mirror host folders:", hosts)

entries = [json.loads(l) for l in open(os.path.join(MIRROR, "manifest.jsonl"), encoding="utf-8") if l.strip()]
downloaded_keys = {page_key(e["url"]) for e in entries}
downloaded_files = {e["file"] for e in entries if e.get("file")}

auth_re = re.compile(r"login|sign-?in|sign-?up|register|account|profile|join|auth", re.I)
missing_auth, missing_all = {}, Counter()
checked_links = 0
for root, _, names in os.walk(lp(MIRROR)):
    root_short = root[4:] if root.startswith("\\\\?\\") else root
    for n in names:
        if not n.lower().endswith((".html", ".htm")):
            continue
        fpath = os.path.join(root_short, n)
        rel = os.path.relpath(fpath, MIRROR).replace("\\", "/")
        # page url for resolving: from manifest reverse map, else reconstruct host/path
        # reconstruct: fedex-mirror/<host>/<path> -> https://<host>/<path> (index.html -> dir)
        parts = rel.split("/")
        host = parts[0]
        urlpath = "/" + "/".join(parts[1:])
        if urlpath.endswith("/index.html"):
            urlpath = urlpath[: -len("index.html")]
        page_url = f"https://{host}{urlpath}"
        try:
            soup = BeautifulSoup(open(lp(fpath), encoding="utf-8", errors="ignore").read(), "lxml")
        except Exception:
            continue
        for a in soup.find_all("a", href=True):
            href = a["href"].strip()
            if not href or href.startswith(("#", "mailto:", "tel:", "javascript:", "data:")):
                continue
            full = normalize(urljoin(page_url, href))
            p = urlparse(full)
            if p.netloc.lower() != "www.fedex.com":
                continue
            if re.search(r"\.(pdf|zip|png|jpe?g|gif|svg|ico|css|js|woff2?)$", p.path, re.I):
                continue
            checked_links += 1
            key = page_key(full)
            if key in downloaded_keys:
                continue
            # also consider downloaded if crawler-mapped local file exists
            local = url_to_local_path(MIRROR, full)
            if os.path.isfile(lp(local)):
                continue
            missing_all[full] = missing_all.get(full, 0) + 1
            if auth_re.search(p.path):
                missing_auth[full] = missing_auth.get(full, 0) + 1

print(f"\nChecked www.fedex.com page links: {checked_links}")
print(f"Unique NOT-downloaded page URLs: {len(missing_all)}")
print(f"\n=== AUTH/ACCOUNT-related not downloaded ({len(missing_auth)}) ===")
for u, c in sorted(missing_auth.items()):
    print(f"{c:4}x  {u}")
print(f"\n=== Top other not-downloaded (first 40 of {len(missing_all)}) ===")
for u, c in sorted(missing_all.items(), key=lambda kv: -kv[1])[:40]:
    if u not in missing_auth:
        print(f"{c:4}x  {u}")
with open("missing_pages.txt", "w", encoding="utf-8") as fh:
    for u in sorted(missing_all):
        fh.write(u + "\n")
print("\nFull missing list -> missing_pages.txt")
