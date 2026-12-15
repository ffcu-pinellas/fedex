/*
 * Address autocomplete, Google-style dropdown.
 *
 * Attaches to inputs carrying data-address-suggest (the suggestions
 * endpoint URL) plus data-group and data-field-key:
 *   data-group      sender | recipient | card | book
 *   data-field-key  address | city | postal
 *
 * Behaviour mirrors Google Places autocomplete:
 * - as you type (>= 3 chars, debounced), a dropdown opens directly under
 *   the field listing matches: bold street line, muted city/state/ZIP
 *   secondary line, matched text highlighted;
 * - ArrowUp/ArrowDown move the highlight, Enter selects, Esc closes,
 *   mouse hover/click/touch select;
 * - selecting fills the whole address group (street, line 2, city,
 *   state, ZIP, country) and fires input/change so float labels and
 *   form state sync update;
 * - requests are debounced, aborted when superseded, and cached per
 *   query in-page — typing stays light on the server.
 *
 * Signed-in forms search the user's address book, past shipments,
 * templates and locations; the public guest endpoint searches locations
 * and map data only. Manual typing always works — picking a suggestion
 * is optional and nothing here blocks typing or submit.
 */
(function () {
  'use strict';

  var FIELD_NAMES = {
    sender:    { address: 'sender_address',    address2: 'sender_address2',    city: 'sender_city',    state: 'sender_state',    postal: 'sender_postal',    country: 'sender_country' },
    recipient: { address: 'recipient_address', address2: 'recipient_address2', city: 'recipient_city', state: 'recipient_state', postal: 'recipient_postal', country: 'recipient_country' },
    card:      { address: 'card_address',      address2: 'card_address2',       city: 'card_city',      state: 'card_state',      postal: 'card_zip',         country: null },
    book:      { address: 'address_line1',     address2: 'address_line2',       city: 'city',           state: 'state',           postal: 'postal',           country: 'country' }
  };

  var PIN_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 21s-7-5.5-7-11a7 7 0 1 1 14 0c0 5.5-7 11-7 11Z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="10" r="2.6" fill="currentColor"/></svg>';

  function injectStyles() {
    if (document.getElementById('addr-ac-styles')) { return; }
    var style = document.createElement('style');
    style.id = 'addr-ac-styles';
    style.textContent = [
      '.addr-ac-dropdown{position:fixed;z-index:9999;background:#fff;border:1px solid #d9d9e3;border-radius:10px;box-shadow:0 10px 32px rgba(43,11,89,.20);max-height:320px;overflow-y:auto;padding:6px 0;font-family:"FedExSans","FedEx Sans",Arial,sans-serif;text-align:left}',
      '.addr-ac-item{display:flex;gap:10px;align-items:flex-start;padding:9px 14px;cursor:pointer;color:#333}',
      '.addr-ac-item.is-active{background:#f3edfb}',
      '.addr-ac-pin{flex:0 0 auto;color:#4d148c;margin-top:2px;line-height:0}',
      '.addr-ac-texts{display:flex;flex-direction:column;min-width:0}',
      '.addr-ac-main{font-size:14px;font-weight:600;color:#1a1a1a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
      '.addr-ac-main b{color:#4d148c;font-weight:700}',
      '.addr-ac-sub{font-size:12.5px;color:#6b6b76;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
      '.addr-ac-status{padding:10px 14px;font-size:13px;color:#6b6b76}'
    ].join('\n');
    document.head.appendChild(style);
  }

  var dropdown = null;
  function ensureDropdown() {
    if (dropdown) { return dropdown; }
    injectStyles();
    dropdown = document.createElement('div');
    dropdown.className = 'addr-ac-dropdown';
    dropdown.setAttribute('role', 'listbox');
    dropdown.hidden = true;
    document.body.appendChild(dropdown);
    return dropdown;
  }

  function formOf(input) { return input.closest('form') || document; }

  function fieldsFor(input, group) {
    var names = FIELD_NAMES[group] || FIELD_NAMES.sender;
    var root = formOf(input);
    var out = {};
    Object.keys(names).forEach(function (key) {
      var name = names[key];
      if (!name) { out[key] = null; return; }
      var els = root.querySelectorAll('[name="' + name + '"]');
      var chosen = null;
      els.forEach(function (el) { if (!chosen && !el.disabled) { chosen = el; } });
      out[key] = chosen || els[0] || null;
    });
    return out;
  }

  function setValue(el, value) {
    if (!el || value === undefined || value === null || value === '') { return; }
    if (el.tagName === 'SELECT') {
      for (var i = 0; i < el.options.length; i++) {
        if (el.options[i].value === value) { el.value = value; break; }
      }
    } else {
      el.value = value;
    }
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function applySuggestion(input, item) {
    if (!item) { return; }
    var group = input.getAttribute('data-group') || 'sender';
    var fields = fieldsFor(input, group);
    // Country first so US/international state controls settle correctly.
    setValue(fields.country, item.country);
    setValue(fields.address, item.address);
    setValue(fields.address2, item.address2);
    setValue(fields.city, item.city);
    setValue(fields.state, item.state);
    setValue(fields.postal, item.postal);
  }

  function mainText(item, fieldKey) {
    if (fieldKey === 'city') { return item.city || item.label || ''; }
    if (fieldKey === 'postal') { return item.postal || item.label || ''; }
    var street = [item.address, item.address2].filter(Boolean).join(' ');
    return street || item.label || '';
  }

  function subText(item, fieldKey) {
    var cityStateZip = [item.city, item.state, item.postal].filter(Boolean).join(' ').trim();
    if (fieldKey === 'city') {
      return [item.address, item.state, item.postal].filter(Boolean).join(', ');
    }
    if (fieldKey === 'postal') {
      return [item.address, item.city, item.state].filter(Boolean).join(', ');
    }
    return cityStateZip;
  }

  function appendHighlighted(parent, text, query) {
    var q = (query || '').trim();
    var lower = String(text).toLowerCase();
    var idx = q ? lower.indexOf(q.toLowerCase()) : -1;
    if (idx === -1) {
      parent.textContent = text;
      return;
    }
    if (idx > 0) { parent.appendChild(document.createTextNode(text.slice(0, idx))); }
    var bold = document.createElement('b');
    bold.textContent = text.slice(idx, idx + q.length);
    parent.appendChild(bold);
    if (idx + q.length < text.length) {
      parent.appendChild(document.createTextNode(text.slice(idx + q.length)));
    }
  }

  var cache = new Map();
  var activeInput = null;

  function place(input) {
    var dd = ensureDropdown();
    var rect = input.getBoundingClientRect();
    dd.style.left = rect.left + 'px';
    dd.style.top = (rect.bottom + 2) + 'px';
    dd.style.width = Math.max(rect.width, 280) + 'px';
  }

  function renderItems(input, items) {
    var dd = ensureDropdown();
    var fieldKey = input.getAttribute('data-field-key') || 'address';
    var query = input.value || '';
    dd.innerHTML = '';
    items.forEach(function (item, i) {
      var row = document.createElement('div');
      row.className = 'addr-ac-item';
      row.setAttribute('role', 'option');
      row.id = 'addr-ac-opt-' + i;
      row.setAttribute('aria-selected', 'false');

      var pin = document.createElement('span');
      pin.className = 'addr-ac-pin';
      pin.innerHTML = PIN_SVG;
      row.appendChild(pin);

      var texts = document.createElement('span');
      texts.className = 'addr-ac-texts';
      var main = document.createElement('span');
      main.className = 'addr-ac-main';
      appendHighlighted(main, mainText(item, fieldKey), fieldKey === 'address' ? query : mainText(item, fieldKey));
      texts.appendChild(main);
      var subValue = subText(item, fieldKey);
      if (subValue) {
        var sub = document.createElement('span');
        sub.className = 'addr-ac-sub';
        sub.textContent = subValue;
        texts.appendChild(sub);
      }
      row.appendChild(texts);

      row.addEventListener('mouseenter', function () { setActive(input, i, false); });
      row.addEventListener('mousedown', function (e) {
        e.preventDefault();
        selectItem(input, item);
      });
      dd.appendChild(row);
    });
    if (items.length) {
      place(input);
      dd.hidden = false;
      input.setAttribute('aria-expanded', 'true');
    } else {
      closeDropdown(input);
    }
  }

  function renderStatus(input, text) {
    var dd = ensureDropdown();
    dd.innerHTML = '';
    var div = document.createElement('div');
    div.className = 'addr-ac-status';
    div.textContent = text;
    dd.appendChild(div);
    place(input);
    dd.hidden = false;
    input.setAttribute('aria-expanded', 'true');
  }

  function closeDropdown(input) {
    if (dropdown) { dropdown.hidden = true; dropdown.innerHTML = ''; }
    if (input) {
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
    }
    if (activeInput === input) { activeInput = null; }
  }

  function setActive(input, index, scroll) {
    if (!dropdown) { return; }
    var rows = dropdown.querySelectorAll('.addr-ac-item');
    if (!rows.length) { return; }
    var next = Math.max(0, Math.min(index, rows.length - 1));
    rows.forEach(function (row, i) {
      row.classList.toggle('is-active', i === next);
      row.setAttribute('aria-selected', i === next ? 'true' : 'false');
    });
    input.setAttribute('aria-activedescendant', rows[next].id);
    if (scroll !== false && rows[next].scrollIntoView) {
      rows[next].scrollIntoView({ block: 'nearest' });
    }
    input.__addrAcIndex = next;
  }

  function selectItem(input, item) {
    applySuggestion(input, item);
    closeDropdown(input);
    // Put the picked value in the field being typed in (Google-style).
    var fieldKey = input.getAttribute('data-field-key') || 'address';
    var value = fieldKey === 'city' ? item.city : (fieldKey === 'postal' ? item.postal : item.address);
    if (value) {
      input.value = value;
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
    // Immediately run that party's real address check (when the form has one)
    // so the user sees Verified — with a one-click "Use verified address" —
    // or an honest unverified/unavailable note right away, instead of only
    // discovering it at submit time. Manual entry is never blocked.
    var group = input.getAttribute('data-group') || 'sender';
    if (group === 'sender' || group === 'recipient') {
      var step = group === 'sender' ? '1' : '2';
      var form = formOf(input);
      var checkBtn = form.querySelector('[data-address-check="' + step + '"]');
      if (checkBtn) {
        setTimeout(function () { checkBtn.click(); }, 60);
      }
    }
  }

  function fetchSuggestions(input, state) {
    var endpoint = input.getAttribute('data-address-suggest');
    var fieldKey = input.getAttribute('data-field-key') || 'address';
    var q = (input.value || '').trim();
    if (!endpoint || q.length < 3) { closeDropdown(input); return; }

    var cacheKey = endpoint + '|' + fieldKey + '|' + q.toLowerCase();
    if (cache.has(cacheKey)) {
      state.items = cache.get(cacheKey);
      state.index = -1;
      renderItems(input, state.items);
      return;
    }

    if (state.controller && state.controller.abort) { state.controller.abort(); }
    var controller = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    state.controller = controller;

    if (!state.items || !state.items.length) { renderStatus(input, 'Searching\u2026'); }

    var url = endpoint + (endpoint.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(q) + '&field=' + encodeURIComponent(fieldKey);
    var opts = { headers: { 'Accept': 'application/json' } };
    if (controller) { opts.signal = controller.signal; }

    fetch(url, opts)
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (document.activeElement !== input) { return; }
        var items = (data && data.suggestions) || [];
        cache.set(cacheKey, items);
        state.items = items;
        state.index = -1;
        renderItems(input, items);
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') { return; }
        closeDropdown(input);
      });
  }

  function init(input) {
    if (input.getAttribute('data-address-suggest-init') === '1') { return; }
    input.setAttribute('data-address-suggest-init', '1');
    input.removeAttribute('list');
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-haspopup', 'listbox');
    input.setAttribute('aria-expanded', 'false');
    if (!input.getAttribute('autocomplete')) { input.setAttribute('autocomplete', 'address-line1'); }

    var state = { items: [], index: -1, controller: null, timer: null };
    input.__addrAcState = state;

    input.addEventListener('input', function () {
      activeInput = input;
      clearTimeout(state.timer);
      state.timer = setTimeout(function () { fetchSuggestions(input, state); }, 300);
    });

    input.addEventListener('focus', function () {
      activeInput = input;
      var q = (input.value || '').trim();
      if (q.length >= 3 && state.items && state.items.length) {
        renderItems(input, state.items);
      }
    });

    input.addEventListener('blur', function () { closeDropdown(input); });

    input.addEventListener('keydown', function (e) {
      var dd = dropdown;
      var isOpen = dd && !dd.hidden && state.items && state.items.length;
      if (e.key === 'ArrowDown' || e.key === 'Down') {
        if (!isOpen) { fetchSuggestions(input, state); return; }
        e.preventDefault();
        setActive(input, (typeof input.__addrAcIndex === 'number' ? input.__addrAcIndex : -1) + 1, true);
      } else if (e.key === 'ArrowUp' || e.key === 'Up') {
        if (!isOpen) { return; }
        e.preventDefault();
        var cur = typeof input.__addrAcIndex === 'number' ? input.__addrAcIndex : 0;
        setActive(input, Math.max(0, cur - 1), true);
      } else if (e.key === 'Enter') {
        if (isOpen && typeof input.__addrAcIndex === 'number' && input.__addrAcIndex >= 0 && state.items[input.__addrAcIndex]) {
          e.preventDefault();
          selectItem(input, state.items[input.__addrAcIndex]);
        }
      } else if (e.key === 'Escape') {
        closeDropdown(input);
      } else if (e.key === 'Tab') {
        closeDropdown(input);
      }
    });
  }

  function initAll(root) {
    (root || document).querySelectorAll('[data-address-suggest]').forEach(init);
  }

  document.addEventListener('mousedown', function (e) {
    if (!dropdown || dropdown.hidden) { return; }
    if (e.target === dropdown || dropdown.contains(e.target)) { return; }
    if (activeInput && e.target === activeInput) { return; }
    closeDropdown(activeInput);
  });
  window.addEventListener('scroll', function () {
    if (activeInput && dropdown && !dropdown.hidden) { place(activeInput); }
  }, true);
  window.addEventListener('resize', function () {
    if (activeInput && dropdown && !dropdown.hidden) { place(activeInput); }
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(document); });
  } else {
    initAll(document);
  }
})();
