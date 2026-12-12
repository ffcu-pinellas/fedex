var CACHE = 'fedex-portal-v1';
var CORE = ['/portal/track', '/portal-assets/portal.css', '/portal-assets/fedex-logo.png'];
self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll(CORE).catch(function () {}); }));
  self.skipWaiting();
});
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
  }));
  self.clients.claim();
});
self.addEventListener('fetch', function (e) {
  var url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== self.location.origin) return;
  if (url.pathname.indexOf('/portal/') === 0 && url.pathname.indexOf('/portal-assets/') !== 0) return; // never cache pages/APIs
  e.respondWith(
    caches.match(e.request).then(function (hit) {
      var network = fetch(e.request).then(function (res) {
        if (res.ok && url.pathname.indexOf('/portal-assets/') === 0) {
          var copy = res.clone();
          caches.open(CACHE).then(function (c) { c.put(e.request, copy); });
        }
        return res;
      }).catch(function () { return hit; });
      return hit || network;
    })
  );
});
