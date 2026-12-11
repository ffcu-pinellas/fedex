"""Tiny static server for LOCAL preview of the FedEx mirror (stdlib only).

NOTE: Render deployment is DOCKER (Laravel/PHP portal - see Dockerfile,
render.yaml, PORTAL_PLAN.md), not this script. This file is only a local
preview helper:  python server.py -> http://localhost:8000/www.fedex.com/en-us/home.html
"""
import http.server
import os
import socketserver

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "fedex-mirror")
PORT = int(os.environ.get("PORT", "8000"))

class Handler(http.server.SimpleHTTPRequestHandler):
    def __init__(self, *args, **kwargs):
        super().__init__(*args, directory=ROOT, **kwargs)

    def end_headers(self):
        # Mirrored HTML references itself under /www.fedex.com/... ; let / redirect there
        super().end_headers()

class Server(socketserver.ThreadingMixIn, http.server.HTTPServer):
    daemon_threads = True

if __name__ == "__main__":
    os.makedirs(ROOT, exist_ok=True)
    with Server(("", PORT), Handler) as httpd:
        print(f"Serving {ROOT} on port {PORT}")
        print(f"Homepage: http://localhost:{PORT}/www.fedex.com/en-us/home.html")
        httpd.serve_forever()
