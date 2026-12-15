/* FedEx guest shipping — vanilla ES5, no dependencies.
   Part 1: shared page chrome (simplified header nav/search, feedback bubble,
   info-banner close, address-check tooltips, footer toggle, country dial prefix).
   Part 2: 6-step wizard (validation, progress/rail state, public rate quote
   GET /portal/api/quote-public, card formatting, guest mirrors, submit guard). */
(function () {
  'use strict';

  function $(selector, root) { return (root || document).querySelector(selector); }
  function $$(selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); }

  /* ======================================================================
     Part 1 — page chrome (also runs on the confirmation page, no form there)
     ====================================================================== */
  var navToggle = $('[data-guest-nav-toggle]');
  var primaryNav = document.getElementById('guest-primary-nav');
  if (navToggle && primaryNav) {
    navToggle.addEventListener('click', function () {
      var open = !primaryNav.classList.contains('is-open');
      primaryNav.classList.toggle('is-open', open);
      navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      navToggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    });
    primaryNav.addEventListener('click', function (event) {
      if (event.target && event.target.closest && event.target.closest('a')) {
        primaryNav.classList.remove('is-open');
        navToggle.setAttribute('aria-expanded', 'false');
      }
    });
  }

  var searchToggle = $('[data-guest-search-toggle]');
  var searchPanel = document.getElementById('guest-search-panel');
  var searchInput = document.getElementById('guest-site-search');
  function closeSearch() {
    if (!searchPanel || !searchToggle) { return; }
    searchPanel.hidden = true;
    searchToggle.setAttribute('aria-expanded', 'false');
  }
  function openSearch() {
    if (!searchPanel || !searchToggle) { return; }
    searchPanel.hidden = false;
    searchToggle.setAttribute('aria-expanded', 'true');
    if (searchInput) { searchInput.focus(); }
  }
  if (searchToggle && searchPanel) {
    searchToggle.addEventListener('click', function () {
      if (searchPanel.hidden) { openSearch(); } else { closeSearch(); }
    });
  }
  $$('[data-guest-search-close]').forEach(function (button) {
    button.addEventListener('click', function () { closeSearch(); if (searchToggle) { searchToggle.focus(); } });
  });

  var feedbackToggle = $('[data-guest-feedback]');
  var feedbackPanel = document.getElementById('guest-feedback-panel');
  function closeFeedback() {
    if (!feedbackPanel || !feedbackToggle) { return; }
    feedbackPanel.hidden = true;
    feedbackToggle.setAttribute('aria-expanded', 'false');
  }
  if (feedbackToggle && feedbackPanel) {
    feedbackToggle.addEventListener('click', function (event) {
      event.stopPropagation();
      var open = feedbackPanel.hidden;
      feedbackPanel.hidden = !open;
      feedbackToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    $$('[data-guest-feedback-close]').forEach(function (button) {
      button.addEventListener('click', function () { closeFeedback(); if (feedbackToggle) { feedbackToggle.focus(); } });
    });
    document.addEventListener('click', function (event) {
      if (feedbackPanel.hidden) { return; }
      if (feedbackPanel.contains(event.target) || feedbackToggle.contains(event.target)) { return; }
      closeFeedback();
    });
  }

  var bannerClose = $('[data-guest-banner-close]');
  var infoBanner = document.getElementById('guest-info-banner');
  if (bannerClose && infoBanner) {
    bannerClose.addEventListener('click', function () {
      infoBanner.hidden = true;
      var intro = $('.guest-ship__intro');
      if (intro && intro.scrollIntoView) { intro.scrollIntoView({ block: 'start' }); }
    });
  }

  /* Address-check "?" tooltips */
  function closeTooltips(except) {
    $$('[data-tooltip-toggle]').forEach(function (toggle) {
      var tip = document.getElementById(toggle.getAttribute('data-tooltip-toggle'));
      if (!tip || tip === except || tip.hidden) { return; }
      tip.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
    });
  }
  $$('[data-tooltip-toggle]').forEach(function (toggle) {
    var tip = document.getElementById(toggle.getAttribute('data-tooltip-toggle'));
    if (!tip) { return; }
    toggle.addEventListener('click', function (event) {
      event.stopPropagation();
      var open = tip.hidden;
      closeTooltips(tip);
      tip.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    tip.addEventListener('click', function (event) { event.stopPropagation(); });
  });
  document.addEventListener('click', function (event) {
    if (event.target && event.target.closest && event.target.closest('[data-tooltip-toggle]')) { return; }
    closeTooltips(null);
  });
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') { return; }
    closeTooltips(null);
    closeFeedback();
    closeSearch();
    if (primaryNav && primaryNav.classList.contains('is-open')) {
      primaryNav.classList.remove('is-open');
      if (navToggle) { navToggle.setAttribute('aria-expanded', 'false'); navToggle.focus(); }
    }
  });

  /* Footer "Show more about FedEx" toggle */
  var footerToggle = $('[data-guest-footer-toggle]');
  var footerContent = document.getElementById('guest-footer-content');
  var footerLabel = $('[data-footer-toggle-label]');
  if (footerToggle && footerContent) {
    footerToggle.addEventListener('click', function () {
      var open = footerContent.hidden;
      footerContent.hidden = !open;
      footerToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (footerLabel) { footerLabel.textContent = open ? 'Show less about FedEx' : 'Show more about FedEx'; }
    });
  }

  /* Country dial prefix shown inside the phone fields (sender/recipient). */
  var DIAL_CODES = {
    US: '+1', CA: '+1', PR: '+1', GU: '+1', VI: '+1', MX: '+52', GB: '+44', DE: '+49', FR: '+33',
    IT: '+39', ES: '+34', NL: '+31', BE: '+32', CH: '+41', AT: '+43', IE: '+353', PL: '+48',
    SE: '+46', NO: '+47', DK: '+45', FI: '+358', PT: '+351', GR: '+30', CZ: '+420', HU: '+36',
    AU: '+61', NZ: '+64', JP: '+81', KR: '+82', CN: '+86', HK: '+852', TW: '+886', SG: '+65',
    IN: '+91', BR: '+55', AR: '+54', CL: '+56', CO: '+57', PE: '+51', ZA: '+27', AE: '+971',
    SA: '+966', IL: '+972', TR: '+90', EG: '+20', NG: '+234', KE: '+254'
  };
  function syncDialPrefix(countrySelect) {
    if (!countrySelect) { return; }
    var key = countrySelect.name.replace('_country', '');
    var prefix = $('[data-phone-prefix="' + key + '"]');
    if (!prefix) { return; }
    prefix.textContent = DIAL_CODES[countrySelect.value] || '+1';
  }
  $$('select[name$="_country"]').forEach(function (select) {
    syncDialPrefix(select);
    select.addEventListener('change', function () { syncDialPrefix(select); });
  });

  /* ======================================================================
     Part 2 — guest-shipping wizard (only when the form is on the page)
     ====================================================================== */
  var form = document.getElementById('guest-ship-form');
  if (!form) { return; }

  var panels = $$('[data-panel]', form);
  var progress = $$('.guest-progress [data-goto]');
  var railItems = $$('[data-rail-step]');
  var total = panels.length;
  var current = parseInt(form.getAttribute('data-initial-step') || '1', 10) || 1;
  var quoteUrl = form.getAttribute('data-quote-url') || '';
  var cardCapture = form.getAttribute('data-card-capture') === '1';
  var quote = null, quoteServiceId = '', quoteTimer = null, quoteSeq = 0, serviceQuotes = {}, quoteCache = {};
  var cardNumber = null, brand = document.getElementById('guest-card-brand');

  /* Several inputs can share a name (US state select vs international
     State/Province/Region text). Prefer the enabled control; disabled ones are
     not submitted and must never shadow the active value. */
  function fields(name) { return $$('[name="' + name + '"]', form); }
  function field(name) {
    var els = fields(name);
    for (var i = 0; i < els.length; i++) {
      if (!els[i].disabled && els[i].type !== 'hidden') { return els[i]; }
    }
    return els[0] || null;
  }
  function val(name) { var el = field(name); return el ? String(el.value || '').trim() : ''; }
  function num(name) { var v = parseFloat(val(name)); return isNaN(v) ? 0 : v; }
  function chosenService() { return form.querySelector('input[name="service_id"]:checked'); }
  function groupOf(el) { return el && el.closest ? el.closest('.fdx-c-form-group') : null; }

  function setError(name, message) {
    fields(name).forEach(function (el) {
      if (el.type === 'hidden') { return; }
      var group = groupOf(el);
      if (group) { group.classList.add('fdx-c-form-group--is-invalid'); }
      el.setAttribute('aria-invalid', 'true');
    });
    if (name === 'service_id') {
      var list = $('.guest-service-list', form);
      if (list) { list.classList.add('is-invalid'); }
    }
    $$('[data-error-for="' + name + '"]', form).forEach(function (box) { box.textContent = message; box.hidden = false; });
  }
  function clearError(name) {
    fields(name).forEach(function (el) {
      if (el.type === 'hidden') { return; }
      var group = groupOf(el);
      if (group) { group.classList.remove('fdx-c-form-group--is-invalid'); }
      el.removeAttribute('aria-invalid');
    });
    if (name === 'service_id') {
      var list = $('.guest-service-list', form);
      if (list) { list.classList.remove('is-invalid'); }
    }
    $$('[data-error-for="' + name + '"]', form).forEach(function (box) { box.hidden = true; box.textContent = ''; });
  }
  function syncFloat(el) {
    var group = groupOf(el);
    if (group && group.classList.contains('fdx-c-form-group--float-label')) {
      group.classList.toggle('fdx-c-form-group--has-value', String(el.value || '').trim() !== '');
    }
  }

  function msg(name, fallback) {
    var value = form.getAttribute('data-msg-' + name);
    return value !== null && value !== '' ? value : fallback;
  }

  /* ----- state / province: US keeps the select; other countries get free text ----- */
  function syncStateFields() {
    ['sender', 'recipient'].forEach(function (prefix) {
      var country = field(prefix + '_country');
      var us = !country || country.value === 'US';
      var select = form.querySelector('[data-state-select="' + prefix + '"]');
      var text = form.querySelector('[data-state-text="' + prefix + '"]');
      if (select) {
        select.disabled = !us;
        select.required = us;
        $$('[data-state-wrap="' + prefix + '"][data-state-us="1"]', form).forEach(function (wrap) { wrap.hidden = !us; });
      }
      if (text) {
        text.disabled = us;
        text.required = !us;
        $$('[data-state-text-wrap="' + prefix + '"]', form).forEach(function (wrap) { wrap.hidden = us; });
      }
      if (select) { syncFloat(select); }
      if (text) { syncFloat(text); }
    });
  }

  /* ----- itemized price breakdown (Service base + Fuel surcharge + Other fees = Total) ----- */
  function applyBreakdown(q) {
    var b = q && q.breakdown ? q.breakdown : null;
    $$('[data-breakdown-block]', form).forEach(function (el) { el.hidden = !b; });
    $$('[data-breakdown]', form).forEach(function (el) {
      var key = el.getAttribute('data-breakdown');
      if (!b) {
        if (key !== 'fuel-pct') { el.textContent = '\u2014'; }
        return;
      }
      if (key === 'service') { el.textContent = b.service_formatted || ''; }
      else if (key === 'fuel') { el.textContent = b.fuel_surcharge_formatted || ''; }
      else if (key === 'other') { el.textContent = b.other_fees_formatted || ''; }
      else if (key === 'total') { el.textContent = b.total_formatted || ''; }
      else if (key === 'fuel-pct') { el.textContent = b.fuel_pct !== undefined ? '(' + (Math.round(parseFloat(b.fuel_pct) * 100) / 100) + '%)' : ''; }
    });
  }

  /* ----- optional package photos (up to 3; JPG/PNG/WEBP, 5 MB each) ----- */
  var PHOTO_MAX = 3, PHOTO_MAX_BYTES = 5 * 1024 * 1024, PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
  var photoUrls = [];
  function photoInputEl() { return document.getElementById('package_photos'); }
  function photoFiles() {
    var input = photoInputEl();
    return input && input.files ? Array.prototype.slice.call(input.files) : [];
  }
  function photoCountText(count) {
    if (!count) { return msg('photos-none', 'No photos added'); }
    return msg('photos-attached', ':count photo(s) attached').replace(':count', String(count));
  }
  function validatePhotoSelection() {
    var files = photoFiles();
    if (!files.length) { clearError('package_photos'); return true; }
    if (files.length > PHOTO_MAX) {
      setError('package_photos', msg('photos-max', 'You can add up to 3 photos.'));
      return false;
    }
    for (var i = 0; i < files.length; i++) {
      if (files[i].size > PHOTO_MAX_BYTES) {
        setError('package_photos', msg('photo-size', 'Each photo must be 5 MB or smaller.'));
        return false;
      }
      if (PHOTO_TYPES.indexOf(files[i].type) === -1) {
        setError('package_photos', msg('photo-type', 'Photos must be JPG, PNG or WEBP images.'));
        return false;
      }
    }
    clearError('package_photos');
    return true;
  }
  function renderPhotoPreviews() {
    var files = photoFiles();
    photoUrls.forEach(function (url) { try { URL.revokeObjectURL(url); } catch (e) {} });
    photoUrls = [];
    var wrap = document.getElementById('package-photo-previews');
    var review = form.querySelector('[data-review-photos]');
    if (wrap) { wrap.innerHTML = ''; wrap.hidden = files.length === 0; }
    if (review) { review.innerHTML = ''; review.hidden = files.length === 0; }
    files.slice(0, PHOTO_MAX).forEach(function (file, index) {
      var url = URL.createObjectURL(file);
      photoUrls.push(url);
      var makeImg = function (cls) {
        var img = document.createElement('img');
        img.src = url;
        img.alt = 'Package photo ' + (index + 1);
        img.className = cls;
        img.loading = 'lazy';
        return img;
      };
      if (wrap) { wrap.appendChild(makeImg('guest-upload-thumb')); }
      if (review) { review.appendChild(makeImg('guest-review__thumb')); }
    });
  }

  /* ----- C11: draft autosave (guests persist to the session server-side) ----- */
  var draftUrl = form.getAttribute('data-draft-url') || '';
  var draftStatusEl = document.querySelector('[data-draft-status]');
  var draftTimer = null, draftSaving = false;
  function setDraftStatus(text, kind) {
    if (!draftStatusEl) { return; }
    draftStatusEl.textContent = text || '';
    draftStatusEl.classList.toggle('is-error', kind === 'error');
    draftStatusEl.classList.toggle('is-saved', kind === 'saved');
  }
  function collectDraft() {
    var out = {};
    $$('input, select, textarea', form).forEach(function (el) {
      if (!el.name || el.disabled || el.type === 'file' || el.type === 'submit' || el.type === 'button') { return; }
      if (el.name === '_token' || el.name === 'website' || el.name === 'service_card') { return; }
      if (el.name.indexOf('card_') === 0 || el.name === 'saved_card_id') { return; }
      if (el.name === 'package_photos[]') { return; }
      if (el.type === 'checkbox') { out[el.name] = el.checked ? '1' : ''; return; }
      if (el.type === 'radio') { if (el.checked) { out[el.name] = el.value; } return; }
      out[el.name] = el.value;
    });
    return out;
  }
  function saveDraft() {
    if (!draftUrl || draftSaving) { return; }
    var data = collectDraft();
    var hasAny = Object.keys(data).some(function (key) { return String(data[key] === null || data[key] === undefined ? '' : data[key]) !== ''; });
    if (!hasAny) { return; }
    draftSaving = true;
    setDraftStatus(msg('draft-saving', 'Saving\u2026'), 'saving');
    var token = document.querySelector('meta[name="csrf-token"]');
    fetch(draftUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': token ? token.getAttribute('content') : ''
      },
      body: JSON.stringify({ data: data, current_step: current })
    }).then(function (response) {
      if (!response.ok) { throw new Error('draft'); }
      return response.json();
    }).then(function () {
      draftSaving = false;
      setDraftStatus(msg('draft-saved', 'Saved'), 'saved');
    }).catch(function () {
      draftSaving = false;
      setDraftStatus(msg('draft-error', 'Could not save draft. Try again.'), 'error');
    });
  }
  function scheduleDraftSave() {
    clearTimeout(draftTimer);
    draftTimer = setTimeout(saveDraft, 1400);
  }

  /* ----- summaries (rail + review) ----- */
  function joinParts(parts) {
    return parts.filter(function (part) { return part !== '' && part !== null && typeof part !== 'undefined'; }).join(', ');
  }
  function shortAddress(prefix) {
    var locality = [val(prefix + '_city'), val(prefix + '_state'), val(prefix + '_postal')].filter(Boolean).join(' ');
    return joinParts([
      val(prefix + '_name'), val(prefix + '_company'), val(prefix + '_address'),
      val(prefix + '_address2'), val(prefix + '_address3'), locality, val(prefix + '_country')
    ]);
  }
  function packageSummary() {
    var bits = [], contents = field('contents_type');
    if (val('weight_kg')) { bits.push(val('weight_kg') + ' kg'); }
    if (val('packages')) { bits.push(val('packages') + ' package' + (num('packages') === 1 ? '' : 's')); }
    if (val('length_cm') && val('width_cm') && val('height_cm')) {
      bits.push(val('length_cm') + ' \u00d7 ' + val('width_cm') + ' \u00d7 ' + val('height_cm') + ' cm');
    }
    if (contents && contents.selectedIndex >= 0 && contents.value) { bits.push(contents.options[contents.selectedIndex].textContent.trim()); }
    if (num('declared_value') > 0) { bits.push('Declared value $' + val('declared_value')); }
    return bits.join(' \u00b7 ');
  }
  function serviceSummary() {
    var chosen = chosenService();
    if (!chosen) { return ''; }
    var bits = [chosen.getAttribute('data-service-name') || 'Selected service'];
    if (quote && quoteServiceId === chosen.value) {
      bits.push(quote.formatted);
      if (quote.estimated_days) { bits.push('~' + quote.estimated_days + ' business day' + (parseInt(quote.estimated_days, 10) === 1 ? '' : 's')); }
    }
    return bits.join(' \u00b7 ');
  }
  function optionsSummary() {
    var bits = [];
    if (num('insurance_amount') > 0) { bits.push('Insurance $' + val('insurance_amount')); }
    if (num('cod_amount') > 0) { bits.push('COD $' + val('cod_amount')); }
    if (val('delivery_instructions')) { bits.push('Delivery instructions: ' + val('delivery_instructions')); }
    if (val('billing_ref_po')) { bits.push('PO ' + val('billing_ref_po')); }
    if (val('notes')) { bits.push('Notes added'); }
    return bits.join(' \u00b7 ');
  }
  var REVIEW_FALLBACK = { sender: 'Not provided yet', recipient: 'Not provided yet', package: 'Not provided yet', service: 'Not selected yet', options: 'No options selected' };
  function updateSummaries() {
    var values = { sender: shortAddress('sender'), recipient: shortAddress('recipient'), package: packageSummary(), service: serviceSummary(), options: optionsSummary() };
    /* The rail only fills in steps that have been reached (the captured initial
       state shows titles only, no "Not provided yet" placeholders). */
    var railVisible = { sender: current >= 1, recipient: current >= 2, package: current >= 3, service: current >= 4, options: current >= 5 };
    Object.keys(values).forEach(function (key) {
      $$('[data-rail-summary="' + key + '"]', form).forEach(function (el) { el.textContent = railVisible[key] ? values[key] : ''; });
      $$('[data-review="' + key + '"]', form).forEach(function (el) { el.textContent = values[key] || REVIEW_FALLBACK[key] || ''; });
    });
    var photosSummary = photoCountText(photoFiles().length);
    $$('[data-review="photos"]', form).forEach(function (el) { el.textContent = photosSummary; });
    var reviewRate = document.getElementById('guest-review-rate');
    if (reviewRate) { reviewRate.textContent = quote ? quote.formatted : '\u2014'; }
  }

  /* ----- public rate quote (all services cached by inputs + service_id) ----- */
  function updatePriceLabels(radios) {
    radios.forEach(function (radio) {
      var price = form.querySelector('[data-price-for="' + radio.value + '"]');
      if (!price) { return; }
      var q = serviceQuotes[radio.value];
      price.textContent = q && q.formatted ? q.formatted : '';
    });
  }
  function applyQuote() {
    var chosen = chosenService();
    quote = chosen ? (serviceQuotes[chosen.value] || null) : null;
    quoteServiceId = chosen ? chosen.value : '';
    var box = document.getElementById('guest-rate'), hint = document.getElementById('guest-rate-hint');
    if (box) { box.hidden = !quote; }
    if (hint) { hint.hidden = !!quote; }
    if (quote && box) {
      var amount = document.getElementById('guest-rate-amount');
      var service = document.getElementById('guest-rate-service');
      var eta = document.getElementById('guest-rate-eta');
      if (amount) { amount.textContent = quote.formatted; }
      if (service) { service.textContent = quote.service; }
      if (eta) { eta.textContent = quote.estimated_days ? ' \u00b7 ~' + quote.estimated_days + ' business day' + (parseInt(quote.estimated_days, 10) === 1 ? '' : 's') : ''; }
    }
    applyBreakdown(quote);
    updateSummaries();
  }
  function quoteParams(serviceId) {
    var params = new URLSearchParams({
      service_id: serviceId,
      weight_kg: val('weight_kg'),
      packages: val('packages') || '1',
      insurance_amount: val('insurance_amount') || '0'
    });
    ['length_cm', 'width_cm', 'height_cm'].forEach(function (key) { if (val(key) !== '') { params.set(key, val(key)); } });
    return params;
  }
  function refreshQuote() {
    var radios = $$('input[name="service_id"]', form);
    if (!quoteUrl || current < 4 || !radios.length || num('weight_kg') <= 0) {
      serviceQuotes = {};
      updatePriceLabels(radios);
      applyQuote();
      return;
    }
    var seq = ++quoteSeq;
    var pending = radios.filter(function (radio) {
      var key = radio.value + '|' + quoteParams(radio.value).toString();
      if (quoteCache[key]) { serviceQuotes[radio.value] = quoteCache[key]; return false; }
      return true;
    });
    var results = {};
    var finished = function () {
      if (seq !== quoteSeq) { return; }
      serviceQuotes = results;
      radios.forEach(function (radio) {
        var key = radio.value + '|' + quoteParams(radio.value).toString();
        if (quoteCache[key]) { serviceQuotes[radio.value] = quoteCache[key]; }
      });
      updatePriceLabels(radios);
      applyQuote();
    };
    if (!pending.length) { finished(); return; }
    Promise.all(pending.map(function (radio) {
      var params = quoteParams(radio.value);
      var key = radio.value + '|' + params.toString();
      return fetch(quoteUrl + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (response) { return response.ok ? response.json() : null; })
        .then(function (json) {
          if (json && json.formatted) { quoteCache[key] = json; results[radio.value] = json; }
        })
        .catch(function () { /* keep the price blank for this service */ });
    })).then(finished);
  }
  function scheduleQuote() {
    clearTimeout(quoteTimer);
    quoteTimer = setTimeout(function () { if (current >= 4) { refreshQuote(); } }, 400);
  }

  /* ----- step navigation ----- */
  function setProgressState() {
    progress.forEach(function (button) {
      var index = parseInt(button.getAttribute('data-goto'), 10), active = index === current;
      button.classList.toggle('fdx-c-progress__indicators__button--active', active);
      if (active) { button.setAttribute('aria-current', 'step'); } else { button.removeAttribute('aria-current'); }
      button.disabled = index > current;
      if (button.disabled) { button.setAttribute('disabled', 'disabled'); } else { button.removeAttribute('disabled'); }
    });
    railItems.forEach(function (item) {
      var index = parseInt(item.getAttribute('data-rail-step'), 10), isCurrent = index === current;
      item.classList.toggle('fdx-c-card-steps__item--current-step', isCurrent);
      item.classList.toggle('fdx-c-card-steps__item--incomplete-step', !isCurrent);
      item.classList.toggle('guest-rail__item--done', index < current);
    });
  }
  function showStep(step, moveFocus) {
    current = Math.min(total, Math.max(1, parseInt(step, 10) || 1));
    panels.forEach(function (panel) { panel.hidden = parseInt(panel.getAttribute('data-panel'), 10) !== current; });
    setProgressState();
    syncServiceCards();
    syncStateFields();
    updateSummaries();
    if (current >= 4) { refreshQuote(); }
    if (moveFocus) {
      try { window.scrollTo({ top: 0, behavior: 'smooth' }); } catch (e) { window.scrollTo(0, 0); }
      scheduleDraftSave();
    }
  }
  function focusFirstError(panel) {
    if (!panel) { return; }
    var group = panel.querySelector('.fdx-c-form-group--is-invalid');
    var target = group ? group.querySelector('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), select, textarea') : null;
    if (!target) { target = panel.querySelector('[aria-invalid="true"]'); }
    if (target && target.focus) { target.focus(); }
  }

  /* ----- validation ----- */
  function luhnOk(digits) {
    var sum = 0, alternate = false;
    for (var i = digits.length - 1; i >= 0; i--) {
      var digit = parseInt(digits.charAt(i), 10);
      if (isNaN(digit)) { return false; }
      if (alternate) { digit *= 2; if (digit > 9) { digit -= 9; } }
      sum += digit; alternate = !alternate;
    }
    return sum % 10 === 0;
  }
  function validateCard() {
    var ok = true, first = null;
    var number = field('card_number'), expiry = field('card_exp'), cvc = field('card_cvc'), cardName = field('card_name');
    function fail(name, message, el) { setError(name, message); ok = false; first = first || el; }
    if (!number || !expiry || !cvc || !cardName) { return true; }
    var digits = String(number.value || '').replace(/\D/g, '');
    if (digits.length < 13 || digits.length > 19 || !luhnOk(digits)) { fail('card_number', 'Enter a valid card number.', number); } else { clearError('card_number'); }
    var match = String(expiry.value || '').match(/^(\d{2})\s*\/\s*(\d{2})$/);
    if (!match || parseInt(match[1], 10) < 1 || parseInt(match[1], 10) > 12) { fail('card_exp', 'Enter the expiry date as MM / YY.', expiry); }
    else {
      var end = new Date(2000 + parseInt(match[2], 10), parseInt(match[1], 10), 0, 23, 59, 59);
      if (end < new Date()) { fail('card_exp', 'This card has expired.', expiry); } else { clearError('card_exp'); }
    }
    if (String(cvc.value || '').replace(/\D/g, '').length < 3) { fail('card_cvc', 'Enter the 3-digit security code.', cvc); } else { clearError('card_cvc'); }
    if (!String(cardName.value || '').trim()) { fail('card_name', 'Enter the name on the card.', cardName); } else { clearError('card_name'); }
    if (!ok && first && first.offsetParent !== null) { first.focus(); }
    return ok;
  }
  function validatePanel(step) {
    var panel = panels[step - 1];
    if (!panel) { return true; }
    var ok = true, first = null;
    $$('[required]', panel).forEach(function (el) {
      if (el.type === 'radio' || el.type === 'checkbox' || el.disabled) { return; }
      var value = String(el.value || '').trim();
      if (!value) {
        setError(el.name, el.type === 'file' ? 'Please choose a file.' : 'This field is required.');
        ok = false; first = first || el; return;
      }
      if (el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
        setError(el.name, 'Enter a valid email address.'); ok = false; first = first || el; return;
      }
      if (el.type === 'number' && el.getAttribute('min') !== null && !isNaN(parseFloat(value)) && parseFloat(value) < parseFloat(el.getAttribute('min'))) {
        setError(el.name, 'Enter a value of ' + el.getAttribute('min') + ' or more.'); ok = false; first = first || el; return;
      }
      clearError(el.name);
    });
    $$('input[type="email"]', panel).forEach(function (el) {
      var value = String(el.value || '').trim();
      if (value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
        setError(el.name, 'Enter a valid email address.'); ok = false; first = first || el;
      }
    });
    if (step === 3) {
      var type = field('contents_type'), detail = field('contents_detail');
      if (type && detail && type.value === 'other') {
        if (!String(detail.value || '').trim()) { setError('contents_detail', 'Please describe the contents of your package.'); ok = false; first = first || detail; }
        else { clearError('contents_detail'); }
      }
      var photosEl = photoInputEl();
      if (photosEl && photosEl.files && photosEl.files.length) {
        if (!validatePhotoSelection()) { ok = false; first = first || photosEl; }
      } else if (photosEl) {
        clearError('package_photos');
      }
    }
    if (step === 4) {
      if (!chosenService()) { setError('service_id', 'Please choose a service.'); ok = false; first = first || form.querySelector('input[name="service_id"]'); }
      else { clearError('service_id'); }
    }
    if (step === 6 && cardCapture && !validateCard()) { ok = false; }
    if (!ok && first && first.offsetParent !== null) { first.focus(); }
    return ok;
  }

  /* ----- conditional fields / checkboxes ----- */
  function syncContentsOther() {
    var select = field('contents_type'), detail = field('contents_detail');
    if (!select || !detail) { return; }
    var wrap = detail.closest('[data-field]') || detail.closest('.guest-field');
    var show = select.value === 'other';
    if (wrap) { wrap.hidden = !show; }
    if (show) { detail.setAttribute('required', 'required'); detail.setAttribute('aria-required', 'true'); }
    else { detail.removeAttribute('required'); detail.removeAttribute('aria-required'); clearError('contents_detail'); }
  }
  function syncServiceCards() {
    $$('.guest-service-card', form).forEach(function (card) {
      var radio = card.querySelector('input[type="radio"]');
      card.classList.toggle('is-selected', !!(radio && radio.checked));
    });
  }
  var altBilling = field('use_alt_billing'), altNote = document.getElementById('alt-billing-note');
  if (altBilling && altNote) {
    var syncAlt = function () {
      altNote.hidden = !altBilling.checked;
      altBilling.setAttribute('aria-expanded', altBilling.checked ? 'true' : 'false');
    };
    altBilling.addEventListener('change', syncAlt);
    syncAlt();
  }

  /* ----- package photos: previews (up to 3) + review thumbnails ----- */
  var photoInput = photoInputEl();
  if (photoInput) {
    photoInput.addEventListener('change', function () {
      validatePhotoSelection();
      renderPhotoPreviews();
      updateSummaries();
    });
  }

  /* ----- card input formatting + brand ----- */
  function detectBrand(digits) {
    if (/^4/.test(digits)) { return 'Visa'; }
    if (/^(5[1-5]|2[2-7])/.test(digits)) { return 'Mastercard'; }
    if (/^3[47]/.test(digits)) { return 'American Express'; }
    if (/^(6011|65|64[4-9])/.test(digits)) { return 'Discover'; }
    if (/^3(0[0-5]|[68])/.test(digits)) { return 'Diners Club'; }
    return '';
  }
  cardNumber = field('card_number');
  var cardExp = field('card_exp'), cardCvc = field('card_cvc');
  if (cardCapture && cardNumber) {
    cardNumber.addEventListener('input', function () {
      var digits = cardNumber.value.replace(/\D/g, '').slice(0, 19);
      cardNumber.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
      if (brand) { brand.textContent = detectBrand(digits); }
    });
    if (cardExp) {
      cardExp.addEventListener('input', function () {
        var digits = cardExp.value.replace(/\D/g, '').slice(0, 4);
        cardExp.value = digits.length > 2 ? digits.slice(0, 2) + ' / ' + digits.slice(2) : digits;
      });
    }
    if (cardCvc) { cardCvc.addEventListener('input', function () { cardCvc.value = cardCvc.value.replace(/\D/g, '').slice(0, 4); }); }
    if (brand && cardNumber.value) { brand.textContent = detectBrand(cardNumber.value.replace(/\D/g, '')); }
  }

  /* ----- events ----- */
  form.addEventListener('input', function (event) {
    var el = event.target;
    if (!el || !el.name) { return; }
    syncFloat(el);
    if (el.type !== 'file') { clearError(el.name); }
    updateSummaries();
    if (['sender_name', 'sender_email', 'sender_phone'].indexOf(el.name) !== -1) { syncGuestMirrors(); }
    if (['weight_kg', 'packages', 'length_cm', 'width_cm', 'height_cm', 'insurance_amount'].indexOf(el.name) !== -1) { scheduleQuote(); }
    if (el.type !== 'file' && el.name.indexOf('card_') !== 0 && el.name !== 'saved_card_id') { scheduleDraftSave(); }
  });
  form.addEventListener('change', function (event) {
    var el = event.target;
    if (!el || !el.name) { return; }
    syncFloat(el);
    if (el.type !== 'file') { clearError(el.name); }
    if (el.name === 'sender_country' || el.name === 'recipient_country') { syncStateFields(); }
    updateSummaries();
    if (el.name === 'service_id') { syncServiceCards(); applyQuote(); }
    if (el.name === 'contents_type') { syncContentsOther(); }
    if (['weight_kg', 'packages', 'length_cm', 'width_cm', 'height_cm', 'insurance_amount'].indexOf(el.name) !== -1) { refreshQuote(); }
    if (el.type !== 'file' && el.name.indexOf('card_') !== 0 && el.name !== 'saved_card_id') { scheduleDraftSave(); }
  });

  /* Explicit "Save draft" button + guest draft notice. */
  $$('[data-save-draft]').forEach(function (button) {
    button.addEventListener('click', function () {
      clearTimeout(draftTimer);
      saveDraft();
    });
  });
  $$('[data-next]', form).forEach(function (button) {
    button.addEventListener('click', function () {
      var next = parseInt(button.getAttribute('data-next'), 10);
      if (validatePanel(current)) { showStep(next, true); }
    });
  });
  $$('[data-back]', form).forEach(function (button) {
    button.addEventListener('click', function () { showStep(parseInt(button.getAttribute('data-back'), 10), true); });
  });
  progress.forEach(function (button) {
    button.addEventListener('click', function () {
      var target = parseInt(button.getAttribute('data-goto'), 10);
      if (target <= current || validatePanel(current)) { showStep(target, true); }
    });
  });
  // Address check: real US Census validation via the server (advisory only —
  // manual entry always continues; the result never blocks the next step).
  $$('[data-address-check]', form).forEach(function (button) {
    button.addEventListener('click', function () {
      var step = parseInt(button.getAttribute('data-address-check'), 10);
      var prefix = step === 1 ? 'sender' : 'recipient';
      var result = form.querySelector('[data-check-result="' + step + '"]');
      var wrap = button.closest('[data-address-check-wrap]');
      function gset(name, value) {
        if (!value) { return; }
        fields(name).forEach(function (el) {
          if (el.tagName === 'SELECT') {
            for (var i = 0; i < el.options.length; i++) {
              if (el.options[i].value === value) { el.value = value; break; }
            }
          } else {
            el.value = value;
          }
          el.dispatchEvent(new Event('input', { bubbles: true }));
          el.dispatchEvent(new Event('change', { bubbles: true }));
        });
      }
      function show(text, ok, unavailable) {
        if (!result) { return; }
        result.textContent = text;
        result.classList.toggle('is-error', !ok && !unavailable);
        result.style.color = ok ? '#00674f' : (unavailable ? '#666666' : '#b9002b');
        result.style.fontWeight = '600';
      }
      var payload = {
        address: val(prefix + '_address'),
        address2: [val(prefix + '_address2'), val(prefix + '_address3')].filter(Boolean).join(' '),
        city: val(prefix + '_city'),
        state: val(prefix + '_state'),
        postal: val(prefix + '_postal'),
        country: val(prefix + '_country') || 'US'
      };
      if (wrap) {
        var oldApply = wrap.querySelector('[data-apply-standardized]');
        if (oldApply) { oldApply.remove(); }
      }
      if (!payload.address || !payload.city || !payload.state || !payload.postal) {
        show(wrap && wrap.getAttribute('data-msg-incomplete') ? wrap.getAttribute('data-msg-incomplete') : 'Address incomplete \u2014 please complete the required fields above.', false, false);
        return;
      }
      show('Checking address\u2026', true, false);
      if (result) { result.style.color = '#4d148c'; }
      var tokenEl = form.querySelector('input[name="_token"]');
      fetch(button.getAttribute('data-check-url') || '/portal/ship/guest/address-check', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': tokenEl ? tokenEl.value : '' },
        body: JSON.stringify(payload)
      }).then(function (r) { return r.json(); }).then(function (res) {
        var ok = res.status === 'verified';
        if (ok) {
          show((wrap && wrap.getAttribute('data-msg-verified') ? wrap.getAttribute('data-msg-verified') : 'Address check complete \u2014 address verified.') + (res.matched_address ? ' USPS-standardized: ' + res.matched_address : ''), true, false);
          if (res.standardized && wrap) {
            var apply = document.createElement('button');
            apply.type = 'button';
            apply.className = 'guest-address-check__apply';
            apply.setAttribute('data-apply-standardized', '1');
            apply.textContent = 'Use verified address';
            apply.addEventListener('click', function () {
              var s = res.standardized;
              gset(prefix + '_country', s.country);
              gset(prefix + '_address', s.address);
              gset(prefix + '_city', s.city);
              gset(prefix + '_state', s.state);
              gset(prefix + '_postal', s.postal);
              apply.remove();
              show('Verified address applied.', true, false);
            });
            wrap.appendChild(apply);
          }
        } else {
          show(res.message || 'Address could not be verified \u2014 you can still continue with manual entry.', false, res.status === 'unavailable');
        }
      }).catch(function () {
        show('Address verification is unavailable right now \u2014 you can still continue with the address as entered.', false, true);
      });
    });
  });

  function syncGuestMirrors() {
    var mirrors = { guest_name: 'sender_name', guest_email: 'sender_email', guest_phone: 'sender_phone' };
    Object.keys(mirrors).forEach(function (guestField) {
      var hidden = field(guestField);
      if (hidden) { hidden.value = val(mirrors[guestField]); }
    });
  }

  form.addEventListener('submit', function (event) {
    if (current < total) {
      event.preventDefault();
      if (validatePanel(current)) { showStep(current + 1, true); }
      return;
    }
    for (var step = 1; step <= total; step++) {
      if (!validatePanel(step)) {
        event.preventDefault();
        showStep(step, true);
        focusFirstError(panels[step - 1]);
        return;
      }
    }
    syncGuestMirrors();
    var submit = document.getElementById('guest-submit');
    if (submit) {
      submit.disabled = true;
      submit.setAttribute('aria-busy', 'true');
      var title = submit.querySelector('.fdx-c-button__title');
      if (title) { title.textContent = 'Processing\u2026'; }
    }
  });

  /* ----- init ----- */
  $$('input, select, textarea', form).forEach(function (el) { syncFloat(el); });
  syncContentsOther();
  syncStateFields();
  syncServiceCards();
  syncGuestMirrors();
  applyBreakdown(null);
  var serverErrorsRaw = form.getAttribute('data-server-errors') || '';
  if (serverErrorsRaw) {
    try {
      var serverErrors = JSON.parse(serverErrorsRaw);
      var mirrored = { guest_name: 'sender_name', guest_email: 'sender_email', guest_phone: 'sender_phone' };
      Object.keys(serverErrors).forEach(function (name) {
        var target = mirrored[name] || name;
        var messages = serverErrors[name];
        if (messages && messages.length) { setError(target, messages[0]); }
      });
    } catch (e) { /* ignore malformed error payload */ }
  }
  showStep(current, false);
})();
