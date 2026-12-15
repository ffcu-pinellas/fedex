/* Two-way customer support chat + inline contact form.
 *
 * Used by:
 *  - the support page chat card ([data-support-chat])
 *  - the floating FedEx Assistant ("Ava") panel: "Talk to support" swaps the
 *    panel into the persistent support conversation (open()).
 *  - the support lookup failure contact form (showContactForm()).
 *
 * Conversations are identified by a uuid token stored in localStorage, the
 * `fedex_support_chat` cookie and the session. Customer messages are stored
 * server-side; staff replies arrive via polling every ~4s and on reload.
 */
(function () {
  'use strict';

  var cfgEl = document.getElementById('support-chat-config');
  var cfg = {};
  try { cfg = JSON.parse((cfgEl && cfgEl.textContent) || '{}') || {}; } catch (e) { cfg = {}; }
  var endpoints = cfg.endpoints || {};
  var i18n = cfg.i18n || {};
  var POLL_MS = 4000;
  var STORE_TOKEN = 'fedex_support_chat';
  var STORE_IDENTITY = 'fedex_support_identity';
  var STORE_CACHE = 'fedex_support_chat_cache_v1';

  function t(path, fallback, vars) {
    var parts = String(path || '').split('.');
    var cur = i18n;
    for (var i = 0; i < parts.length; i++) {
      if (cur && typeof cur === 'object' && Object.prototype.hasOwnProperty.call(cur, parts[i])) {
        cur = cur[parts[i]];
      } else { cur = null; break; }
    }
    var s = (typeof cur === 'string') ? cur : (fallback || path);
    if (vars) {
      Object.keys(vars).forEach(function (k) {
        s = s.replace(new RegExp(':' + k, 'g'), String(vars[k]));
      });
    }
    return s;
  }

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function safeGet(k) { try { return window.localStorage.getItem(k) || ''; } catch (e) { return ''; } }
  function safeSet(k, v) { try { window.localStorage.setItem(k, v); } catch (e) {} }
  function safeRemove(k) { try { window.localStorage.removeItem(k); } catch (e) {} }

  function readStoredIdentity() {
    var raw = safeGet(STORE_IDENTITY);
    if (raw) {
      try {
        var j = JSON.parse(raw);
        if (j && (j.name || j.email)) { return { name: j.name || '', email: j.email || '' }; }
      } catch (e) {}
    }
    return { name: '', email: '' };
  }

  var store = {
    token: safeGet(STORE_TOKEN) || cfg.token || '',
    user: cfg.user || null,
    identity: readStoredIdentity(),
    conversation: null,
    messages: [],
    lastId: 0,
    tracking: String(cfg.tracking || '').trim(),
    responseHours: cfg.responseHours || 24,
    views: [],
    polling: null,
    loaded: false,
    pending: false
  };

  if (store.user) {
    store.identity = { name: store.user.name || '', email: store.user.email || '' };
  }

  function effectiveIdentity() {
    if (store.user) { return { name: store.user.name || '', email: store.user.email || '', known: true }; }
    var id = store.identity || { name: '', email: '' };
    return { name: id.name || '', email: id.email || '', known: !!(id.name && id.email) };
  }

  function saveIdentity(name, email) {
    store.identity = { name: name || '', email: email || '' };
    if (store.identity.name || store.identity.email) {
      safeSet(STORE_IDENTITY, JSON.stringify(store.identity));
    }
  }

  /* Conversation cache: the server thread is authoritative, but caching the
   * last known thread locally means reopening the chat on any page (or after
   * a reload) instantly shows the same history while state refreshes. */
  function persistCache() {
    safeSet(STORE_CACHE, JSON.stringify({
      token: store.token || '',
      conversation: store.conversation || null,
      messages: (store.messages || []).slice(-200),
      lastId: store.lastId || 0,
      savedAt: Date.now()
    }));
  }

  function clearCache() { safeRemove(STORE_CACHE); }

  function hydrateCache() {
    var raw = safeGet(STORE_CACHE);
    if (!raw) { return; }
    var cached = null;
    try { cached = JSON.parse(raw); } catch (e) { cached = null; }
    if (!cached || typeof cached !== 'object') { return; }
    if (cached.token && !store.token) { store.token = cached.token; }
    if (cached.token && store.token && cached.token !== store.token) { return; }
    if (Array.isArray(cached.messages) && cached.messages.length) {
      store.messages = cached.messages;
      var last = cached.messages[cached.messages.length - 1];
      store.lastId = cached.lastId || (last && last.id) || 0;
    }
    if (cached.conversation && typeof cached.conversation === 'object') {
      store.conversation = cached.conversation;
      if (!store.tracking && cached.conversation.tracking_number) {
        store.tracking = String(cached.conversation.tracking_number);
      }
    }
  }

  hydrateCache();

  /* ------------------------------------------------------------------ */
  /* Transport                                                           */
  /* ------------------------------------------------------------------ */

  function withQuery(url, params) {
    var qs = Object.keys(params || {}).filter(function (k) {
      return params[k] !== '' && params[k] !== null && params[k] !== undefined;
    }).map(function (k) {
      return encodeURIComponent(k) + '=' + encodeURIComponent(String(params[k]));
    }).join('&');
    if (!qs) { return url; }
    return url + (url.indexOf('?') === -1 ? '?' : '&') + qs;
  }

  function request(method, url, body) {
    var headers = { 'Accept': 'application/json' };
    var opts = { method: method, credentials: 'same-origin', headers: headers };
    if (body) {
      headers['Content-Type'] = 'application/json';
      headers['X-CSRF-TOKEN'] = cfg.csrf || '';
      opts.body = JSON.stringify(body);
    }
    return fetch(url, opts).then(function (r) {
      return r.text().then(function (txt) {
        var j = {};
        try { j = txt ? JSON.parse(txt) : {}; } catch (e) { j = {}; }
        if (!r.ok) {
          var err = new Error(j.message || t('chat.error'));
          err.status = r.status;
          err.errors = j.errors || {};
          throw err;
        }
        return j;
      });
    });
  }

  /* ------------------------------------------------------------------ */
  /* Views (embedded card, Ava panel, standalone fallback panel)          */
  /* ------------------------------------------------------------------ */

  function supportPanelHtml() {
    var hours = store.responseHours;
    return '' +
      '<div class="sc-ava-support" data-sc-ava-support>' +
        '<div class="sc-ava-head">' +
          '<div class="sc-ava-avatar">F<span class="sc-ava-dot"></span></div>' +
          '<div><div class="sc-ava-title">' + esc(t('chat.heading', 'Chat with support')) + '</div>' +
          '<div class="sc-ava-sub" data-chat-promise-short>' + esc(t('chat.promise_short', 'We usually reply within :hours hours.', { hours: hours })) + '</div></div>' +
          '<button type="button" class="sc-ava-close" data-chat-close aria-label="Close">&times;</button>' +
        '</div>' +
        '<div class="sc-ava-body">' +
          '<div class="sc-ava-promise" data-chat-promise>' + esc(t('chat.promise', "You're chatting with FedEx support — we usually reply within :hours hours.", { hours: hours })) + '</div>' +
          '<div class="sc-messages" data-chat-messages role="log" aria-live="polite"></div>' +
          '<div class="sc-empty" data-chat-empty>' + esc(t('chat.empty', 'Start the conversation below.')) + '</div>' +
        '</div>' +
        '<div class="sc-identity sc-ava-identity" data-chat-identity>' +
          '<label>' + esc(t('chat.name', 'Your name')) + '<input type="text" data-chat-name autocomplete="name" maxlength="255"></label>' +
          '<label>' + esc(t('chat.email', 'Email address')) + '<input type="email" data-chat-email autocomplete="email" maxlength="255"></label>' +
        '</div>' +
        '<form class="sc-form sc-ava-form" data-chat-form novalidate>' +
          '<textarea data-chat-input rows="1" maxlength="2000" placeholder="' + esc(t('chat.placeholder', 'Type your message…')) + '" aria-label="' + esc(t('chat.placeholder', 'Type your message…')) + '"></textarea>' +
          '<button class="btn orange" type="submit" data-chat-send>' + esc(t('chat.send', 'Send')) + '</button>' +
        '</form>' +
        '<p class="sc-error" data-chat-error role="alert" hidden></p>' +
      '</div>';
  }

  function makeView(root) {
    var view = {
      root: root,
      messagesEl: root.querySelector('[data-chat-messages]'),
      emptyEl: root.querySelector('[data-chat-empty]'),
      identityEl: root.querySelector('[data-chat-identity]'),
      nameInput: root.querySelector('[data-chat-name]'),
      emailInput: root.querySelector('[data-chat-email]'),
      form: root.querySelector('[data-chat-form]'),
      input: root.querySelector('[data-chat-input]'),
      sendBtn: root.querySelector('[data-chat-send]'),
      errorEl: root.querySelector('[data-chat-error]'),
      closeBtn: root.querySelector('[data-chat-close]'),
      promiseEl: root.querySelector('[data-chat-promise]'),
      promiseShortEl: root.querySelector('[data-chat-promise-short]'),
      scrollEl: root.querySelector('.sc-ava-body') || root.querySelector('[data-chat-messages]')
    };
    bindView(view);
    return view;
  }

  function bindView(view) {
    if (!view || view.bound) { return; }
    view.bound = true;

    if (view.form) {
      view.form.addEventListener('submit', function (e) { e.preventDefault(); submitView(view); });
    }
    if (view.closeBtn) {
      view.closeBtn.addEventListener('click', function () { closePanel(); });
    }
    if (view.input) {
      view.input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); submitView(view); }
      });
    }
    [view.nameInput, view.emailInput].forEach(function (inp) {
      if (!inp) { return; }
      inp.addEventListener('input', function () {
        if (store.user) { return; }
        saveIdentity(view.nameInput ? view.nameInput.value.trim() : '', view.emailInput ? view.emailInput.value.trim() : '');
        store.views.forEach(function (v) { if (v !== view) { fillIdentityInputs(v); } });
      });
    });
  }

  function fillIdentityInputs(view) {
    if (!view || store.user) { return; }
    var id = store.identity || { name: '', email: '' };
    if (view.nameInput && document.activeElement !== view.nameInput) { view.nameInput.value = id.name || ''; }
    if (view.emailInput && document.activeElement !== view.emailInput) { view.emailInput.value = id.email || ''; }
  }

  function readIdentityFromView(view) {
    if (store.user || !view) { return; }
    var name = view.nameInput ? view.nameInput.value.trim() : (store.identity.name || '');
    var email = view.emailInput ? view.emailInput.value.trim() : (store.identity.email || '');
    saveIdentity(name, email);
    store.views.forEach(function (v) { if (v !== view) { fillIdentityInputs(v); } });
  }

  function showError(view, message) {
    if (!view) { return; }
    if (view.errorEl) {
      view.errorEl.textContent = message || t('chat.error', 'Something went wrong.');
      view.errorEl.hidden = false;
    }
  }

  function clearError(view) {
    if (view && view.errorEl) {
      view.errorEl.textContent = '';
      view.errorEl.hidden = true;
    }
  }

  function setSending(view, on) {
    if (view && view.sendBtn) {
      view.sendBtn.disabled = !!on;
      view.sendBtn.textContent = on ? t('chat.sending', 'Sending…') : t('chat.send', 'Send');
    }
  }

  function formatTime(iso) {
    if (!iso) { return ''; }
    var d = new Date(iso);
    if (isNaN(d.getTime())) { return ''; }
    try {
      var now = new Date();
      var sameDay = d.toDateString() === now.toDateString();
      var time = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
      return sameDay ? time : (d.toLocaleDateString([], { month: 'short', day: 'numeric' }) + ' ' + time);
    } catch (e) {
      return d.toISOString().slice(0, 16).replace('T', ' ');
    }
  }

  function messageNode(m) {
    var type = m.sender_type === 'admin' ? 'admin' : (m.sender_type === 'system' ? 'system' : 'customer');
    var div = document.createElement('div');
    div.className = 'sc-msg ' + type;
    div.setAttribute('data-message-id', m.id);

    var body = document.createElement('div');
    body.className = 'sc-msg-body';
    body.textContent = m.body || '';
    div.appendChild(body);

    var meta = document.createElement('div');
    meta.className = 'sc-msg-meta';
    var who = type === 'admin' ? t('chat.support_agent', 'FedEx Support')
      : (type === 'system' ? t('chat.system', 'Support') : t('chat.you', 'You'));
    meta.textContent = who + (m.created_at ? ' · ' + formatTime(m.created_at) : '');
    div.appendChild(meta);

    return div;
  }

  function renderView(view) {
    if (!view || !view.root) { return; }
    var msgs = store.messages || [];

    if (view.messagesEl) {
      view.messagesEl.innerHTML = '';
      msgs.forEach(function (m) { view.messagesEl.appendChild(messageNode(m)); });
    }
    if (view.emptyEl) { view.emptyEl.hidden = msgs.length > 0; }
    if (view.identityEl) { view.identityEl.hidden = !!store.user; }
    if (!store.user) { fillIdentityInputs(view); }

    var promise = t('chat.promise', "You're chatting with FedEx support — we usually reply within :hours hours.", { hours: store.responseHours });
    if (view.promiseEl) { view.promiseEl.textContent = promise; }
    if (view.promiseShortEl) {
      view.promiseShortEl.textContent = t('chat.promise_short', 'We usually reply within :hours hours.', { hours: store.responseHours });
    }
    if (view.scrollEl) {
      try { view.scrollEl.scrollTop = view.scrollEl.scrollHeight; } catch (e) {}
    }
  }

  function renderAll() {
    store.views.forEach(function (v) { renderView(v); });
    persistCache();
  }

  /* ------------------------------------------------------------------ */
  /* Loading + sending + polling                                         */
  /* ------------------------------------------------------------------ */

  function loadState() {
    if (!endpoints.state) { store.loaded = true; return Promise.resolve(); }
    var url = withQuery(endpoints.state, { token: store.token || '' });
    return request('GET', url).then(function (j) {
      store.loaded = true;
      if (j.response_hours) { store.responseHours = j.response_hours; }
      if (j.conversation) {
        store.conversation = j.conversation;
        store.token = j.conversation.token || store.token || '';
        if (store.token) { safeSet(STORE_TOKEN, store.token); }
        if (!store.tracking && j.conversation.tracking_number) { store.tracking = j.conversation.tracking_number; }
      } else if (store.token) {
        // Stale token (deleted conversation / different account): start fresh on next send.
        store.token = '';
        safeRemove(STORE_TOKEN);
        store.conversation = null;
        store.messages = [];
        store.lastId = 0;
        clearCache();
      }
      if (j.messages && j.messages.length) {
        store.messages = j.messages;
        store.lastId = j.messages[j.messages.length - 1].id;
      }
      if (j.identity && !store.user) {
        var n = j.identity.name || '';
        var e2 = j.identity.email || '';
        if (n || e2) {
          saveIdentity(n || store.identity.name || '', e2 || store.identity.email || '');
        }
      }
      renderAll();
      if (store.conversation) { ensurePolling(); }
    }).catch(function () {
      store.loaded = true;
      renderAll();
    });
  }

  function submitView(view) {
    if (!view || store.pending) { return; }
    var text = view.input ? view.input.value.trim() : '';
    if (!text) { if (view.input) { view.input.focus(); } return; }

    var ident = effectiveIdentity();
    if (!store.user) {
      readIdentityFromView(view);
      ident = effectiveIdentity();
      if (!ident.name || !ident.email) {
        if (view.identityEl) { view.identityEl.hidden = false; }
        showError(view, t('chat.error_identity', 'Please add your name and email so we can reply.'));
        var focusEl = (!ident.name && view.nameInput) ? view.nameInput : view.emailInput;
        if (focusEl) { focusEl.focus(); }
        return;
      }
    }

    store.pending = true;
    setSending(view, true);
    clearError(view);

    var payload = {
      message: text,
      token: store.token || '',
      name: store.user ? '' : ident.name,
      email: store.user ? '' : ident.email
    };
    if (store.tracking) { payload.tracking_number = store.tracking; }

    request('POST', endpoints.send, payload).then(function (j) {
      store.pending = false;
      setSending(view, false);
      if (j.conversation) {
        store.conversation = j.conversation;
        store.token = j.conversation.token || store.token;
        if (store.token) { safeSet(STORE_TOKEN, store.token); }
        if (!store.tracking && j.conversation.tracking_number) { store.tracking = j.conversation.tracking_number; }
      }
      if (j.messages && j.messages.length) {
        store.messages = j.messages;
        store.lastId = j.messages[j.messages.length - 1].id;
      }
      if (j.identity && !store.user) {
        saveIdentity(j.identity.name || store.identity.name || '', j.identity.email || store.identity.email || '');
      }
      store.views.forEach(function (v) { if (v.input) { v.input.value = ''; } });
      renderAll();
      ensurePolling();
      if (view.input) { view.input.focus(); }
    }).catch(function (err) {
      store.pending = false;
      setSending(view, false);
      var msg = (err && err.message) ? err.message : t('chat.error', 'Something went wrong while sending. Please try again.');
      if (err && err.errors && typeof err.errors === 'object') {
        var keys = Object.keys(err.errors);
        if (keys.length) {
          var first = err.errors[keys[0]];
          msg = Array.isArray(first) ? first[0] : String(first);
          if (err.errors.name || err.errors.email) {
            if (view.identityEl) { view.identityEl.hidden = false; }
          }
        }
      }
      showError(view, msg);
    });
  }

  function pollNow() {
    if (!store.token || !endpoints.poll || store.pending) { return; }
    if (typeof document !== 'undefined' && document.visibilityState === 'hidden') { return; }
    var url = withQuery(endpoints.poll, { token: store.token, after: store.lastId || 0 });
    request('GET', url).then(function (j) {
      if (j.response_hours) {
        if (j.response_hours !== store.responseHours) { store.responseHours = j.response_hours; renderAll(); }
      }
      if (j.conversation) {
        store.conversation = j.conversation;
        if (j.conversation.token && j.conversation.token !== store.token) {
          store.token = j.conversation.token;
          safeSet(STORE_TOKEN, store.token);
        }
      }
      var incoming = j.messages || [];
      if (incoming.length) {
        var changed = false;
        incoming.forEach(function (m) {
          var exists = store.messages.some(function (x) { return x.id === m.id; });
          if (!exists) {
            store.messages.push(m);
            if (m.id > store.lastId) { store.lastId = m.id; }
            changed = true;
          }
        });
        if (changed) { renderAll(); }
      }
    }).catch(function () {});
  }

  function ensurePolling() {
    if (store.polling) { return; }
    store.polling = window.setInterval(pollNow, POLL_MS);
  }

  /* ------------------------------------------------------------------ */
  /* Open / close the floating support panel                             */
  /* ------------------------------------------------------------------ */

  function focusInput(view) {
    if (view && view.input) {
      try { view.input.focus(); } catch (e) {}
    }
  }

  function closePanel() {
    var ava = document.getElementById('fxg-support-panel');
    if (ava && ava.getAttribute('data-sc-mode') === 'support') {
      ava.classList.remove('open');
    }
    var standalone = document.getElementById('sc-panel');
    if (standalone) { standalone.classList.remove('open'); }
  }

  function open(prefill) {
    var ava = document.getElementById('fxg-support-panel');
    var view = null;
    var panel = ava;

    if (ava) {
      if (ava.getAttribute('data-sc-mode') !== 'support') {
        ava.innerHTML = supportPanelHtml();
        ava.setAttribute('data-sc-mode', 'support');
        ava.classList.add('open');
        view = makeView(ava);
        view.isAva = true;
        store.views = store.views.filter(function (v) { return !v.isAva; });
        store.views.push(view);
      } else {
        ava.classList.add('open');
        view = store.views.filter(function (v) { return v.isAva; })[0] || null;
      }
    } else {
      panel = document.getElementById('sc-panel');
      if (!panel) {
        panel = document.createElement('div');
        panel.id = 'sc-panel';
        panel.className = 'sc-panel';
        panel.innerHTML = supportPanelHtml();
        document.body.appendChild(panel);
        view = makeView(panel);
        view.isStandalone = true;
        store.views.push(view);
      } else {
        view = store.views.filter(function (v) { return v.isStandalone; })[0] || null;
      }
      panel.classList.add('open');
    }

    if (view) {
      fillIdentityInputs(view);
      if (prefill && view.input && !view.input.value.trim()) {
        view.input.value = String(prefill);
      }
      renderAll();
      focusInput(view);
    }

    if (!store.loaded) {
      loadState().then(function () { ensurePolling(); });
    } else {
      ensurePolling();
      pollNow();
    }
  }

  /* ------------------------------------------------------------------ */
  /* Inline contact form (lookup failure)                                */
  /* ------------------------------------------------------------------ */

  function showContactForm(host, opts) {
    if (!host) { return null; }
    opts = opts || {};
    var prev = host.querySelector('[data-sc-contact]');
    if (prev && prev.parentNode) { prev.parentNode.removeChild(prev); }

    var hours = store.responseHours;
    var query = String(opts.query || '').trim();
    var subject = String(opts.subject || '').trim();
    var tracking = '';
    if (!subject && query) {
      if (/^C-?\d+$/i.test(query)) {
        var ref = /^C-/i.test(query) ? query.toUpperCase() : ('C-' + query);
        subject = t('contact.subject_ticket', 'Support request about ticket :ref', { ref: ref });
      } else if (/^[0-9A-Za-z-]{6,40}$/.test(query) && /\d/.test(query)) {
        subject = t('contact.subject_tracking', 'Help with tracking :tracking', { tracking: query });
        tracking = query;
      } else {
        subject = t('contact.subject_default', 'Support request: :query', { query: query });
      }
    }
    var ident = effectiveIdentity();
    var intro = (opts.fromLookup && query ? t('contact.from_lookup', 'We could not find a match for :query. Send us a message below and we will help.', { query: query }) + ' ' : '')
      + t('contact.intro', 'Send us the details and we will open a support ticket for you. We usually reply within :hours hours.', { hours: hours });

    var wrap = document.createElement('div');
    wrap.className = 'sc-contact';
    wrap.setAttribute('data-sc-contact', '');
    var ticketUrl = endpoints.ticket || '/portal/support/ticket';
    wrap.innerHTML = '' +
      '<h3>' + esc(t('contact.heading', 'Contact support')) + '</h3>' +
      '<p class="sc-contact-intro">' + esc(intro) + '</p>' +
      '<form class="sc-contact-form" method="POST" action="' + esc(ticketUrl) + '" data-sc-contact-form>' +
        '<input type="hidden" name="_token" value="' + esc(cfg.csrf || '') + '">' +
        '<input type="text" name="website" class="sc-hp" tabindex="-1" autocomplete="off" aria-hidden="true">' +
        '<div class="sc-contact-row">' +
          '<label>' + esc(t('contact.name', 'Your name')) + '<input type="text" name="name" value="' + esc(ident.name) + '" autocomplete="name" required maxlength="255"></label>' +
          '<label>' + esc(t('contact.email', 'Email address')) + '<input type="email" name="email" value="' + esc(ident.email) + '" autocomplete="email" required maxlength="255"></label>' +
        '</div>' +
        '<label>' + esc(t('contact.subject', 'Subject')) + '<input type="text" name="subject" value="' + esc(subject) + '" required maxlength="255"></label>' +
        '<label>' + esc(t('contact.tracking', 'Tracking number (optional)')) + '<input type="text" name="tracking_number" value="' + esc(tracking) + '" inputmode="numeric" autocomplete="off" maxlength="40"></label>' +
        '<label>' + esc(t('contact.message', 'What can we help with?')) + '<textarea name="message" rows="4" placeholder="' + esc(t('contact.message_placeholder', 'Tell us what happened…')) + '" required maxlength="5000">' + esc(opts.message || '') + '</textarea></label>' +
        '<div class="sc-contact-actions">' +
          '<button class="btn orange" type="submit" data-sc-contact-submit>' + esc(t('contact.submit', 'Send to support')) + '</button>' +
        '</div>' +
        '<p class="sc-error" data-sc-contact-error role="alert" hidden></p>' +
      '</form>' +
      '<div class="sc-contact-success" data-sc-contact-success role="status" hidden></div>';

    host.appendChild(wrap);

    var form = wrap.querySelector('[data-sc-contact-form]');
    var submitBtn = wrap.querySelector('[data-sc-contact-submit]');
    var errEl = wrap.querySelector('[data-sc-contact-error]');
    var successEl = wrap.querySelector('[data-sc-contact-success]');

    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var fd = new FormData(form);
        var payload = {};
        ['name', 'email', 'subject', 'tracking_number', 'message', 'website'].forEach(function (k) {
          payload[k] = fd.get(k) == null ? '' : String(fd.get(k));
        });
        errEl.hidden = true;
        if (!payload.name || !payload.email || !payload.subject || !payload.message) {
          errEl.textContent = t('contact.error', 'We could not send your message. Please check the fields and try again.');
          errEl.hidden = false;
          return;
        }
        submitBtn.disabled = true;
        submitBtn.textContent = t('contact.submitting', 'Sending…');
        request('POST', ticketUrl, payload).then(function (j) {
          var ref = j.reference || (j.id ? 'C-' + j.id : '');
          var email = payload.email;
          form.hidden = true;
          successEl.hidden = false;
          successEl.innerHTML = '<h4>' + esc(t('contact.success_title', 'Message sent — thank you!')) + '</h4>' +
            '<p>' + esc(t('contact.success', 'Your support request :reference was received. We will reply to :email within :hours hours.', { reference: ref, email: email, hours: store.responseHours })) + '</p>' +
            (ref ? '<span class="sc-ref">' + esc(t('contact.reference', 'Reference: :reference', { reference: ref })) + '</span>' : '');
          successEl.setAttribute('tabindex', '-1');
          try { successEl.focus(); } catch (e) {}
        }).catch(function (err) {
          submitBtn.disabled = false;
          submitBtn.textContent = t('contact.submit', 'Send to support');
          var msg = (err && err.message) ? err.message : t('contact.error', 'We could not send your message. Please check the fields and try again.');
          if (err && err.errors && typeof err.errors === 'object') {
            var keys = Object.keys(err.errors);
            if (keys.length) {
              var first = err.errors[keys[0]];
              msg = Array.isArray(first) ? first[0] : String(first);
            }
          }
          errEl.textContent = msg;
          errEl.hidden = false;
        });
      });
    }

    return wrap;
  }

  /* ------------------------------------------------------------------ */
  /* Boot                                                                */
  /* ------------------------------------------------------------------ */

  function bindOpenButtons() {
    if (bindOpenButtons.bound) { return; }
    bindOpenButtons.bound = true;
    document.addEventListener('click', function (e) {
      var target = e.target;
      var btn = target && target.closest ? target.closest('[data-support-chat-open]') : null;
      if (!btn) { return; }
      e.preventDefault();
      var embedded = document.querySelector('[data-support-chat]');
      if (embedded) {
        try { embedded.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (err) { embedded.scrollIntoView(); }
        var inp = embedded.querySelector('[data-chat-input]');
        if (inp) { window.setTimeout(function () { try { inp.focus(); } catch (err) {} }, 300); }
      } else {
        open();
      }
    });
  }

  function initEmbedded() {
    var roots = document.querySelectorAll('[data-support-chat]');
    Array.prototype.forEach.call(roots, function (root) {
      var view = makeView(root);
      view.isEmbedded = true;
      store.views.push(view);
      var tr = root.getAttribute('data-chat-tracking');
      if (tr && !store.tracking) { store.tracking = String(tr).trim(); }
    });
    if (!store.views.some(function (v) { return v.isEmbedded; })) { return; }
    renderAll();
    loadState().then(function () { ensurePolling(); });
  }

  function boot() {
    bindOpenButtons();
    initEmbedded();
    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'visible') { pollNow(); }
    });
    window.addEventListener('focus', function () { pollNow(); });
  }

  window.FedexSupportChat = {
    open: open,
    close: closePanel,
    showContactForm: showContactForm,
    refresh: function () { pollNow(); }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
