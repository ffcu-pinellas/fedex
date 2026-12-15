/* FedEx installable mobile website (C8) — vanilla ES5, no dependencies.
 *
 *  - registers /sw.js (offline shell + last-known tracking status)
 *  - beforeinstallprompt → captured; triggered by the guest-header button
 *    and by the scraped FedEx smart banner's VIEW button (UI unchanged)
 *  - online/offline banner
 *  - remembers the last tracking number/status from /portal/track in
 *    localStorage so /offline can say "Last known status: …" when offline
 *
 * No fake push: delivery alerts are sent by email/SMS (tracking notifications).
 * The installed app adds fast launch + offline access only.
 */
(function () {
  'use strict';

  var I18N = {};
  try {
    var i18nEl = document.getElementById('pwa-i18n');
    if (i18nEl) { I18N = JSON.parse(i18nEl.textContent || '{}') || {}; }
  } catch (e) { I18N = {}; }
  function t(key, fallback) { return I18N[key] || fallback; }

  var LAST_KEY = 'fedex:lastTracking';
  var DISMISS_KEY = 'fedex:pwa-install-dismissed';
  var DISMISS_DAYS = 14;
  var deferredPrompt = null;
  var connBanner = null;
  var onlineToastTimer = null;

  function safeGet(key) {
    try { return window.localStorage.getItem(key); } catch (e) { return null; }
  }
  function safeSet(key, value) {
    try { window.localStorage.setItem(key, value); } catch (e) { /* private mode / quota */ }
  }

  function isStandalone() {
    try {
      return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
    } catch (e) { return false; }
  }

  function dismissedRecently() {
    var raw = safeGet(DISMISS_KEY);
    if (!raw) { return false; }
    var at = parseInt(raw, 10);
    if (isNaN(at)) { return false; }
    return (Date.now() - at) < (DISMISS_DAYS * 24 * 60 * 60 * 1000);
  }

  /* ---------------------------------------------------------------- styles */
  function injectStyles() {
    if (document.getElementById('pwa-runtime-style')) { return; }
    var style = document.createElement('style');
    style.id = 'pwa-runtime-style';
    style.textContent = [
      '.pwa-header-install{display:inline-flex;align-items:center;justify-content:center;min-height:36px;padding:0 10px;margin-inline-end:6px;border:1px solid rgba(255,255,255,.72);border-radius:4px;background:transparent;color:#fff;font:inherit;font-size:12px;font-weight:700;letter-spacing:.02em;cursor:pointer;white-space:nowrap}',
      '.pwa-header-install:hover,.pwa-header-install:focus-visible{background:rgba(255,255,255,.16);color:#fff}',
      '.pwa-conn{position:fixed;top:0;left:0;right:0;z-index:2147483001;padding:8px 14px calc(8px + env(safe-area-inset-top,0px));text-align:center;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;font-size:13px;font-weight:600;line-height:1.35;color:#fff;background:#4d148c;box-shadow:0 2px 12px rgba(0,0,0,.22)}',
      '.pwa-conn[hidden]{display:none}',
      '.pwa-conn--online{background:#00674f}',
      '.pwa-conn button{margin-inline-start:10px;border:1px solid rgba(255,255,255,.75);background:transparent;color:#fff;border-radius:4px;font:inherit;font-size:12px;font-weight:700;padding:3px 9px;cursor:pointer}'
    ].join('');
    document.head.appendChild(style);
  }

  /* ------------------------------------------------------- service worker */
  function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) { return; }
    try {
      navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () { /* http or blocked */ });
    } catch (e) { /* ignore */ }
  }

  /* ------------------------------------------------------ connectivity UI */
  function ensureConnBanner() {
    if (connBanner) { return connBanner; }
    injectStyles();
    connBanner = document.createElement('div');
    connBanner.id = 'pwa-conn-banner';
    connBanner.className = 'pwa-conn';
    connBanner.setAttribute('role', 'status');
    connBanner.setAttribute('aria-live', 'polite');
    connBanner.hidden = true;
    document.body.appendChild(connBanner);
    return connBanner;
  }

  function updateConnectivity(showOnlineToast) {
    var banner = ensureConnBanner();
    clearTimeout(onlineToastTimer);
    if (navigator.onLine) {
      if (showOnlineToast) {
        banner.textContent = t('online', 'You\u2019re back online.');
        banner.classList.add('pwa-conn--online');
        banner.hidden = false;
        onlineToastTimer = setTimeout(function () { banner.hidden = true; }, 3200);
      } else {
        banner.hidden = true;
      }
      return;
    }
    banner.className = 'pwa-conn';
    banner.textContent = '';
    banner.appendChild(document.createTextNode(t('offline_banner', 'You\u2019re offline \u2014 showing saved information where available.')));
    var retry = document.createElement('button');
    retry.type = 'button';
    retry.textContent = t('offline_retry', 'Try again');
    retry.addEventListener('click', function () { window.location.reload(); });
    banner.appendChild(retry);
    banner.hidden = false;
  }

  /* ----------------------------------------------------- tracking snapshot */
  function readLastTracking() {
    var raw = safeGet(LAST_KEY);
    if (!raw) { return null; }
    try {
      var parsed = JSON.parse(raw);
      return parsed && typeof parsed === 'object' ? parsed : null;
    } catch (e) { return null; }
  }

  function cleanText(value) {
    return String(value || '').replace(/\s+/g, ' ').trim();
  }

  function captureTracking() {
    var path = window.location.pathname || '';
    if (path !== '/portal/track' && path.indexOf('/portal/track/') !== 0) { return; }

    var params = new URLSearchParams(window.location.search || '');
    var number = cleanText(params.get('number') || params.get('trackingNumber') || '');
    if (!number) {
      var numEl = document.querySelector('.trk-titlebar strong, [data-tracking-number], .tracking-number');
      if (numEl) { number = cleanText(numEl.textContent); }
    }
    if (!number && path.indexOf('/portal/track/') === 0) {
      number = cleanText(decodeURIComponent(path.substring('/portal/track/'.length)));
    }

    // Prefer the FedEx results markup: status eyebrow + .deliveryDateText + subline.
    var status = '';
    var headlineEl = document.querySelector('.deliveryDateText');
    var eyebrowEl = document.querySelector('.phase3-view__heading-text .fdx-c-eyebrow');
    var subEl = document.querySelector('.deliveryDateTextBetween');
    var alertEl = document.querySelector('.trk-status-alert .fdx-c-message__title');
    if (headlineEl) {
      status = cleanText(headlineEl.textContent);
      if (subEl && cleanText(subEl.textContent)) { status += ' \u2014 ' + cleanText(subEl.textContent); }
      if (eyebrowEl && cleanText(eyebrowEl.textContent) && status.toUpperCase().indexOf(cleanText(eyebrowEl.textContent).toUpperCase()) === -1) {
        status = cleanText(eyebrowEl.textContent) + ': ' + status;
      }
    } else if (alertEl) {
      status = cleanText(alertEl.textContent);
    } else {
      var heading = document.querySelector('[data-tracking-status], .trk-result h1, .trk-result h2');
      if (heading) { status = cleanText(heading.textContent); }
    }

    if (!number && !status) { return; }
    var previous = readLastTracking() || {};
    var next = {
      number: number || previous.number || '',
      status: status || previous.status || '',
      updatedAt: new Date().toISOString()
    };
    safeSet(LAST_KEY, JSON.stringify(next));
    hydrateOffline();
  }

  function watchTracking() {
    if ((window.location.pathname || '').indexOf('/portal/track') !== 0) { return; }
    captureTracking();
    setTimeout(captureTracking, 900);
    setTimeout(captureTracking, 2400);
    if (typeof MutationObserver === 'function') {
      var timer = null;
      try {
        var target = document.getElementById('main') || document.querySelector('.trk-result') || document.body;
        if (target) {
          var observer = new MutationObserver(function () {
            clearTimeout(timer);
            timer = setTimeout(captureTracking, 500);
          });
          observer.observe(target, { childList: true, subtree: true, characterData: true });
        }
      } catch (e) { /* ignore */ }
    }
    window.addEventListener('pageshow', function () { setTimeout(captureTracking, 200); });
  }

  /* ----------------------------------------------------------- offline page */
  function timeLabel(iso) {
    if (!iso) { return ''; }
    try {
      var d = new Date(iso);
      if (isNaN(d.getTime())) { return ''; }
      return d.toLocaleString([], { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
    } catch (e) { return ''; }
  }

  function hydrateOffline() {
    var saved = document.querySelector('[data-offline-saved]');
    var empty = document.querySelector('[data-offline-empty]');
    if (!saved && !empty && !document.querySelector('[data-offline-status]')) { return; }
    var last = readLastTracking();
    var hasData = !!(last && (last.status || last.number));
    if (saved) { saved.hidden = !hasData; }
    if (empty) { empty.hidden = hasData; }
    if (!hasData || !last) { return; }
    var statusEl = document.querySelector('[data-offline-status]');
    var numberEl = document.querySelector('[data-offline-number]');
    var updatedEl = document.querySelector('[data-offline-updated]');
    var eyebrowEl = document.querySelector('[data-offline-status-label]');
    if (eyebrowEl) { eyebrowEl.textContent = t('offline_last_known', 'Last known status'); }
    if (statusEl) { statusEl.textContent = last.status || t('offline_no_status', 'No saved tracking status yet.'); }
    if (numberEl) {
      if (last.number) {
        numberEl.textContent = last.number;
        if (numberEl.parentElement) { numberEl.parentElement.hidden = false; }
      } else if (numberEl.parentElement) {
        numberEl.parentElement.hidden = true;
      }
    }
    if (updatedEl) {
      updatedEl.textContent = last.updatedAt
        ? t('offline_updated', 'Saved :time').replace(':time', timeLabel(last.updatedAt))
        : '';
    }
  }

  function wireOfflinePage() {
    var retries = document.querySelectorAll('[data-offline-retry]');
    Array.prototype.forEach.call(retries, function (button) {
      button.addEventListener('click', function () {
        if (navigator.onLine) { window.location.reload(); return; }
        updateConnectivity(false);
      });
    });
    hydrateOffline();
  }

  /* -------------------------------------------------------------- install UI */
  function hideInstallUi() {
    var headerBtns = document.querySelectorAll('.pwa-header-install');
    Array.prototype.forEach.call(headerBtns, function (btn) {
      if (btn.parentNode) { btn.parentNode.removeChild(btn); }
    });
  }

  function promptInstall() {
    if (!deferredPrompt) { return; }
    var promptEvent = deferredPrompt;
    deferredPrompt = null;
    try {
      promptEvent.prompt();
      if (promptEvent.userChoice && promptEvent.userChoice.then) {
        promptEvent.userChoice.then(function (choice) {
          if (choice && choice.outcome === 'accepted') { hideInstallUi(); } else { hideInstallUi(); }
        }).catch(function () { hideInstallUi(); });
      }
    } catch (e) { hideInstallUi(); }
  }

  function addHeaderInstallButton() {
    if (isStandalone() || dismissedRecently()) { return; }
    if (document.querySelector('.pwa-header-install')) { return; }
    injectStyles();
    var host = document.querySelector('.guest-header__actions');
    if (!host) { return; }
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pwa-header-install';
    btn.textContent = t('install', 'Install app');
    btn.addEventListener('click', promptInstall);
    host.insertBefore(btn, host.firstChild);
  }

  function wireInstall() {
    window.addEventListener('beforeinstallprompt', function (event) {
      event.preventDefault();
      deferredPrompt = event;
      addHeaderInstallButton();
    });
    window.addEventListener('appinstalled', function () {
      deferredPrompt = null;
      hideInstallUi();
      updateConnectivity(false);
    });
    /* The scraped FedEx smart banner keeps its exact UI, but its VIEW button
     * downloads our app instead of a store listing: fire the captured PWA
     * install prompt. Already installed (standalone) swallows the tap; with
     * no prompt available (e.g. iOS Safari) fall back to the app entry. */
    document.addEventListener('click', function (event) {
      var link = event.target && event.target.closest ? event.target.closest('a.fxg-smartbanner__view') : null;
      if (!link) { return; }
      event.preventDefault();
      event.stopPropagation();
      if (isStandalone()) { return; }
      if (deferredPrompt) { promptInstall(); return; }
      window.location.href = '/';
    }, true);
  }

  /* ------------------------------------------------------------------- init */
  function init() {
    injectStyles();
    registerServiceWorker();
    wireInstall();
    wireOfflinePage();
    watchTracking();
    hydrateOffline();
    updateConnectivity(false);
    window.addEventListener('online', function () { updateConnectivity(true); });
    window.addEventListener('offline', function () { updateConnectivity(false); });
    window.addEventListener('pageshow', function () {
      hydrateOffline();
      updateConnectivity(false);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
