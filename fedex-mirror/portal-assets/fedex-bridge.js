(function () {
  'use strict';

  function on(el, ev, fn, cap) { if (el) el.addEventListener(ev, fn, !!cap); }
  function textOf(el) { return (el && el.textContent || '').trim().toLowerCase(); }
  function go(url) { window.location.href = url; }
  function trackUrl(v) { return '/portal/track?number=' + encodeURIComponent(v); }

  (function pathRedirects() {
    var p = window.location.pathname;
    if (/open-account\.html$/.test(p)) { window.location.replace('/register'); return; }
    if (/\/apps\/shipadmin(\/|$)/.test(p)) { window.location.replace('/portal/admin/dashboard'); }
    // NOTE: /en-us/shipping/ship-manager/login.html is the FedEx Ship Manager
    // tools page itself — it must display as-is. Guests are only asked to
    // sign in when they choose an authenticated action (Create a Shipment).
  })();

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || !form.querySelector) return;
    var input = form.querySelector('input[name="number"], input[name="trackingNumber"]');
    if (input && form.id !== 'fxg-support-form') {
      var v = (input.value || '').trim();
      if (v) { e.preventDefault(); e.stopPropagation(); go(trackUrl(v)); }
      return;
    }
    if (form.id === 'HomepageLocationsApp') {
      var q = form.querySelector('input');
      e.preventDefault();
      go('/portal/locations?q=' + encodeURIComponent(q ? q.value.trim() : ''));
    }
  }, true);

  document.addEventListener('click', function (e) {
    var t = e.target;
    function closest(sel) { return t.closest ? t.closest(sel) : null; }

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
      if (/RATE & Ship/i.test(a)) { e.preventDefault(); e.stopPropagation(); go('/portal/ship'); return; }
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
      if (/^\/secure-login/.test(href)) { e.preventDefault(); go('/secure-login/en-us'); return; }
      if (/open-account/.test(href)) { e.preventDefault(); go('/register'); return; }
      if (/ship-manager\/login/.test(href)) { e.preventDefault(); go('/en-us/shipping/ship-manager/login.html'); return; }
      if (txt === 'create a shipment' || txt === 'start shipping now') { e.preventDefault(); go('/portal/ship'); return; }
      if (/\/online\/rating\.html/.test(href)) { e.preventDefault(); go('/portal/ship'); return; }
      if (/drop-off-package/.test(href) || txt === 'find a location' || txt === 'locations') { e.preventDefault(); go('/portal/locations'); return; }
      if (/virtual assistant|ask fedex/.test(txt) || /live.?chat/i.test(txt)) { e.preventDefault(); e.stopPropagation(); openSupport(); return; }
    }

    var chatTrigger = closest('[data-analytics*="chat" i], [data-analytics*="virtual" i]');
    if (chatTrigger) { e.preventDefault(); e.stopPropagation(); openSupport(); }
  }, true);

  var panel = null, msgs = null, inputEl = null, csrfToken = null, awaitingTrack = false;

  function styles() {
    var s = document.createElement('style');
    s.textContent =
      '#fxg-support-btn{position:fixed;right:18px;bottom:18px;z-index:99999;background:#ff6200;color:#fff;border:0;border-radius:999px;padding:13px 22px;font-family:FedExSans,Arial,sans-serif;font-size:15px;font-weight:700;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.3)}' +
      '#fxg-support-btn:hover{background:#d14600}' +
      '#fxg-support-panel{position:fixed;right:18px;bottom:74px;z-index:99999;width:340px;max-width:calc(100vw - 36px);background:#fff;border-radius:12px;box-shadow:0 10px 40px rgba(0,0,0,.35);font-family:FedExSans,Arial,sans-serif;color:#232323;overflow:hidden;display:none}' +
      '#fxg-support-panel.open{display:block}' +
      '#fxg-support-head{background:#4d148c;color:#fff;padding:14px 16px;font-weight:700;font-size:16px;display:flex;justify-content:space-between;align-items:center}' +
      '#fxg-support-head button{background:none;border:0;color:#fff;font-size:18px;cursor:pointer}' +
      '#fxg-support-msgs{height:300px;overflow-y:auto;padding:12px;background:#f7f7f7}' +
      '.fxg-msg{margin:0 0 10px;padding:9px 12px;border-radius:10px;font-size:14px;line-height:1.45;max-width:88%}' +
      '.fxg-msg.bot{background:#fff;border:1px solid #e3e3e3}' +
      '.fxg-msg.user{background:#4d148c;color:#fff;margin-left:auto}' +
      '.fxg-msg a{color:#ff6200;font-weight:600}' +
      '.fxg-quick{display:flex;flex-wrap:wrap;gap:6px;margin:4px 0 10px}' +
      '.fxg-quick button{background:#fff;border:1px solid #4d148c;color:#4d148c;border-radius:999px;padding:6px 12px;font-size:13px;cursor:pointer;font-family:inherit}' +
      '.fxg-quick button:hover{background:#4d148c;color:#fff}' +
      '#fxg-support-form{display:flex;border-top:1px solid #e3e3e3}' +
      '#fxg-support-input{flex:1;border:0;padding:12px;font-size:14px;font-family:inherit;outline:none}' +
      '#fxg-support-send{background:#ff6200;color:#fff;border:0;padding:0 18px;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit}';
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

  function quickReplies() {
    var wrap = document.createElement('div');
    wrap.className = 'fxg-quick';
    [['Track a package', 'track'], ['Rates & ship', 'rate'], ['Find a location', 'location'], ['Talk to support', 'support']].forEach(function (pair) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = pair[0];
      b.addEventListener('click', function () { handleIntent(pair[1]); });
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

  function handleIntent(intent, freeText) {
    if (intent === 'track') {
      awaitingTrack = true;
      addMsg('Please enter your tracking number (e.g. from your shipment confirmation).', 'bot');
      return;
    }
    if (intent === 'rate') {
      addMsg('You can get rates and create a shipment here: <a href="/portal/ship">Rates &amp; Ship</a>. You will be asked to sign in or register first so we can save your shipment.', 'bot');
      return;
    }
    if (intent === 'location') {
      addMsg('Showing locations near you — <a href="/portal/locations">see all locations</a>.', 'bot');
      fetch('/portal/api/locations', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (list) {
          if (list && list.length) {
            addMsg(list.slice(0, 5).map(function (l) { return '<b>' + l.name + '</b> — ' + l.city; }).join('<br>'), 'bot');
          }
        }).catch(function () {});
      return;
    }
    if (intent === 'support') {
      addMsg('Tell us your name, email and what you need help with, like: <i>Jane, jane@email.com, my package is delayed</i> — or use the contact form at <a href="/portal/support">Support</a>.', 'bot');
      return;
    }
    ensureCsrf(function (token) {
      fetch('/portal/support/chat', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify({ message: freeText || intent })
      })
        .then(function (r) { return r.json(); })
        .then(function (j) { addMsg(j.reply || 'Sorry, please try again or visit <a href="/portal/support">Support</a>.', 'bot'); })
        .catch(function () { addMsg('Sorry, something went wrong. Please visit <a href="/portal/support">Support</a> or call us.', 'bot'); });
    });
  }

  function doTrackLookup(number) {
    addMsg('Looking up <b>' + number + '</b>…', 'bot');
    fetch('/portal/api/track/' + encodeURIComponent(number), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.found) {
          var ev = (j.events && j.events[0]) ? ('Latest update: ' + j.events[0].type + ' — ' + j.events[0].location) : 'No scans yet.';
          addMsg('Status: <b>' + j.status_label + '</b><br>' + ev + '<br><a href="/portal/track?number=' + encodeURIComponent(number) + '">View full tracking</a>', 'bot');
        } else {
          addMsg('We could not find tracking number <b>' + number + '</b>. Please check the number and try again, or <a href="/portal/support">contact support</a>.', 'bot');
        }
      })
      .catch(function () { addMsg('Tracking lookup failed. Please try the <a href="/portal/track">tracking page</a>.', 'bot'); });
  }

  function openSupport() {
    if (!panel) buildPanel();
    panel.classList.add('open');
    if (inputEl) inputEl.focus();
  }

  function buildPanel() {
    styles();
    var btn = document.createElement('button');
    btn.id = 'fxg-support-btn';
    btn.type = 'button';
    btn.textContent = 'Support Chat';
    btn.addEventListener('click', function () { panel.classList.toggle('open'); });
    document.body.appendChild(btn);

    panel = document.createElement('div');
    panel.id = 'fxg-support-panel';
    panel.innerHTML =
      '<div id="fxg-support-head"><span>Support Assistant</span><button type="button" id="fxg-support-close" aria-label="Close">&times;</button></div>' +
      '<div id="fxg-support-msgs"></div>' +
      '<form id="fxg-support-form"><input id="fxg-support-input" type="text" autocomplete="off" placeholder="Ask about tracking, rates, locations…"><button id="fxg-support-send" type="submit">Send</button></form>';
    document.body.appendChild(panel);
    msgs = panel.querySelector('#fxg-support-msgs');
    inputEl = panel.querySelector('#fxg-support-input');
    panel.querySelector('#fxg-support-close').addEventListener('click', function () { panel.classList.remove('open'); });
    panel.querySelector('#fxg-support-form').addEventListener('submit', function (e) {
      e.preventDefault();
      var v = inputEl.value.trim();
      if (!v) return;
      inputEl.value = '';
      addMsg(v.replace(/</g, '&lt;'), 'user');
      if (awaitingTrack) { awaitingTrack = false; doTrackLookup(v); return; }
      var low = v.toLowerCase();
      var looksTracking = /^[0-9A-Za-z][0-9A-Za-z-]{9,33}$/.test(v.replace(/\s/g, '')) && /\d/.test(v) && (v.match(/\d/g) || []).length >= 10;
      if (/(track|where is|status of)/.test(low)) { handleIntent('track'); return; }
      if (/(rate|price|cost|ship)/.test(low)) { handleIntent('rate'); return; }
      if (/(location|office|drop.?off|near)/.test(low)) { handleIntent('location'); return; }
      if (/(human|agent|support|help|contact)/.test(low)) { handleIntent('support'); return; }
      if (looksTracking) { doTrackLookup(v); return; }
      handleIntent('chat', v);
    });
    addMsg('Hello, I\'m your support assistant. I can track a package, show rates, or find a location.', 'bot');
    quickReplies();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { buildPanel(); });
  } else {
    buildPanel();
  }
})();
