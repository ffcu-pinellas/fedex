"""Fetch meta og:image / twitter:image assets missed by the tag crawler,
and create redirect-alias stub pages for fetched URLs whose final
(requested -> redirected) local file is missing at the requested path."""
import os, re, sys
from concurrent.futures import ThreadPoolExecutor
from urllib.parse import urljoin, urlparse
from bs4 import BeautifulSoup

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from download_fedex import Downloader, normalize, url_to_local_path
from verify_mirror import local_candidates, isfile

MIRROR = "fedex-mirror"
def lp(p): return "\\\\?\\" + os.path.abspath(p)
def op(p):
    a = os.path.abspath(p)
    return ("\\\\?\\" + a) if len(a) > 240 else a

def main():
    try: sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    except Exception: pass
    dl = Downloader(MIRROR, 0, 0, 0, download_assets=True, workers=8)
    needed = {}
    for root, _, names in os.walk(lp(MIRROR)):
        root_s = root[4:] if root.startswith("\\\\?\\") else root
        for n in names:
            if not n.lower().endswith((".html", ".htm")):
                continue
            fpath = os.path.join(root_s, n)
            rel = os.path.relpath(fpath, MIRROR).replace("\\", "/")
            parts = rel.split("/")
            page_url = f"https://{parts[0]}/" + "/".join(parts[1:])
            try:
                soup = BeautifulSoup(open(op(fpath), encoding="utf-8", errors="ignore").read(), "lxml")
            except Exception:
                continue
            for meta in soup.find_all("meta"):
                key = (meta.get("property") or meta.get("name") or "").lower()
                if key in ("og:image", "og:image:url", "twitter:image", "twitter:image:src"):
                    c = meta.get("content", "").strip()
                    if not c or c.startswith("data:"):
                        continue
                    abs_url = normalize(urljoin(page_url, c))
                    # undo localize host-strip: root-relative og:image resolves against page host -> www fallback is checked too
                    if not any(isfile(x) for x in local_candidates(MIRROR, abs_url, abs_url)):
                        needed[abs_url] = needed.get(abs_url, 0) + 1
    print(f"Missing meta-image URLs: {len(needed)}")
    def one(u):
        r = dl.fetch(u, binary=True)
        if r is None: return (u, 0, 0)
        if r.status_code >= 400 or not r.content: return (u, r.status_code, 0)
        local = url_to_local_path(MIRROR, u)
        os.makedirs(op(os.path.dirname(local)), exist_ok=True)
        with open(op(local), "wb") as fh: fh.write(r.content)
        dl.log(normalize(r.url), r.status_code, local, len(r.content), r.headers.get("Content-Type", ""))
        return (u, r.status_code, len(r.content))
    results = []
    if needed:
        with ThreadPoolExecutor(max_workers=8) as ex:
            results = list(ex.map(one, sorted(needed)))
    ok = [r for r in results if 200 <= r[1] < 300 and r[2] > 0]
    print(f"Meta images fetched OK: {len(ok)}  failed: {len(results)-len(ok)}")
    for u, s, n in results:
        if s >= 400 or n == 0: print(f"  HTTP {s} {u}")
    if dl.manifest:
        with open(os.path.join(MIRROR, "manifest.jsonl"), "a", encoding="utf-8") as fh:
            import json
            for e in dl.manifest: fh.write(json.dumps(e, ensure_ascii=False) + "\n")

    # --- alias stubs from fetch_pages_output2 (Tee UTF-16) + crawl2.log ---
    stubbed = 0
    for logname in ("fetch_pages_output2.txt",):
        raw = open(logname, "rb").read()
        text = raw.decode("utf-16", errors="ignore") if b"\x00" in raw[:4000] else raw.decode("utf-8", errors="ignore")
        pairs = re.findall(r"\[\d+/\d+\] (\S+)\s*\n\s*-> HTTP \d+ final=(\S+) file=(\S+)", text)
        for req, final, _file in pairs:
            req_local = url_to_local_path(MIRROR, normalize(req))
            if isfile(req_local):
                continue
            fp = urlparse(final)
            target = fp.path or "/"
            if fp.netloc.lower() != "www.fedex.com":
                target = f"/{fp.netloc.lower()}{fp.path}"  # explicit host-folder path, served by rule 3
            stub = (f'<!DOCTYPE html><html><head><meta charset="utf-8">'
                    f'<meta http-equiv="refresh" content="0;url={target}">'
                    f'<title>Redirecting…</title></head><body>'
                    f'<p>This page moved to <a href="{target}">{target}</a>.</p></body></html>\n')
            # write via the requested path's directory, long-path safe, temp+replace
            d = os.path.dirname(req_local)
            try:
                os.makedirs(op(d), exist_ok=True)
                tmp = req_local + ".stub-tmp"
                with open(op(tmp), "w", encoding="utf-8") as fh: fh.write(stub)
                os.replace(op(tmp), op(req_local))
                stubbed += 1
                print(f"stub {req} -> {target}")
            except OSError as e:
                print(f"stub FAIL {req}: {e}")
    print(f"Alias stubs created: {stubbed}")

if __name__ == "__main__":
    main()
