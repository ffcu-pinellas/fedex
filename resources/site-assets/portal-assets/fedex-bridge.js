(function () {
  'use strict';

  function textOf(el) { return (el && el.textContent || '').trim().toLowerCase(); }
  function go(url) { window.location.href = url; }
  function trackUrl(v) { return '/portal/track?number=' + encodeURIComponent(v); }
  var GUEST_SHIP = '/portal/ship/guest';
  var SHIP_CREATE = '/portal/ship/create';
  var SHIP_OPTIONS = '/en-us/shipping/ship-manager/login.html';

  // Session probe (v7): lets the scraped ship-options page send signed-in
  // customers to the account wizard and guests to sign-in / guest shipping.
  var sessionState = null;
  try {
    fetch('/portal/api/session', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) { if (j) sessionState = j; })
      .catch(function () { /* unknown → treat as guest */ });
  } catch (e) { /* fetch unavailable */ }
  function isAuthed() { return !!(sessionState && sessionState.authenticated); }
  function dashPath() { return (sessionState && sessionState.dashboard) || '/portal/account'; }

  (function pathRedirects() {
    var p = window.location.pathname;
    if (/open-account\.html$/.test(p)) { window.location.replace('/register'); return; }
    if (/\/apps\/shipadmin(\/|$)/.test(p)) { window.location.replace('/portal/admin/dashboard'); }
    if (/^\/fdmenrollment(\/|$)/.test(p)) { window.location.replace('/register'); return; }
    // NOTE: /en-us/shipping/ship-manager/login.html is FedEx's scraped
    // "Create a shipment" options page; it displays as-is and its three CTAs
    // are wired to the app below.
  })();

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || !form.querySelector) return;
    // Never interfere with the authenticated portals or with real POSTs.
    if (document.documentElement.hasAttribute('data-portal')) return;
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') return;
    if (form.hasAttribute('data-bridge-ignore')) return;
    // Only hijack the public FedEx marketing chrome, never app forms in <main>.
    var chrome = form.closest ? form.closest('header, .fxg-header, .fxgc-header, .fxg-tracking-module, [data-bridge-track]') : null;
    if (!chrome) return;
    if (form.id === 'fxg-support-form') return;

    var input = form.querySelector('input[name="number"], input[name="trackingNumber"]');
    if (input) {
      var v = (input.value || '').trim();
      if (v) { e.preventDefault(); e.stopPropagation(); go(trackUrl(v)); }
      return;
    }
    if (form.id === 'HomepageLocationsApp') {
      var q = form.querySelector('input');
      e.preventDefault();
      go('/portal/locations?q=' + encodeURIComponent(q ? q.value.trim() : ''));
      return;
    }
    // FedEx fxg header search -> tracking if number-like, else site search
    if (form.id === 'fxg-search-header') {
      var fx = form.querySelector('#fxg-search-text, input[type="text"], input[name="q"]');
      var fv = fx ? fx.value.trim() : '';
      e.preventDefault(); e.stopPropagation();
      if (/^\d{12,34}$/.test(fv) || /^DT\d{12}$/i.test(fv)) go(trackUrl(fv));
      else go('/portal/search?q=' + encodeURIComponent(fv));
      return;
    }
  }, true);

  /* FedEx fxg-header chrome (track/home mirror pages + public/auth Blade
   * pages): AEM's own nav JS never initializes here, so replicate its
   * behavior — mobile hamburger, header search toggle, nav dropdowns. */
  function fxgNavEl() { return document.querySelector('.fxg-header .fxg-nav') || document.querySelector('.fxg-nav'); }
  function fxgResetPosition() {
    document.documentElement.style.position = '';
    document.body.style.position = '';
  }
  function fxgCloseDropdowns() {
    document.querySelectorAll('.fxg-dropdown__item--open').forEach(function (el) { el.classList.remove('fxg-dropdown__item--open'); });
    document.querySelectorAll('.fxg-dropdown-js').forEach(function (el) { el.setAttribute('aria-expanded', 'false'); });
    document.querySelectorAll('.fxg-overlay').forEach(function (el) { el.remove(); });
    fxgResetPosition();
  }
  function fxgShowOverlay() {
    if (document.querySelector('.fxg-overlay')) { return; }
    var nav = fxgNavEl();
    if (!nav || !nav.parentNode) { return; }
    var overlay = document.createElement('div');
    overlay.className = 'fxg-overlay';
    nav.parentNode.insertBefore(overlay, nav.nextSibling);
  }
  function fxgSetMenuBtnText(btn, text) {
    var first = btn && btn.children[0] && btn.children[0].children[0];
    if (first) { first.textContent = text; }
  }
  function fxgCloseMobileMenu() {
    var btn = document.getElementById('fxg-mobile-menu-btn');
    var nav = fxgNavEl();
    if (btn) {
      btn.classList.remove('is-active');
      btn.setAttribute('aria-label', btn.getAttribute('data-label-open') || 'Hamburger Menu');
      fxgSetMenuBtnText(btn, 'Menu');
    }
    if (nav) {
      nav.classList.remove('fxg-nav--mobile-menu-open');
      nav.classList.remove('fxg-wiki-nav--mobile-menu-open');
    }
    fxgResetPosition();
  }
  function fxgCloseSearch() {
    var nav = fxgNavEl();
    var header = document.querySelector('.fxg-header');
    if (nav) { nav.classList.remove('fxg-nav--search-open'); }
    if (header) {
      header.classList.remove('fxg-header--search-open');
      header.classList.add('fxg-header--search-close');
    }
  }
  function fxgOpenSearch() {
    var nav = fxgNavEl();
    var header = document.querySelector('.fxg-header');
    fxgCloseDropdowns();
    if (nav) { nav.classList.add('fxg-nav--search-open'); }
    if (header) {
      header.classList.add('fxg-header--search-open');
      header.classList.remove('fxg-header--search-close');
    }
    var field = document.getElementById('fxg-search-text');
    if (field) { setTimeout(function () { field.focus(); }, 30); }
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' || e.key === 'Esc') {
      fxgCloseMobileMenu();
      fxgCloseSearch();
      fxgCloseDropdowns();
    }
  });

  document.addEventListener('click', function (e) {
    var t = e.target;
    function closest(sel) { return t.closest ? t.closest(sel) : null; }

    var menuBtn = closest('#fxg-mobile-menu-btn');
    if (menuBtn) {
      e.preventDefault(); e.stopPropagation();
      var navMenu = fxgNavEl();
      var openingMenu = !!(navMenu && !navMenu.classList.contains('fxg-nav--mobile-menu-open'));
      if (openingMenu) {
        fxgCloseDropdowns();
        fxgShowOverlay();
        menuBtn.classList.add('is-active');
        menuBtn.setAttribute('aria-label', menuBtn.getAttribute('data-label-close') || 'Close Menu');
        fxgSetMenuBtnText(menuBtn, 'Close');
        navMenu.classList.add('fxg-nav--mobile-menu-open');
        navMenu.classList.add('fxg-wiki-nav--mobile-menu-open');
      } else {
        fxgCloseMobileMenu();
        fxgCloseDropdowns();
      }
      return;
    }

    var searchCloseBtn = closest('a.fxg-search-close-btn');
    if (searchCloseBtn) {
      e.preventDefault(); e.stopPropagation();
      fxgCloseSearch();
      return;
    }

    var searchBtn = closest('.fxg-user-options__search-btn');
    if (searchBtn) {
      e.preventDefault(); e.stopPropagation();
      var navSearch = fxgNavEl();
      if (navSearch && navSearch.classList.contains('fxg-nav--search-open')) { fxgCloseSearch(); }
      else { fxgOpenSearch(); }
      return;
    }

    var dropdownToggle = closest('.fxg-header .fxg-dropdown-js');
    if (dropdownToggle) {
      var dropItem = dropdownToggle.closest ? dropdownToggle.closest('.fxg-dropdown__item, .fxg-user-options__option') : null;
      var wasOpen = !!(dropItem && dropItem.classList.contains('fxg-dropdown__item--open'));
      e.preventDefault(); e.stopPropagation();
      fxgCloseDropdowns();
      if (dropItem && !wasOpen) {
        dropItem.classList.add('fxg-dropdown__item--open');
        dropdownToggle.setAttribute('aria-expanded', 'true');
        fxgShowOverlay();
      }
      return;
    }

    var overlayHit = closest('.fxg-overlay');
    if (overlayHit) {
      e.preventDefault(); e.stopPropagation();
      fxgCloseDropdowns();
      fxgCloseMobileMenu();
      fxgCloseSearch();
      return;
    }

    var searchIcon = closest('#fxg-search-icon, .js-fxg-search-btn');
    if (searchIcon) {
      var sf = document.getElementById('fxg-search-header');
      var si = document.getElementById('fxg-search-text');
      if (sf && si && si.value.trim()) {
        e.preventDefault(); e.stopPropagation();
        var sv = si.value.trim();
        if (/^\d{12,34}$/.test(sv) || /^DT\d{12}$/i.test(sv)) go(trackUrl(sv));
        else go('/portal/search?q=' + encodeURIComponent(sv));
        return;
      }
    }
    var locBtn = closest('#HomepageLocationsApp button');
    if (locBtn) {
      var lf = document.getElementById('HomepageLocationsApp');
      var li = lf ? lf.querySelector('input[name="q"], input') : null;
      e.preventDefault(); e.stopPropagation();
      go('/portal/locations?q=' + encodeURIComponent(li ? li.value.trim() : ''));
      return;
    }
    var trackBtn = closest('#HeaderTrackingModule button, #PageTrackingModule-large button');
    if (trackBtn) {
      var tf = trackBtn.closest('form');
      var ti = tf ? tf.querySelector('input[name="number"], input[name="trackingNumber"]') : document.querySelector('input[name="number"], input[name="trackingNumber"]');
      if (ti && ti.value.trim()) { e.preventDefault(); e.stopPropagation(); go(trackUrl(ti.value.trim())); return; }
      if (ti) { ti.focus(); }
      return;
    }

    var cube = closest('[data-analytics]');
    if (cube) {
      var a = (cube.getAttribute('data-analytics') || '');
      // Hero "Rate & Ship" cube: FedEx's scraped "Create a shipment" options page.
      if (/RATE & Ship/i.test(a)) { e.preventDefault(); e.stopPropagation(); go(SHIP_OPTIONS); return; }
      if (/hero\|cube\|TRACK/i.test(a)) {
        var inp = document.querySelector('input[name="trackingNumber"]');
        if (inp && inp.value.trim()) { e.preventDefault(); go(trackUrl(inp.value.trim())); return; }
        if (inp) { inp.scrollIntoView({ behavior: 'smooth', block: 'center' }); inp.focus(); }
        return;
      }
    }

    var a2 = closest('a');
    if (a2) {
      var href = a2.getAttribute('href') || '';
      var txt = textOf(a2);
      var aria = (a2.getAttribute('aria-label') || '').toLowerCase();
      var onShipOptions = /\/en-us\/shipping\/ship-manager\/login\.html$/.test(window.location.pathname);

      // Functional app actions that keep their own routes.
      if (/^\/secure-login/.test(href)) { e.preventDefault(); go('/secure-login/en-us'); return; }
      if (/open-account/.test(href)) { e.preventDefault(); go('/register'); return; }
      // Guest shipping CTA: always the guest wizard, even when signed in.
      if (txt === 'ship as a guest' || aria === 'ship as a guest' || /^\/shippingplus(\/|$)/.test(href)) {
        e.preventDefault(); go(GUEST_SHIP); return;
      }
      // Scraped FedEx "Create a shipment" options page CTAs.
      if (onShipOptions && (txt === 'log in to ship' || aria === 'log in to ship' || txt === 'ship with a fedex account' || aria === 'ship with a fedex account')) {
        e.preventDefault(); go(isAuthed() ? SHIP_CREATE : '/portal/login'); return;
      }
      if (onShipOptions && (txt === 'create an account' || aria === 'create an account')) {
        e.preventDefault(); go('/portal/register'); return;
      }
      // Scraped FedEx pages navigate normally: never hijack /en-us, /es-us or
      // /www.office.fedex.com anchors (header/footer links point straight at them).
      if (/^\/(en-us|es-us)\//.test(href) || /^\/www\.office\.fedex\.com\//.test(href)) { return; }
      if (txt === 'sign up / log in' || txt === 'sign up or log in') { if (isAuthed()) { e.preventDefault(); go(dashPath()); return; } }
      if (/virtual assistant|ask fedex/.test(txt) || /live.?chat/i.test(txt)) { e.preventDefault(); e.stopPropagation(); openSupport(); return; }
    }

    var chatTrigger = closest('[data-analytics*="chat" i], [data-analytics*="virtual" i]');
    if (chatTrigger) { e.preventDefault(); e.stopPropagation(); openSupport(); }
  }, true);

  /* ---------- FedEx Assistant (AVA-style widget) ---------- */
  var panel = null, msgs = null, inputEl = null, csrfToken = null, awaitingTrack = false, greeted = false;

  function styles() {
    var s = document.createElement('style');
    s.textContent =
      '#fxg-ava{position:fixed;bottom:24px;right:24px;z-index:99999;font-family:FedExSans,Arial,sans-serif}' +
      '#fxg-ava-trigger{width:60px;height:60px;border-radius:50%;background:#4d148c;color:#fff;border:0;box-shadow:0 8px 16px rgba(0,0,0,.25);cursor:pointer;display:flex;align-items:center;justify-content:center;position:relative;transition:transform .3s cubic-bezier(.175,.885,.32,1.275);touch-action:none}' +
      '#fxg-ava-trigger:hover{transform:scale(1.1)}' +
      '#fxg-ava-trigger::after{content:"";position:absolute;top:-5px;left:-5px;right:-5px;bottom:-5px;border-radius:50%;border:2px solid #4d148c;opacity:.5;animation:fxgPulse 2s infinite}' +
      '@keyframes fxgPulse{0%{transform:scale(1);opacity:.6}100%{transform:scale(1.35);opacity:0}}' +
      '#fxg-ava-promo{position:absolute;right:70px;top:50%;transform:translateY(-50%);background:#fff;color:#4d148c;padding:8px 16px;border-radius:20px;font-weight:600;font-size:13px;box-shadow:0 4px 12px rgba(0,0,0,.1);white-space:nowrap;opacity:0;transition:opacity .5s,transform .5s;pointer-events:none}' +
      '#fxg-ava-promo.show{opacity:1}' +
      '#fxg-support-panel{position:absolute;bottom:76px;right:0;width:380px;height:500px;max-width:calc(100vw - 28px);max-height:calc(100vh - 110px);background:rgba(255,255,255,.95);backdrop-filter:blur(20px);border:1px solid rgba(255,255,255,.4);border-radius:24px;box-shadow:0 20px 40px rgba(0,0,0,.2);font-family:FedExSans,Arial,sans-serif;color:#232323;overflow:hidden;display:none;flex-direction:column;transform-origin:bottom right}' +
      '#fxg-support-panel.open{display:flex;animation:fxgOpen .3s forwards}' +
      '@keyframes fxgOpen{from{transform:scale(.8) translateY(20px);opacity:0}to{transform:scale(1) translateY(0);opacity:1}}' +
      '#fxg-support-head{background:linear-gradient(135deg,#4d148c,#6e329c);color:#fff;padding:18px 20px;display:flex;align-items:center;gap:12px}' +
      '.fxg-ava-avatar{position:relative;width:44px;height:44px;border-radius:50%;background:#ff6200;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:20px;border:2px solid rgba(255,255,255,.5);flex-shrink:0}' +
      '.fxg-ava-dot{position:absolute;bottom:0;right:0;width:12px;height:12px;background:#28a745;border:2px solid #fff;border-radius:50%}' +
      '#fxg-support-head .fxg-ava-title{font-size:16px;font-weight:700;line-height:1.2}' +
      '#fxg-support-head .fxg-ava-sub{font-size:11px;color:rgba(255,255,255,.65)}' +
      '#fxg-support-close{margin-left:auto;background:none;border:0;color:#fff;font-size:22px;cursor:pointer;line-height:1}' +
      '#fxg-support-msgs{flex:1;overflow-y:auto;padding:20px;display:flex;flex-direction:column;gap:12px}' +
      '.fxg-msg{max-width:85%;padding:12px 18px;border-radius:18px;font-size:14px;line-height:1.5;box-shadow:0 2px 5px rgba(0,0,0,.05)}' +
      '.fxg-msg.bot{background:#f0f4f8;color:#1a202c;border-bottom-left-radius:4px;align-self:flex-start}' +
      '.fxg-msg.user{background:#4d148c;color:#fff;border-bottom-right-radius:4px;align-self:flex-end}' +
      '.fxg-msg a{color:#ff6200;font-weight:600}' +
      '.fxg-quick{display:flex;flex-wrap:wrap;gap:8px;align-self:flex-start}' +
      '.fxg-quick button{background:#fff;border:1px solid #4d148c;color:#4d148c;padding:6px 14px;border-radius:16px;font-size:12px;font-weight:600;cursor:pointer;font-family:inherit;transition:all .2s}' +
      '.fxg-quick button:hover{background:#4d148c;color:#fff}' +
      '.fxg-ava-typing{display:flex;align-items:center;gap:4px;padding:12px 18px;background:#f0f4f8;border-radius:18px;border-bottom-left-radius:4px;width:fit-content;align-self:flex-start}' +
      '.fxg-ava-typing span{width:6px;height:6px;background:#94a3b8;border-radius:50%;opacity:0;animation:fxgTyping 1s infinite}' +
      '.fxg-ava-typing span:nth-child(2){animation-delay:.2s}.fxg-ava-typing span:nth-child(3){animation-delay:.4s}' +
      '@keyframes fxgTyping{0%{opacity:0;transform:translateY(0)}50%{opacity:1;transform:translateY(-3px)}100%{opacity:0;transform:translateY(0)}}' +
      '#fxg-support-form{padding:15px 20px;background:#fff;border-top:1px solid #eee}' +
      '#fxg-support-inputwrap{display:flex;align-items:center;background:#f8faff;border:1px solid #eee;border-radius:24px;padding:4px 8px 4px 18px}' +
      '#fxg-support-input{flex:1;border:0;background:transparent;padding:10px 0;font-size:14px;font-family:inherit;outline:none;min-width:0}' +
      '#fxg-support-send{background:transparent;border:0;padding:8px;cursor:pointer;color:#ff6200;transition:transform .2s}' +
      '#fxg-support-send:hover{transform:scale(1.1)}' +
      '@media (max-width:768px){#fxg-support-panel{width:calc(100vw - 28px);bottom:64px}#fxg-ava{right:14px;bottom:74px}#fxg-ava-trigger{width:48px;height:48px}#fxg-ava-promo{display:none}}';
    document.head.appendChild(s);
  }

  function addMsg(text, who) {
    var d = document.createElement('div');
    d.className = 'fxg-msg ' + (who || 'bot');
    d.innerHTML = text;
    msgs.appendChild(d);
    msgs.scrollTop = msgs.scrollHeight;
    return d;
  }

  function showTyping() {
    var t = document.createElement('div');
    t.className = 'fxg-ava-typing';
    t.innerHTML = '<span></span><span></span><span></span>';
    msgs.appendChild(t);
    msgs.scrollTop = msgs.scrollHeight;
    return t;
  }

  // "Talk to support" (and any free-text message that is not track/rates/location)
  // opens the real persistent support chat INSIDE this FedEx Assistant panel:
  // support-chat.js swaps the panel into the two-way conversation instead of a
  // canned reply. Pages that load only this bridge (static mirror pages) lazy-
  // load support-chat.js + its config here, so the chat always happens in the
  // bot — never by sending the visitor off to a separate support page.
  var supportChatLoading = false;
  var supportChatPending = '';
  function loadSupportChatAssets(done) {
    if (supportChatLoading) { return; }
    supportChatLoading = true;
    fetch('/portal/support/chat/config', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (cfg) {
        if (!document.getElementById('support-chat-config')) {
          var s = document.createElement('script');
          s.type = 'application/json';
          s.id = 'support-chat-config';
          s.textContent = JSON.stringify(cfg);
          document.body.appendChild(s);
        }
        if (!document.querySelector('link[href*="support-chat.css"]')) {
          var l = document.createElement('link');
          l.rel = 'stylesheet';
          l.href = '/portal-assets/support-chat.css?v=20261214a';
          document.head.appendChild(l);
        }
        var sc = document.createElement('script');
        sc.src = '/portal-assets/support-chat.js?v=20261214b';
        sc.onload = function () { supportChatLoading = false; done(true); };
        sc.onerror = function () { supportChatLoading = false; done(false); };
        document.body.appendChild(sc);
      })
      .catch(function () { supportChatLoading = false; done(false); });
  }
  function openSupportChat(prefill) {
    if (window.FedexSupportChat && typeof window.FedexSupportChat.open === 'function') {
      window.FedexSupportChat.open(prefill || '');
      return true;
    }
    supportChatPending = prefill || '';
    if (!supportChatLoading) {
      addMsg('Opening support chat\u2026', 'bot');
      loadSupportChatAssets(function (ok) {
        if (ok && window.FedexSupportChat && typeof window.FedexSupportChat.open === 'function') {
          window.FedexSupportChat.open(supportChatPending || '');
        } else {
          addMsg('Chat with our support team on the <a href="/portal/support">Support page</a>.', 'bot');
        }
      });
    }
    return true;
  }

  function quickReplies() {
    var wrap = document.createElement('div');
    wrap.className = 'fxg-quick';
    [['Track a package', 'track'], ['Rates & ship', 'rate'], ['Find a location', 'location'], ['Talk to support', 'support']].forEach(function (pair) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = pair[0];
      b.addEventListener('click', function () {
        if (pair[1] === 'support') { openSupportChat(); return; }
        sendUserText(pair[0]); handleIntent(pair[1]);
      });
      wrap.appendChild(b);
    });
    msgs.appendChild(wrap);
  }

  function ensureCsrf(cb) {
    if (csrfToken) { cb(csrfToken); return; }
    fetch('/portal/api/csrf', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) { csrfToken = j.token; cb(csrfToken); })
      .catch(function () { cb(''); });
  }

  function sendUserText(v) { addMsg(v.replace(/</g, '&lt;'), 'user'); }

  function handleIntent(intent, freeText) {
    if (intent === 'track') {
      awaitingTrack = true;
      addMsg('Please enter your tracking number (e.g. from your shipment confirmation).', 'bot');
      return;
    }
    if (intent === 'rate') {
      addMsg('You can get rates and create a shipment here: <a href="/en-us/shipping/ship-manager/login.html">Create a shipment</a>.', 'bot');
      return;
    }
    if (intent === 'location') {
      var typing = showTyping();
      fetch('/portal/api/locations', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (list) {
          typing.remove();
          if (list && list.length) {
            addMsg(list.slice(0, 5).map(function (l) { return '<b>' + l.name + '</b> — ' + l.city; }).join('<br>') + '<br><a href="/en-us/shipping/hold-at-location.html">See all locations</a>', 'bot');
          } else {
            addMsg('<a href="/en-us/shipping/hold-at-location.html">See all locations</a>', 'bot');
          }
        }).catch(function () { typing.remove(); addMsg('<a href="/en-us/shipping/hold-at-location.html">See all locations</a>', 'bot'); });
      return;
    }
    if (intent === 'support') {
      openSupportChat();
      return;
    }
    var t2 = showTyping();
    ensureCsrf(function (token) {
      fetch('/portal/support/chat', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify({ message: freeText || intent })
      })
        .then(function (r) { return r.json(); })
        .then(function (j) { t2.remove(); addMsg(j.reply || 'Sorry, please try again or visit <a href="/portal/support">Support</a>.', 'bot'); })
        .catch(function () { t2.remove(); addMsg('Sorry, something went wrong. Please visit <a href="/portal/support">Support</a> or call us.', 'bot'); });
    });
  }

  function doTrackLookup(number) {
    var typing = showTyping();
    fetch('/portal/api/track/' + encodeURIComponent(number), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        typing.remove();
        if (j.found) {
          var ev = (j.events && j.events[0]) ? ('Latest update: ' + j.events[0].type + ' — ' + j.events[0].location) : 'No scans yet.';
          addMsg('Status: <b>' + j.status_label + '</b><br>' + ev + '<br><a href="/portal/track?number=' + encodeURIComponent(number) + '">View full tracking</a>', 'bot');
        } else {
          addMsg('We could not find tracking number <b>' + number + '</b>. Please check the number and try again, or <a href="/portal/support">contact support</a>.', 'bot');
        }
      })
      .catch(function () { typing.remove(); addMsg('Tracking lookup failed. Please try the <a href="/portal/track">tracking page</a>.', 'bot'); });
  }

  function openSupport() {
    if (!panel) buildPanel();
    panel.classList.remove('open');
    void panel.offsetWidth;
    panel.classList.add('open');
    if (inputEl) inputEl.focus();
  }

  function buildPanel() {
    styles();
    var wrap = document.createElement('div');
    wrap.id = 'fxg-ava';

    var btn = document.createElement('button');
    btn.id = 'fxg-ava-trigger';
    btn.type = 'button';
    btn.setAttribute('aria-label', 'Open FedEx Assistant');
    btn.innerHTML = '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>' +
      '<span id="fxg-ava-promo">Hi! I\'m your FedEx Assistant.</span>';
    wrap.appendChild(btn);

    panel = document.createElement('div');
    panel.id = 'fxg-support-panel';
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-label', 'FedEx Assistant');
    panel.innerHTML =
      '<div id="fxg-support-head">' +
        '<div class="fxg-ava-avatar">F<span class="fxg-ava-dot"></span></div>' +
        '<div><div class="fxg-ava-title">FedEx Assistant</div><div class="fxg-ava-sub">Always Online</div></div>' +
        '<button type="button" id="fxg-support-close" aria-label="Close">&times;</button>' +
      '</div>' +
      '<div id="fxg-support-msgs"></div>' +
      '<form id="fxg-support-form"><div id="fxg-support-inputwrap">' +
        '<input id="fxg-support-input" type="text" autocomplete="off" placeholder="Ask FedEx Assistant something...">' +
        '<button id="fxg-support-send" type="submit" aria-label="Send"><svg width="20" height="20" viewBox="0 0 24 24" fill="#ff6200"><path d="M2 21l21-9L2 3v7l15 2-15 2z"/></svg></button>' +
      '</div></form>';
    wrap.appendChild(panel);
    document.body.appendChild(wrap);
    msgs = panel.querySelector('#fxg-support-msgs');
    inputEl = panel.querySelector('#fxg-support-input');

    btn.addEventListener('click', function () { panel.classList.toggle('open'); if (panel.classList.contains('open')) inputEl.focus(); });
    panel.querySelector('#fxg-support-close').addEventListener('click', function () { panel.classList.remove('open'); });

    // Draggable trigger (AVA flow)
    var dragging = false, moved = false, startX = 0, startY = 0, initLeft = 0, initTop = 0;
    btn.addEventListener('pointerdown', function (e) {
      dragging = true; moved = false;
      var rect = wrap.getBoundingClientRect();
      startX = e.clientX; startY = e.clientY; initLeft = rect.left; initTop = rect.top;
    });
    document.addEventListener('pointermove', function (e) {
      if (!dragging) return;
      var dx = e.clientX - startX, dy = e.clientY - startY;
      if (Math.abs(dx) > 6 || Math.abs(dy) > 6) {
        moved = true;
        wrap.style.left = Math.max(10, Math.min(window.innerWidth - 56, initLeft + dx)) + 'px';
        wrap.style.top = Math.max(10, Math.min(window.innerHeight - 70, initTop + dy)) + 'px';
        wrap.style.right = 'auto'; wrap.style.bottom = 'auto';
      }
    });
    document.addEventListener('pointerup', function () { dragging = false; });
    btn.addEventListener('click', function (e) { if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; } }, true);

    setTimeout(function () { var p = document.getElementById('fxg-ava-promo'); if (p) p.classList.add('show'); }, 1500);

    panel.querySelector('#fxg-support-form').addEventListener('submit', function (e) {
      e.preventDefault();
      var v = inputEl.value.trim();
      if (!v) return;
      inputEl.value = '';
      sendUserText(v);
      if (awaitingTrack) { awaitingTrack = false; doTrackLookup(v); return; }
      var low = v.toLowerCase();
      var looksTracking = /^[0-9A-Za-z][0-9A-Za-z-]{9,33}$/.test(v.replace(/\s/g, '')) && /\d/.test(v) && (v.match(/\d/g) || []).length >= 10;
      if (/(track|where is|status of)/.test(low) && !looksTracking) { handleIntent('track'); return; }
      if (/(rate|price|cost|ship)/.test(low)) { handleIntent('rate'); return; }
      if (/(location|office|drop.?off|near)/.test(low)) { handleIntent('location'); return; }
      if (/(human|agent|support|help|contact)/.test(low)) { openSupportChat(v); return; }
      if (looksTracking) { doTrackLookup(v); return; }
      // Anything else is a support question: open the real two-way chat with the
      // message carried into its composer (no canned assistant-only reply).
      openSupportChat(v);
    });

    if (!greeted) {
      greeted = true;
      addMsg('Hello! I\'m your FedEx Assistant. How can I help you today?', 'bot');
      var savedChatToken = '';
      try { savedChatToken = window.localStorage.getItem('fedex_support_chat') || ''; } catch (e) { savedChatToken = ''; }
      if (savedChatToken) {
        addMsg('Welcome back — your support conversation is saved. Tap “Talk to support” below to continue it exactly where you left off.', 'bot');
      }
      quickReplies();
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { buildPanel(); });
  } else {
    buildPanel();
  }
})();

