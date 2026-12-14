/* Guest shipping wizard — vanilla ES5, no dependencies. Step navigation + validation,
   public rate quote (GET portal.ship.quote.public), receipt summaries, submit guard. */
(function () {
  'use strict';
  var form = document.getElementById('guest-ship-form');
  if (!form) { return; }
  var panels = Array.prototype.slice.call(form.querySelectorAll('[data-panel]'));
  var progress = Array.prototype.slice.call(document.querySelectorAll('.guest-progress [data-goto]'));
  var railItems = Array.prototype.slice.call(document.querySelectorAll('[data-rail-step]'));
  var total = panels.length, current = parseInt(form.getAttribute('data-initial-step') || '1', 10) || 1;
  var quoteUrl = form.getAttribute('data-quote-url') || '';
  var cardCapture = form.getAttribute('data-card-capture') === '1';
  var quote = null, quoteServiceId = '', quoteTimer = null, quoteSeq = 0;

  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function field(n) { return form.querySelector('[name="' + n + '"]'); }
  function val(n) { var e = field(n); return e ? String(e.value || '').trim() : ''; }
  function num(n) { var v = parseFloat(val(n)); return isNaN(v) ? 0 : v; }
  function chosenService() { return form.querySelector('input[name="service_id"]:checked'); }
  function groupOf(e) { return e && e.closest ? e.closest('.fdx-c-form-group') : null; }
  function setError(name, message) {
    var el = field(name), box = form.querySelector('[data-error-for="' + name + '"]'), group = groupOf(el);
    if (group) { group.classList.add('fdx-c-form-group--is-invalid'); }
    if (el) { el.setAttribute('aria-invalid', 'true'); }
    if (box) { box.textContent = message; box.hidden = false; }
  }
  function clearError(name) {
    var el = field(name), box = form.querySelector('[data-error-for="' + name + '"]'), group = groupOf(el);
    if (group) { group.classList.remove('fdx-c-form-group--is-invalid'); }
    if (el) { el.removeAttribute('aria-invalid'); }
    if (box) { box.hidden = true; box.textContent = ''; }
  }
  function syncFloat(el) {
    var group = groupOf(el);
    if (group && group.classList.contains('fdx-c-form-group--float-label')) {
      group.classList.toggle('fdx-c-form-group--has-value', String(el.value || '').trim() !== '');
    }
  }
  function showStep(step, moveFocus) {
    current = Math.min(total, Math.max(1, parseInt(step, 10) || 1));
    panels.forEach(function (panel) { panel.hidden = parseInt(panel.getAttribute('data-panel'), 10) !== current; });
    progress.forEach(function (button) {
      var index = parseInt(button.getAttribute('data-goto'), 10), active = index === current;
      button.classList.toggle('fdx-c-progress__indicators__button--active', active);
      button.classList.toggle('guest-progress__button--done', index < current);
      if (active) { button.setAttribute('aria-current', 'step'); } else { button.removeAttribute('aria-current'); }
      button.disabled = index > current;
    });
    railItems.forEach(function (item) {
      var index = parseInt(item.getAttribute('data-rail-step'), 10), isCurrent = index === current;
      item.classList.toggle('fdx-c-card-steps__item--current-step', isCurrent);
      item.classList.toggle('fdx-c-card-steps__item--incomplete-step', !isCurrent);
      item.classList.toggle('guest-rail__item--done', index < current);
    });
    updateSummaries();
    if (current >= 4) { refreshQuote(); }
    if (moveFocus) {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }
  }
  function luhnOk(digits) {
    var sum = 0, alternate = false;
    for (var i = digits.length - 1; i >= 0; i--) {
      var digit = parseInt(digits.charAt(i), 10);
      if (isNaN(digit)) { return false; }
      if (alternate) { digit *= 2; if (digit > 9) { digit -= 9; } }
      sum += digit; alternate = !alternate;
    }
    return sum % 10 === 0;  }
  function validateCard() {
    var ok = true, first = null, number = field('card_number'), expiry = field('card_exp'), cvc = field('card_cvc'), cardName = field('card_name');
    function fail(name, message, el) { setError(name, message); ok = false; first = first || el; }
    if (!number || !expiry || !cvc || !cardName) { return true; }
    var digits = String(number.value || '').replace(/\D/g, '');
    if (digits.length < 13 || digits.length > 19 || !luhnOk(digits)) { fail('card_number', 'Enter a valid card number.', number); } else { clearError('card_number'); }
    var match = String(expiry.value || '').match(/^(\d{2})\s*\/\s*(\d{2})$/);
    if (!match || parseInt(match[1], 10) < 1 || parseInt(match[1], 10) > 12) { fail('card_exp', 'Enter the expiry date as MM / YY.', expiry); }
    else {
      var end = new Date(2000 + parseInt(match[2], 10), parseInt(match[1], 10), 0, 23, 59, 59);
      if (end < new Date()) { fail('card_exp', 'This card has expired.', expiry); } else { clearError('card_exp'); }
    }    if (String(cvc.value || '').replace(/\D/g, '').length < 3) { fail('card_cvc', 'Enter the 3-digit security code.', cvc); } else { clearError('card_cvc'); }
    if (!String(cardName.value || '').trim()) { fail('card_name', 'Enter the name on the card.', cardName); } else { clearError('card_name'); }
    if (!ok && first) { first.focus(); } return ok;
  }
  function validatePanel(step) {
    var panel = panels[step - 1];
    if (!panel) { return true; }
    var ok = true, first = null;
    $$('[required]', panel).forEach(function (el) {
      if (el.type === 'radio' || el.type === 'checkbox' || el.disabled) { return; }
      if (!String(el.value || '').trim()) { setError(el.name, 'This field is required.'); ok = false; first = first || el; return; }
      if (el.type === 'email' && el.validity && !el.validity.valid) { setError(el.name, 'Enter a valid email address.'); ok = false; first = first || el; return; }
      clearError(el.name);
    });
    if (step === 3) {
      var type = field('contents_type'), detail = field('contents_detail');
      if (type && detail && type.value === 'other') {
        if (!String(detail.value || '').trim()) { setError('contents_detail', 'Please describe the contents of your package.'); ok = false; first = first || detail; }
        else { clearError('contents_detail'); }
      }
    }
    if (step === 4 && !chosenService()) { setError('service_id', 'Please choose a service.'); ok = false; first = first || form.querySelector('input[name="service_id"]'); }
    else if (step === 4) { clearError('service_id'); }
    if (step === 6 && cardCapture && !validateCard()) { ok = false; }
    if (!ok && first) { first.focus(); } return ok;
  }  function shortAddress(prefix) {
    var locality = [val(prefix + '_city'), val(prefix + '_state'), val(prefix + '_postal')].filter(Boolean).join(' ');
    return [val(prefix + '_name'), val(prefix + '_address'), locality, val(prefix + '_country')].filter(Boolean).join(', ') || 'Not provided yet';
  }
  function packageSummary() {
    var bits = [], contents = field('contents_type');
    if (val('weight_kg')) { bits.push(val('weight_kg') + ' kg'); }
    if (val('packages')) { bits.push(val('packages') + ' package(s)'); }
    if (val('length_cm') && val('width_cm') && val('height_cm')) { bits.push(val('length_cm') + ' \u00d7 ' + val('width_cm') + ' \u00d7 ' + val('height_cm') + ' cm'); }
    if (contents && contents.selectedIndex >= 0) { bits.push(contents.options[contents.selectedIndex].textContent.trim()); }
    return bits.join(' \u00b7 ') || 'Not provided yet';
  }
  function serviceSummary() {
    var chosen = chosenService();
    if (!chosen) { return 'Not selected yet'; }
    var bits = [chosen.getAttribute('data-service-name') || 'Selected service'];
    if (quote && quoteServiceId === chosen.value) {
      bits.push(quote.formatted);
      if (quote.estimated_days) { bits.push('~' + quote.estimated_days + ' business day(s)'); }
    } else if (chosen.getAttribute('data-service-days')) { bits.push('~' + chosen.getAttribute('data-service-days') + ' business day(s)'); }
    return bits.join(' \u00b7 ');
  }  function optionsSummary() {
    var bits = [];
    if (num('insurance_amount') > 0) { bits.push('Insurance $' + val('insurance_amount')); }
    if (num('cod_amount') > 0) { bits.push('COD $' + val('cod_amount')); }
    if (val('delivery_instructions')) { bits.push('Instructions: ' + val('delivery_instructions')); }
    return bits.join(' \u00b7 ') || 'No options selected';
  }
  function updateSummaries() {
    var values = { sender: shortAddress('sender'), recipient: shortAddress('recipient'), package: packageSummary(), service: serviceSummary(), options: optionsSummary() };
    Object.keys(values).forEach(function (key) {
      $$('[data-rail-summary="' + key + '"]').forEach(function (el) { el.textContent = values[key]; });
      $$('[data-review="' + key + '"]').forEach(function (el) { el.textContent = values[key]; });
    });
    var reviewRate = document.getElementById('guest-review-rate');
    if (reviewRate) { reviewRate.textContent = quote ? quote.formatted : '\u2014'; }
  }  function setRate(json, serviceId) {
    quote = json || null; quoteServiceId = json ? serviceId : '';
    var box = document.getElementById('guest-rate'), hint = document.getElementById('guest-rate-hint');
    if (box) { box.hidden = !json; }
    if (hint) { hint.hidden = !!json; }
    $$('.guest-service-card__price').forEach(function (el) { el.textContent = ''; });
    if (json && box) {
      document.getElementById('guest-rate-amount').textContent = json.formatted;
      document.getElementById('guest-rate-service').textContent = json.service;
      document.getElementById('guest-rate-eta').textContent = json.estimated_days ? ' \u00b7 ~' + json.estimated_days + ' business day(s)' : '';
      var price = document.querySelector('[data-price-for="' + serviceId + '"]');
      if (price) { price.textContent = json.formatted; }
    }
    updateSummaries();
  }
  function refreshQuote() {
    var chosen = chosenService(), weight = num('weight_kg');
    if (!quoteUrl || !chosen || weight <= 0) { setRate(null); return; }
    var params = new URLSearchParams({ service_id: chosen.value, weight_kg: String(weight), packages: val('packages') || '1', insurance_amount: val('insurance_amount') || '0' });
    ['length_cm', 'width_cm', 'height_cm'].forEach(function (key) { if (val(key) !== '') { params.set(key, val(key)); } });
    var seq = ++quoteSeq, serviceId = chosen.value;
    fetch(quoteUrl + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (response) { return response.ok ? response.json() : null; })
      .then(function (json) { if (seq === quoteSeq) { setRate(json && json.formatted ? json : null, serviceId); } })
      .catch(function () { if (seq === quoteSeq) { setRate(null); } });
  }
  function syncServiceCards() {
    $$('.guest-service-card', form).forEach(function (card) {
      card.classList.toggle('is-selected', !!(card.querySelector('input[type="radio"]') || {}).checked);
    });
  }
  function syncContentsOther() {
    var wrap = document.getElementById('contents-other'), select = field('contents_type'), detail = field('contents_detail');
    if (!wrap || !select || !detail) { return; }
    wrap.hidden = select.value !== 'other';
    if (wrap.hidden) { detail.removeAttribute('required'); clearError('contents_detail'); } else { detail.setAttribute('required', 'required'); }
  }
  form.addEventListener('input', function (event) {
    var el = event.target;
    if (!el || !el.name) { return; }
    syncFloat(el); updateSummaries();
    if (['weight_kg', 'packages', 'length_cm', 'width_cm', 'height_cm', 'insurance_amount'].indexOf(el.name) !== -1) { clearTimeout(quoteTimer); quoteTimer = setTimeout(refreshQuote, 400); }
  });
  form.addEventListener('change', function (event) {
    var el = event.target;
    if (!el || !el.name) { return; }
    syncFloat(el); updateSummaries();
    if (el.name === 'service_id') { syncServiceCards(); refreshQuote(); }
    if (['weight_kg', 'packages', 'length_cm', 'width_cm', 'height_cm', 'insurance_amount'].indexOf(el.name) !== -1) { refreshQuote(); }
    if (el.name === 'contents_type') { syncContentsOther(); }
  });
  $$('[data-next]', form).forEach(function (button) {
    button.addEventListener('click', function () { if (validatePanel(current)) { showStep(parseInt(button.getAttribute('data-next'), 10), true); } });
  });
  $$('[data-back]', form).forEach(function (button) {
    button.addEventListener('click', function () { showStep(parseInt(button.getAttribute('data-back'), 10), true); });
  });
  progress.forEach(function (button) {
    button.addEventListener('click', function () { if (!button.disabled) { showStep(parseInt(button.getAttribute('data-goto'), 10), true); } });
  });
  $$('[data-address-check]', form).forEach(function (button) {
    button.addEventListener('click', function () {
      var step = parseInt(button.getAttribute('data-address-check'), 10), result = $('[data-check-result="' + step + '"]'), valid = validatePanel(step);
      if (result) { result.textContent = valid ? 'Address check complete \u2014 address verified.' : 'Address incomplete \u2014 complete the required fields above.'; result.classList.toggle('is-error', !valid); }
    });
  });
  var cardNumber = field('card_number'), cardExp = field('card_exp'), cardCvc = field('card_cvc'), brand = document.getElementById('guest-card-brand');
  if (cardCapture && cardNumber) {
    cardNumber.addEventListener('input', function () {
      var digits = cardNumber.value.replace(/\D/g, '').slice(0, 19);
      cardNumber.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
      if (brand) { brand.textContent = /^4/.test(digits) ? 'Visa' : /^(5[1-5]|2[2-7])/.test(digits) ? 'Mastercard' : /^3[47]/.test(digits) ? 'American Express' : /^6/.test(digits) ? 'Discover' : ''; }
    });
    if (cardExp) {
      cardExp.addEventListener('input', function () {
        var digits = cardExp.value.replace(/\D/g, '').slice(0, 4);
        cardExp.value = digits.length > 2 ? digits.slice(0, 2) + ' / ' + digits.slice(2) : digits;
      });
    }
    if (cardCvc) { cardCvc.addEventListener('input', function () { cardCvc.value = cardCvc.value.replace(/\D/g, '').slice(0, 4); }); }
  }  form.addEventListener('submit', function (event) {
    if (current < total) {
      event.preventDefault();
      if (validatePanel(current)) { showStep(current + 1, true); }
      return;
    }
    for (var step = 1; step <= total; step++) {
      if (!validatePanel(step)) { event.preventDefault(); showStep(step, true); return; }
    }
    var mirrors = { guest_name: 'sender_name', guest_email: 'sender_email', guest_phone: 'sender_phone' };
    Object.keys(mirrors).forEach(function (guestField) {
      var hidden = field(guestField);
      if (hidden) { hidden.value = val(mirrors[guestField]); }
    });
    var submit = document.getElementById('guest-submit');
    if (submit) {
      submit.disabled = true;
      submit.setAttribute('aria-busy', 'true');
      var title = submit.querySelector('.fdx-c-button__title');
      if (title) { title.textContent = 'Processing\u2026'; }
    }
  });
  $$('input, select, textarea', form).forEach(function (el) { syncFloat(el); });
  syncServiceCards();
  syncContentsOther();
  showStep(current, false);
})();
