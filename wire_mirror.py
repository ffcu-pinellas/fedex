"""Wire mirrored pages to our own portal backend (idempotent).

- Tracking forms (input name=trackingNumber): action=/portal/track method=get
  (native no-JS path; fedex-bridge.js intercepts for instant navigation).
- Locations form (#HomepageLocationsApp): action=/portal/locations method=get, input name=q.
- Account/login/shop links repointed to real portal routes.
- Injects /portal-assets/fedex-bridge.js (tracking/rate/locations/support-bot bridge)
  before </body> on every .html page that does not already include it.
Safe to re-run.
"""
import os, re, sys

MIRROR = "fedex-mirror"
BRIDGE = '<script src="/portal-assets/fedex-bridge.js" defer></script>'

HREF_MAP = [
    (re.compile(r'href="(/secure-login[^"]*)"'), 'href="/portal/login"'),
    (re.compile(r'href="([^"]*open-account\.html[^"]*)"'), 'href="/portal/register"'),
    (re.compile(r'href="([^"]*ship-manager/login\.html[^"]*)"'), 'href="/portal/ship"'),
    (re.compile(r'href="([^"]*/online/rating\.html[^"]*)"'), 'href="/portal/ship"'),
    (re.compile(r'href="([^"]*drop-off-package\.html[^"]*)"'), 'href="/portal/locations"'),
    (re.compile(r'href="/profile-overview"'), 'href="/portal/user/dashboard"'),
    (re.compile(r'href="/apps/shipadmin/?"'), 'href="/portal/admin"'),
]

TRACK_FORM_RE = re.compile(r'<form\b[^>]*>(?=[^<]*<input[^>]*name="trackingNumber")', re.I | re.S)


def fix_form_action_method(tag):
    tag = re.sub(r'\bmethod="[^"]*"', 'method="get"', tag, count=1, flags=re.I)
    if re.search(r'\baction="[^"]*"', tag, re.I):
        tag = re.sub(r'\baction="[^"]*"', 'action="/portal/track"', tag, count=1, flags=re.I)
    else:
        tag = tag.replace('<form', '<form action="/portal/track"', 1)
    if not re.search(r'\bmethod=', tag, re.I):
        tag = tag.replace('<form', '<form method="get"', 1)
    return tag


def lp(p):
    return "\\\\?\\" + os.path.abspath(p)


def main():
    changed_files = injected = hrefs = forms = 0
    failures = []
    for root, _, names in os.walk(lp(MIRROR)):
        root_s = root[4:] if root.startswith("\\\\?\\") else root
        for n in names:
            if not n.lower().endswith((".html", ".htm")):
                continue
            fpath = os.path.join(root_s, n)
            rel = os.path.relpath(fpath, MIRROR).replace("\\", "/")
            if rel.startswith("portal-assets/"):
                continue
            try:
                with open(fpath, encoding="utf-8", errors="ignore") as fh:
                    text = fh.read()
            except OSError as e:
                failures.append((rel, str(e)))
                continue
            orig = text
            for rx, rep in HREF_MAP:
                text, cnt = rx.subn(rep, text)
                hrefs += cnt
            def _fix(m):
                nonlocal_t = [0]
                return fix_form_action_method(m.group(0))
            new_text, cnt = TRACK_FORM_RE.subn(lambda m: fix_form_action_method(m.group(0)), text)
            forms += cnt
            text = new_text
            loc = re.search(r'<form\b[^>]*id="HomepageLocationsApp"[^>]*>', text, re.I)
            if loc:
                tag = loc.group(0)
                ntag = re.sub(r'\bmethod="[^"]*"', 'method="get"', tag, flags=re.I)
                ntag = re.sub(r'\baction="[^"]*"', 'action="/portal/locations"', ntag, flags=re.I)
                if ntag != tag:
                    text = text[:loc.start()] + ntag + text[loc.end():]
                    forms += 1
                inp = re.search(r'<input\b[^>]*id="HomepageLocationsAppInput"[^>]*>', text, re.I)
                if inp and not re.search(r'\bname=', inp.group(0), re.I):
                    ntag2 = inp.group(0).replace('<input', '<input name="q"', 1)
                    text = text[:inp.start()] + ntag2 + text[inp.end():]
            if "fedex-bridge.js" not in text:
                if "</body>" in text.lower():
                    idx = text.lower().rindex("</body>")
                    text = text[:idx] + BRIDGE + text[idx:]
                    injected += 1
                else:
                    text += BRIDGE
                    injected += 1
            if text != orig:
                changed_files += 1
                try:
                    a = os.path.abspath(fpath)
                    wp = ("\\\\?\\" + a) if len(a) > 240 else fpath
                    with open(wp, "w", encoding="utf-8") as fh:
                        fh.write(text)
                except OSError as e:
                    failures.append((rel, str(e)))
    print(f"Files changed: {changed_files}")
    print(f"Hrefs repointed: {hrefs}")
    print(f"Forms wired: {forms}")
    print(f"Bridge injected: {injected}")
    print(f"Failures: {len(failures)}")
    for rel, err in failures[:20]:
        print(f"  FAIL {rel}: {err}")


if __name__ == "__main__":
    main()