// --- Header/footer link routing for the captured FedEx chrome ---------------
// The crawled pages (and the shared FedEx header/footer partials) still carry
// FedEx/open-redirect hrefs from the crawl. Normalise ONLY header/footer links
// to the agreed destinations: informational items go to the exact scraped
// FedEx pages, while account actions go to our app pages. This rewrites href
// attributes only - it never intercepts clicks, so /en-us/... and
// /www.office.fedex.com/... anchors navigate normally.
(function () {
  var TARGETS = {
    'fedex logo': '/',
    'create a shipment': '/en-us/shipping/ship-manager/login.html',
    'shipping rates & delivery times': '/en-us/shipping.html',
    'schedule & manage pickups': '/en-us/shipping/schedule-manage-pickups.html',
    'packing & shipping supplies': '/en-us/shipping/packing.html',
    'international shipping guide': '/en-us/shipping/international.html',
    'freight': '/en-us/shipping/freight.html',
    'manage a return': '/en-us/shipping/returns.html',
    'all shipping services': '/en-us/shipping.html',
    'advanced shipment tracking': '/en-us/tracking/advanced.html',
    'manage your delivery': '/en-us/delivery-manager.html',
    'all tracking services': '/en-us/tracking.html',
    'track': '/en-us/tracking.html',
    'track a package': '/en-us/tracking.html',
    'explore print, products & design': '/www.office.fedex.com/index.html',
    'explore print, product & design': '/www.office.fedex.com/index.html',
    'browse services': '/www.office.fedex.com/default/index.html',
    'visit new marketplace': '/www.office.fedex.com/index.html',
    'drop off a package': '/en-us/shipping/drop-off-package.html',
    'find a location': '/en-us/shipping/hold-at-location.html',
    'find a fedex location': '/en-us/shipping/hold-at-location.html',
    'small business center': '/en-us/small-business.html',
    'fedex service guide': '/en-us/service-guide.html',
    'shipping service guide': '/en-us/service-guide.html',
    'account management tools': '/en-us/manage-account.html',
    'frequently asked questions': '/en-us/customer-support/faqs.html',
    'file a claim': '/en-us/customer-support/claims.html',
    'billing & invoicing': '/en-us/billing-online.html',
    'billing and invoicing': '/en-us/billing-online.html',
    'contact customer support': '/en-us/customer-support.html',
    'customer support': '/en-us/customer-support.html',
    'sign up / log in': '/portal/login',
    'my profile': '/portal/account',
    'administrative tools': '/portal/admin',
    'email preferences': '/portal/notifications',
    'address book': '/portal/user/addresses',
    'view & pay bill': '/portal/billing',
    'reporting': '/portal/billing',
    'open an account': '/portal/register',
    'about fedex': '/en-us/about.html',
    'our portfolio': '/en-us/about/company-structure.html',
    'corporate responsibility': '/en-us/about/corporate-social-responsibility.html',
    'contact us': '/en-us/customer-support.html',
    'fedex compatible': '/en-us/compatible.html',
    'fedex logistics': '/en-us/logistics.html',
    'terms of use': '/en-us/terms-of-use.html',
    'privacy & security': '/en-us/trust-center.html',
    'ad choices': '/en-us/trust-center/privacy.html#section7',
    'site map': '/en-us/sitemap.html',
    'newsletter signup': '/en-us/email.html',
    'english': '/'
  };
  // Only the FedEx chrome is corrected; app content buttons keep their routes.
  var CHROME = 'header.fxg-header a[href], .fxg-nav a[href], footer.fxg-footer a[href], .fdx-sjson-c-footer__bottom__wrapper a[href]';
  function norm(s) { return (s || '').replace(/\s+/g, ' ').trim().toLowerCase(); }
  function fix() {
    document.querySelectorAll(CHROME).forEach(function (a) {
      // The sign-in dropdown toggle is a JS hook, not a navigation link.
      if (a.id === 'fxg-dropdown-signIn') return;
      var key = norm(a.getAttribute('aria-label'));
      var target = TARGETS[key];
      if (!target) target = TARGETS[norm(a.textContent)];
      if (!target && /fxg-header__logo_wrapper/.test(a.className || '')) target = '/';
      if (!target) return;
      if (a.getAttribute('href') !== target) a.setAttribute('href', target);
    });
  }
  // Homepage / body "Find a FedEx location" controls that were captured with
  // an open-redirect href ("/") must also land on the scraped Hold at Location page.
  function fixLocationLinks() {
    document.querySelectorAll('a[href]').forEach(function (a) {
      var t = norm(a.textContent);
      if (t === 'find a fedex location' || t === 'find a location' || t === 'locations') {
        if (a.getAttribute('href') !== '/en-us/shipping/hold-at-location.html') {
          a.setAttribute('href', '/en-us/shipping/hold-at-location.html');
        }
      }
    });
  }
  function runFixes() { fix(); fixLocationLinks(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', runFixes);
  else runFixes();
  setTimeout(runFixes, 1200);
})();
