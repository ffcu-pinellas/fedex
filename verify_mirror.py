"""Verify the FedEx mirror is complete (long-path safe).

1. Counts by extension + total size. 2. Every manifest file exists.
3. Every asset referenced by every downloaded page exists locally
   (<mirror>/<host>/<path> or <mirror>/www.fedex.com/<path> Apache fallback;
   query-string assets saved as <name>__q_<hash>.<ext> are also accepted).
4. CSS url(...) refs in downloaded CSS exist locally.
Usage: python verify_mirror.py [--mirror fedex-mirror] ; exit 0 = complete.
"""
import argparse, hashlib, json, os, re, sys
from urllib.parse import urljoin, urlparse, unquote

try:
    from bs4 import BeautifulSoup
except ImportError:
    sys.exit("pip install beautifulsoup4 lxml")

SKIP = ("mailto:", "tel:", "javascript:", "data:", "sms:", "blob:", "#")

def lp(p):
    """Windows long-path prefix so >260-char mirror paths work."""
    return "\\\\?\\" + os.path.abspath(p)

def isfile(p):
    try:
        return os.path.isfile(lp(p))
    except OSError:
        return False

def fsize(p):
    return os.path.getsize(lp(p))

def local_candidates(mirror, page_url, ref):
    u = urljoin(page_url, ref)
    p = urlparse(u)
    host = p.netloc.lower() or "www.fedex.com"
    path = (p.path or "").lstrip("/")
    if not path or path.endswith("/"):
        path += "index.html"
    else:
        base = path.rsplit("/", 1)[-1]
        if "." not in base and not re.search(r"\.(css|js|png|jpe?g|gif|svg|ico|woff2?|ttf|eot|xml|json|pdf|mp4|webm|webp|avif)$", base, re.I):
            path = path.rstrip("/") + "/index.html"
    cands = [os.path.join(mirror, host, *path.split("/")),
             os.path.join(mirror, "www.fedex.com", *path.split("/"))]
    # Localized HTML strips mirrored CDN hosts to root-relative paths like
    # /js/<optimizely-id>.js or /tags.js - Apache falls back to ANY mirrored
    # host folder, so verify must too (all host folders under the mirror).
    try:
        for h in os.listdir(mirror):
            if os.path.isdir(lp(os.path.join(mirror, h))):
                cands.append(os.path.join(mirror, h, *path.split("/")))
    except OSError:
        pass
    # Crawler saved %20 as a real space in filenames - try decoded variant too
    dpath = unquote(path)
    if dpath != path:
        cands += [os.path.join(mirror, host, *dpath.split("/")),
                  os.path.join(mirror, "www.fedex.com", *dpath.split("/"))]
    if p.query:  # crawler saved query assets as name__q_<md5[:8]>.ext
        h = hashlib.md5(p.query.encode()).hexdigest()[:8]
        for c in list(cands):
            root, ext = os.path.splitext(c)
            cands.append(f"{root}__q_{h}{ext or '.html'}")
    return cands

def exists_any(cands):
    return any(isfile(c) and fsize(c) > 0 for c in cands)

def main():
    try:
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    except Exception:
        pass
    ap = argparse.ArgumentParser()
    ap.add_argument("--mirror", default="fedex-mirror")
    a = ap.parse_args()
    mirror = a.mirror

    files = []
    for root, _, names in os.walk(lp(mirror)):
        for n in names:
            files.append(os.path.join(root, n).replace("\\\\?\\", "", 1) if os.path.isabs(root) else os.path.join(root, n))
    # os.walk on \\?\ returns \\?\ prefixed roots; strip prefix for display, keep lp() for access
    files = [f[4:] if f.startswith("\\\\?\\") else f for f in files]
    by_ext, total = {}, 0
    for f in files:
        ext = os.path.splitext(f)[1].lower() or "(none)"
        by_ext[ext] = by_ext.get(ext, 0) + 1
        try:
            total += fsize(f)
        except OSError:
            pass
    print(f"Mirror: {mirror}\nTotal files: {len(files)}  Size: {total/1024/1024:.2f} MB")
    for ext in sorted(by_ext, key=lambda e: -by_ext[e]):
        print(f"  {ext:10} {by_ext[ext]}")

    missing, entries = [], []
    man = os.path.join(mirror, "manifest.jsonl")
    if isfile(man):
        entries = [json.loads(l) for l in open(lp(man), encoding="utf-8") if l.strip()]
        print(f"\nManifest entries: {len(entries)}")
        for e in entries:
            if e.get("file"):
                p = os.path.join(mirror, e["file"])
                if not (isfile(p) and fsize(p) > 0):
                    missing.append(f"manifest file missing/empty: {e['file']} ({e['url']})")
    else:
        print("\nWARNING: manifest.jsonl missing")

    pages_txt = os.path.join(mirror, "pages.txt")
    if isfile(pages_txt):
        print(f"pages.txt entries: {len([l for l in open(lp(pages_txt), encoding='utf-8') if l.strip()])}")

    url_to_file = {e["url"]: e["file"] for e in entries if e.get("file") and e["file"].lower().endswith((".html", ".htm"))}
    checked = 0
    for url, rel in url_to_file.items():
        path = os.path.join(mirror, rel)
        if not isfile(path):
            continue
        soup = BeautifulSoup(open(lp(path), encoding="utf-8", errors="ignore").read(), "lxml")
        refs = []
        for tag, attr in [("script","src"),("link","href"),("img","src"),("source","src"),("video","src"),("audio","src"),("embed","src")]:
            refs += [el.get(attr) for el in soup.find_all(tag) if el.get(attr)]
        for el in soup.find_all(srcset=True):
            raw = el.get("srcset", "")
            if "data:" not in raw:
                refs += [part.strip().split(" ")[0] for part in raw.split(",") if part.strip()]
        for ref in refs:
            if not ref or ref.startswith(SKIP) or " " in ref or ref in ("false", "true", "null"):
                continue
            checked += 1
            if not exists_any(local_candidates(mirror, url, ref)):
                missing.append(f"missing asset for {url}: {ref}")

    css_checked = 0
    for f in files:
        if f.lower().endswith(".css") and isfile(f):
            rel = os.path.relpath(f, mirror).replace("\\", "/")
            base = "https://" + rel
            text = open(lp(f), encoding="utf-8", errors="ignore").read()
            for m in re.findall(r"url\(\s*['\"]?([^)'\"]+)['\"]?\s*\)", text):
                if m.startswith("data:") or " " in m or "\n" in m:
                    continue
                css_checked += 1
                if not exists_any(local_candidates(mirror, base, m)):
                    missing.append(f"missing CSS asset in {rel}: {m[:160]}")

    print(f"\nAsset refs checked from pages: {checked}; CSS url() refs checked: {css_checked}")
    # Dedupe missing preserving order
    missing = list(dict.fromkeys(missing))
    if missing:
        print(f"\nMISSING ({len(missing)}):")
        for m in missing[:60]:
            print("  -", m)
        if len(missing) > 60:
            print(f"  ... and {len(missing)-60} more (full list in verify_output.txt)")
        with open("verify_missing.txt", "w", encoding="utf-8") as fh:
            fh.write("\n".join(missing))
        sys.exit(1)
    print("\nOK: no missing files/assets found.")

if __name__ == "__main__":
    main()
