/* FedEx installable mobile website — service worker v3.
 *
 * Rules:
 *  - Only GET requests are handled; every POST/PUT/PATCH/DELETE (login, CSRF,
 *    draft autosave, payments, uploads) goes straight to the network and is
 *    never cached.
 *  - Navigation HTML is network-first. Only public tracking pages
 *    (/portal/track + results) are cached, so the last known shipment status
 *    can be shown offline; everything else falls back to /offline.
 *  - Auth/admin/account/API routes are never cached or intercepted.
 *  - Static same-origin assets use stale-while-revalidate.
 *  - Old fedex-* caches from earlier versions are removed on activate.
 */
'use strict';

const VERSION = 'v3';
const CACHE_PREFIX = 'fedex-';
const SHELL_CACHE = CACHE_PREFIX + 'shell-' + VERSION;
const TRACK_CACHE = CACHE_PREFIX + 'tracking-' + VERSION;
const OFFLINE_URL = '/offline';
const TRACK_PATH = '/portal/track';

const PRECACHE = [
  OFFLINE_URL,
  '/manifest.webmanifest',
  '/portal-assets/guest-shipping.css',
  '/portal-assets/guest-shipping.js',
  '/portal-assets/portal.css',
  '/portal-assets/pwa.js',
  '/portal-assets/fedex-logo.png',
  '/portal-assets/icons/icon-192.png',
  '/portal-assets/icons/icon-512.png',
  '/portal-assets/icons/icon-maskable-512.png',
  '/portal-assets/icons/apple-touch-icon.png'
];

// Never intercept or cache these: auth, admin/staff, private account areas,
// API/telegram endpoints, draft autosave and claim/support forms.
const NEVER_CACHE_PREFIXES = [
  '/api/',
  '/portal/api/',
  '/portal/login',
  '/portal/register',
  '/portal/logout',
  '/portal/security',
  '/portal/admin',
  '/portal/officer',
  '/portal/staff',
  '/admin',
  '/staff',
  '/portal/user',
  '/portal/account',
  '/portal/notifications',
  '/portal/documents',
  '/portal/tickets',
  '/portal/claims',
  '/portal/incoming',
  '/portal/addresses',
  '/portal/templates',
  '/portal/ship/draft',
  '/portal/support',
  '/portal/impersonate',
  '/cron',
  '/t/o/'
];

// Same-origin static asset areas safe to cache (stale-while-revalidate).
const STATIC_PREFIXES = [
  '/portal-assets/',
  '/shippingplus/',
  '/etc.clientlibs/',
  '/etc/clientlibs/',
  '/wtrk/',
  '/simplifiedhf/'
];

const STATIC_EXT = /\.(css|js|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|eot|json|webmanifest)$/i;

function isNeverCache(pathname) {
  return NEVER_CACHE_PREFIXES.some((prefix) => pathname === prefix || pathname.startsWith(prefix + '/') || pathname.startsWith(prefix));
}

function isStaticAsset(pathname) {
  return (pathname === '/manifest.webmanifest' || STATIC_PREFIXES.some((prefix) => pathname.startsWith(prefix)))
    && STATIC_EXT.test(pathname);
}

function isTrackingPath(pathname) {
  return pathname === TRACK_PATH || pathname.startsWith(TRACK_PATH + '/');
}

self.addEventListener('install', (event) => {
  event.waitUntil((async () => {
    const cache = await caches.open(SHELL_CACHE);
    // Cache each entry independently so one missing asset never blocks install.
    await Promise.all(PRECACHE.map(async (url) => {
      try {
        const response = await fetch(new Request(url, { cache: 'reload' }));
        if (response && response.ok) {
          await cache.put(url, response.clone());
        }
      } catch (error) {
        /* offline during install: keep the other entries */
      }
    }));
    await self.skipWaiting();
  })());
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.map((key) => {
      if (key.startsWith(CACHE_PREFIX) && key !== SHELL_CACHE && key !== TRACK_CACHE) {
        return caches.delete(key);
      }
      return Promise.resolve();
    }));
    await self.clients.claim();
  })());
});

self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

self.addEventListener('fetch', (event) => {
  const request = event.request;

  // Never touch non-GET requests: logins, CSRF-protected POSTs, payments,
  // draft autosave and uploads must always go straight to the server.
  if (request.method !== 'GET') {
    return;
  }

  let url;
  try {
    url = new URL(request.url);
  } catch (error) {
    return;
  }
  if (url.origin !== self.location.origin) {
    return;
  }
  if (isNeverCache(url.pathname)) {
    return;
  }

  const accept = request.headers.get('accept') || '';
  if (request.mode === 'navigate' || accept.includes('text/html')) {
    // Network-first for every non-private page; only tracking HTML is cached,
    // and any failed navigation falls back to the cached /offline page.
    event.respondWith(handleNavigation(request, url));
    return;
  }

  if (isStaticAsset(url.pathname)) {
    event.respondWith(staleWhileRevalidate(request));
  }
});

async function handleNavigation(request, url) {
  const tracking = isTrackingPath(url.pathname);
  try {
    const response = await fetch(request);
    if (response && response.ok) {
      if (tracking) {
        // Cache the last successful tracking landing / results page.
        try {
          const cache = await caches.open(TRACK_CACHE);
          await cache.put(request, response.clone());
          if (url.pathname === TRACK_PATH && !url.search) {
            await cache.put(TRACK_PATH, response.clone());
          }
        } catch (error) {
          /* cache quota errors must never break navigation */
        }
      }
      return response;
    }
    if (tracking && response) {
      return (await cachedTracking(request)) || response;
    }
    return response;
  } catch (error) {
    if (tracking) {
      const cached = await cachedTracking(request);
      if (cached) {
        return cached;
      }
    }
    const offline = await caches.match(OFFLINE_URL);
    if (offline) {
      return offline;
    }
    return new Response(
      '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>You’re offline</title></head><body style="font-family:system-ui,sans-serif;padding:2rem;color:#2f2f2f"><h1 style="color:#4d148c">You’re offline</h1><p>Reconnect to the internet and try again.</p></body></html>',
      { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
    );
  }
}

async function cachedTracking(request) {
  try {
    const cache = await caches.open(TRACK_CACHE);
    const exact = await cache.match(request);
    if (exact) {
      return exact;
    }
    // Fall back to the last cached tracking landing page.
    const landing = await cache.match(TRACK_PATH);
    if (landing) {
      return landing;
    }
    const shell = await caches.open(SHELL_CACHE);
    const shellLanding = await shell.match(TRACK_PATH);
    return shellLanding || undefined;
  } catch (error) {
    return undefined;
  }
}

async function staleWhileRevalidate(request) {
  const cache = await caches.open(SHELL_CACHE);
  const cached = await cache.match(request);
  const network = fetch(request)
    .then(async (response) => {
      if (response && response.ok && response.type === 'basic') {
        try {
          await cache.put(request, response.clone());
        } catch (error) {
          /* ignore cache write errors */
        }
      }
      return response;
    })
    .catch(() => cached);
  return cached || network;
}
