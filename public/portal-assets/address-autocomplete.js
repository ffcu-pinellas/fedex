/*
 * Address autocomplete for the ship / guest-shipping / address-book forms.
 *
 * Attaches to inputs carrying data-address-suggest (the suggestions
 * endpoint URL). Each such input also carries data-group and
 * data-field-key:
 *   data-group      sender | recipient | card | book
 *   data-field-key  address | city | postal
 *
 * Typing fetches suggestions and fills a per-input <datalist>; picking a
 * suggestion fills the whole address group (street, city, state, ZIP,
 * country) and fires input/change so float labels and form sync update.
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

  function formOf(input) {
    return input.closest('form') || document;
  }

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

  var cache = new Map();

  function ensureDatalist(input) {
    // Always a fresh per-input list: server-rendered datalists may be
    // shared between the sender/recipient inputs and must not clash.
    var id = 'addr-ac-' + Math.random().toString(36).slice(2, 10);
    var list = document.createElement('datalist');
    list.id = id;
    document.body.appendChild(list);
    input.setAttribute('list', id);
    return list;
  }

  function fetchSuggestions(input) {
    var endpoint = input.getAttribute('data-address-suggest');
    var fieldKey = input.getAttribute('data-field-key') || 'address';
    var q = (input.value || '').trim();
    if (!endpoint || q.length < 3) { return; }
    var url = endpoint + (endpoint.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(q) + '&field=' + encodeURIComponent(fieldKey);
    fetch(url, { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        var items = (data && data.suggestions) || [];
        var list = ensureDatalist(input);
        var byLabel = {};
        list.innerHTML = '';
        items.forEach(function (item) {
          if (!item.label) { return; }
          var opt = document.createElement('option');
          opt.value = item.label;
          list.appendChild(opt);
          byLabel[item.label] = item;
        });
        cache.set(input, byLabel);
      })
      .catch(function () { /* autocomplete is advisory; manual entry always works */ });
  }

  function init(input) {
    if (input.getAttribute('data-address-suggest-init') === '1') { return; }
    input.setAttribute('data-address-suggest-init', '1');
    var timer = null;
    input.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () { fetchSuggestions(input); }, 250);
    });
    input.addEventListener('focus', function () {
      if ((input.value || '').trim().length >= 3) { fetchSuggestions(input); }
    });
    input.addEventListener('change', function () {
      var byLabel = cache.get(input) || {};
      var item = byLabel[input.value];
      if (item) { applySuggestion(input, item); }
    });
  }

  function initAll(root) {
    (root || document).querySelectorAll('[data-address-suggest]').forEach(init);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(document); });
  } else {
    initAll(document);
  }
})();
