"""Localize the FedEx mirror so nothing routes to fedex.com (or mirrored CDNs).

Pass 1 (text, .html/.htm/.js/.css/.json/.xml/.rss/.webmanifest):
  strip scheme+host from absolute URLs of *.fedex.com and mirrored static
  CDN hosts -> root-relative local paths (e.g. https://www.fedex.com/en-us/x.html -> /en-us/x.html,
  https://cdn.optimizely.com/js/a.js -> /js/a.js). Protocol-relative //host/... likewise.
  Left external on purpose (services, not pages): maps.googleapis.com, survey.*.confirmit.com, www.kaltura.com.
Pass 2 (regex attrs in .html/.htm): <a href> pointing at a path with no local file
  (docroot, any mirrored host folder, %20-decoded, __q-hash variants checked) -> "/"
  (homepage, which Apache serves internally at / - no broken 404, no exit to fedex.com).
  <form action> with no local target -> "#".
Manifest/pages.txt/logs are provenance records of original URLs and are NOT rewritten.
Idempotent: safe to re-run.
"""
import os, re, sys
from urllib.parse import urljoin, urlparse, unquote

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from verify_mirror import local_candidates, isfile

MIRROR = "fedex-mirror"
HOSTS = [
    r"(?:[A-Za-z0-9-]+\.)*fedex\.com",
    r"fedex-static\.brightspotgocdn\.com",
    r"fedex-dims\.brightspotgocdn\.com",
    r"cdn\.optimizely\.com",
    r"code\.jquery\.com",
    r"cdn\.appdynamics\.com",
    r"cdn\.bfldr\.com",
    r"frame\.bfldr\.com",
    r"js\.datadome\.co",
]
HOST_RE = "(?:" + "|".join(HOSTS) + ")"
SCHEME_RE = re.compile(r"https?://" + HOST_RE + r"(?![A-Za-z0-9.-])")
PROTO_RE = re.compile(r"(?<![A-Za-z0-9_:/.-])//" + HOST_RE + r"(?=/|[\s\"'<>\)\]]|$)(?![A-Za-z0-9.-])")
TEXT_EXTS = {".html", ".htm", ".js", ".css", ".json", ".xml", ".rss", ".webmanifest"}
ATTR_RE = re.compile(r"\b(href|action)(\s*=\s*)([\"'])(.*?)\3", re.I | re.S)

def lp(p):
    return "\\\\?\\" + os.path.abspath(p)

def op(p):
    # plain path normally; \\?\ long-path prefix only when needed (write-safe)
    a = os.path.abspath(p)
    return ("\\\\?\\" + a) if len(a) > 240 else a

def page_url_for(rel):
    parts = rel.split("/")
    host, rest = parts[0], "/".join(parts[1:])
    if rest.endswith("/index.html"):
        rest = rest[: -len("index.html")]
    return f"https://{host}/{rest}"

def local_exists(page_url, ref):
    if ref in ("", "#") or ref.startswith(("mailto:", "tel:", "javascript:", "data:")):
        return True
    # Laravel portal routes are served by the app, not mirror files — never remap them
    ref_path = ref.split("?", 1)[0].split("#", 1)[0]
    if ref_path.startswith(("/portal/", "/secure-login", "/register", "/admin", "/staff", "/fedextrack", "/wtrk", "/forgot-login-password", "/portal-assets/")) or ref_path in ("/portal", "/admin", "/staff"):
        return True
    joined = urljoin(page_url, ref)
    p = urlparse(joined)
    if p.path in ("", "/"):
        return True
    return any(isfile(c) for c in local_candidates(MIRROR, joined, ref))

def main():
    try: sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    except Exception: pass
    files_changed = total_strips = dead_links = dead_forms = 0
    failures = []
    for root, _, names in os.walk(lp(MIRROR)):
        root_s = root[4:] if root.startswith("\\\\?\\") else root
        for n in names:
            ext = os.path.splitext(n)[1].lower()
            if ext not in TEXT_EXTS:
                continue
            fpath = os.path.join(root_s, n)
            rel = os.path.relpath(fpath, MIRROR).replace("\\", "/")
            try:
                with open(op(fpath), encoding="utf-8", errors="ignore") as _fh:
                    text = _fh.read()
            except OSError as e:
                failures.append((rel, f"read: {e}")); continue
            orig = text
            text, c1 = SCHEME_RE.subn("", text)
            text, c2 = PROTO_RE.subn("", text)
            total_strips += c1 + c2
            if ext in (".html", ".htm"):
                page_url = page_url_for(rel)
                def repl(m):
                    nonlocal dead_links, dead_forms
                    attr, eq, q, val = m.group(1), m.group(2), m.group(3), m.group(4)
                    if attr.lower() == "href":
                        if val.startswith(("http://", "https://", "//")):
                            return m.group(0)  # external non-mirrored host: keep
                        if not local_exists(page_url, val):
                            dead_links += 1
                            return f"{attr}{eq}{q}/{q}"
                    elif attr.lower() == "action":
                        if val and not val.startswith(("http://", "https://", "//")) and not local_exists(page_url, val):
                            dead_forms += 1
                            return f"{attr}{eq}{q}#{q}"
                    return m.group(0)
                text = ATTR_RE.sub(repl, text)
            if text != orig:
                try:
                    tmp = fpath + ".localize-tmp"
                    with open(op(tmp), "w", encoding="utf-8") as fh:
                        fh.write(text)
                    os.replace(op(tmp), op(fpath))
                    files_changed += 1
                except OSError as e:
                    failures.append((rel, f"write: {e}"))
    print(f"Files changed: {files_changed}")
    print(f"Host references stripped: {total_strips}")
    print(f"Dead <a href> remapped to /: {dead_links}")
    print(f"Dead <form action> remapped to #: {dead_forms}")
    print(f"Failures: {len(failures)}")
    for rel, err in failures[:30]:
        print(f"  FAIL {rel}: {err}")

if __name__ == "__main__":
    main()
