@extends('layouts.auth')
@section('title', __('ui.auth.register.fedex_user_id_and_account_registration'))
@section('auth-css')
<link rel="stylesheet" href="/portal-assets/fedex-register/styles.css?v=20261214b">
@endsection
@section('content')
<div style="max-width:760px;margin:0 auto;padding:0 16px">
<reg-app>
  <app-registration-progress>
    <app-progress-bar class="registration-progress-bar" id="progressBar" ariaLabel="{{ __('ui.auth.register.registration_progress') }}" activeStepLabel="{{ __('ui.common.fields.contact_details') }}" style="display:block;margin-bottom:24px">
      <div class="fdx-c-progress" id="progressRoot" role="progressbar" aria-valuemin="1" aria-valuemax="3" aria-valuenow="1" aria-label="{{ __('ui.auth.register.registration_progress') }}" aria-valuetext="Step 1 of 3: Contact details">
        <div class="fdx-c-progress__message" id="progressMsg">{{ __('ui.auth.register.step_1_of_3') }}</div>
        <div class="fdx-c-progress__indicators" aria-hidden="true">
          <span class="progress-button fdx-c-progress__indicators__button fdx-c-progress__indicators__button--active" data-indicator="1"><span class="fdx-c-progress__indicators__button__text">{{ __('ui.common.fields.contact_details') }}</span></span>
          <span class="progress-button fdx-c-progress__indicators__button" data-indicator="2"><span class="fdx-c-progress__indicators__button__text">{{ __('ui.auth.register.account_details') }}</span></span>
          <span class="progress-button fdx-c-progress__indicators__button" data-indicator="3"><span class="fdx-c-progress__indicators__button__text">{{ __('ui.auth.register.complete') }}</span></span>
        </div>
      </div>
    </app-progress-bar>
  </app-registration-progress>

  <div class="wreg-grey-form-wrapper">
    <form id="register-form" method="POST" action="{{ route('portal.register.post') }}" novalidate data-error-step="{{ $errors->has('password') || $errors->has('password_confirmation') ? 2 : 1 }}">
      @csrf
      <input type="hidden" name="name" id="fullName">
      <input type="hidden" name="password_confirmation" id="password_confirmation">

      @if($errors->any())
      <div class="fdx-c-message fdx-c-message--error" role="alert" style="margin-bottom:20px">
        <p><b>{{ __('ui.auth.register.please_check_the_following') }}</b></p>
        <ul style="margin:6px 0 0;padding-left:20px">
          @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
      </div>
      @endif

      {{-- Step 1: Contact details --}}
      <div data-panel="1">
        <h2 class="fdx-c-heading fdx-c-heading--h4 fdx-u-align--center fdx-u-mb--6">{{ __('ui.common.fields.contact_information') }}</h2>

        <fdx-form-field>
          <fdx-label id="email_label" for="email">{{ __('ui.common.fields.email_address') }}</fdx-label>
          <app-email-input identifier="email">
            <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required>
          </app-email-input>
        </fdx-form-field>

        <div class="fdx-o-gridhd">
          <div class="fdx-o-gridhd__row fdx-o-gridhd__row--guttered-medium">
            <div class="fdx-o-gridhd__item--24 fdx-o-gridhd__item--12@medium">
              <fdx-form-field>
                <fdx-label for="first_name">{{ __('ui.common.fields.first_name') }}</fdx-label>
                <input id="first_name" name="first_name" type="text" autocomplete="given-name" value="{{ old('first_name') }}" required>
              </fdx-form-field>
            </div>
            <div class="fdx-o-gridhd__item--24 fdx-o-gridhd__item--12@medium">
              <fdx-form-field>
                <fdx-label for="last_name">{{ __('ui.common.fields.last_name') }}</fdx-label>
                <input id="last_name" name="last_name" type="text" autocomplete="family-name" value="{{ old('last_name') }}" required>
              </fdx-form-field>
            </div>
          </div>
        </div>

        <fdx-form-field>
          <fdx-label for="phone">{{ __('ui.common.fields.phone_number_2') }}</fdx-label>
          <div style="display:flex;gap:10px">
            <select id="countryCallingCode" aria-label="{{ __('ui.auth.register.country_calling_code') }}" style="max-width:150px">
              <option value="+1" selected>+1 (US)</option>
              <option value="+44">+44 (UK)</option>
              <option value="+1">+1 (CA)</option>
              <option value="+52">+52 (MX)</option>
              <option value="+49">+49 (DE)</option>
              <option value="+61">+61 (AU)</option>
              <option value="+81">+81 (JP)</option>
              <option value="+91">+91 (IN)</option>
            </select>
            <input id="phone" name="phone" type="tel" autocomplete="tel" value="{{ old('phone') }}">
          </div>
        </fdx-form-field>

        <fdx-form-field>
          <fdx-label for="address1">{{ __('ui.common.fields.street_address') }}</fdx-label>
          <input id="address1" name="address_line1" type="text" autocomplete="street-address" value="{{ old('address_line1') }}">
        </fdx-form-field>
        <fdx-form-field>
          <fdx-label for="address2">{{ __('ui.auth.register.apartment_suite_etc') }} <span class="fdx-u-fontsize--small">{{ __('ui.auth.register.optional') }}</span></fdx-label>
          <input id="address2" name="address_line2" type="text" value="{{ old('address_line2') }}">
        </fdx-form-field>
        <div class="fdx-o-gridhd__row fdx-o-gridhd__row--guttered-medium" style="display:flex;gap:16px;flex-wrap:wrap">
          <div style="flex:1 1 200px">
            <fdx-form-field>
              <fdx-label for="city">{{ __('ui.common.fields.city_2') }}</fdx-label>
              <input id="city" name="city" type="text" autocomplete="address-level2" value="{{ old('city') }}">
            </fdx-form-field>
          </div>
          <div style="flex:1 1 160px">
            <fdx-form-field>
              <fdx-label for="state">{{ __('ui.common.fields.state_province') }}</fdx-label>
              <input id="state" name="state" type="text" autocomplete="address-level1" value="{{ old('state') }}">
            </fdx-form-field>
          </div>
          <div style="flex:1 1 160px">
            <fdx-form-field>
              <fdx-label for="postal">{{ __('ui.common.fields.zip_postal_code_2') }}</fdx-label>
              <input id="postal" name="postal" type="text" autocomplete="postal-code" value="{{ old('postal') }}">
            </fdx-form-field>
          </div>
        </div>
        <fdx-form-field>
          <fdx-label for="country">{{ __('ui.common.fields.country') }}</fdx-label>
          <select id="country" name="country">
            <option value="US" {{ old('country', 'US') === 'US' ? 'selected' : '' }}>{{ __('ui.common.shared.united_states') }}</option>
            <option value="CA" {{ old('country') === 'CA' ? 'selected' : '' }}>{{ __('ui.common.shared.canada') }}</option>
            <option value="MX" {{ old('country') === 'MX' ? 'selected' : '' }}>{{ __('ui.common.shared.mexico') }}</option>
            <option value="GB" {{ old('country') === 'GB' ? 'selected' : '' }}>{{ __('ui.common.shared.united_kingdom') }}</option>
            <option value="DE" {{ old('country') === 'DE' ? 'selected' : '' }}>{{ __('ui.common.shared.germany') }}</option>
            <option value="AU" {{ old('country') === 'AU' ? 'selected' : '' }}>{{ __('ui.common.shared.australia') }}</option>
            <option value="JP" {{ old('country') === 'JP' ? 'selected' : '' }}>{{ __('ui.common.shared.japan') }}</option>
            <option value="IN" {{ old('country') === 'IN' ? 'selected' : '' }}>{{ __('ui.common.shared.india') }}</option>
          </select>
        </fdx-form-field>

        <div class="action-bar fdx-u-mt--8" style="text-align:center">
          <button type="button" data-next="2" data-test-id="contactFormSubmitButton" id="registerContinue1" class="fdx-c-button fdx-c-button--primary fdx-c-button--full-width fdx-c-button--responsive">{{ __('ui.common.actions.continue') }}</button>
        </div>
      </div>

      {{-- Step 2: Account details --}}
      <div data-panel="2" hidden>
        <h2 class="fdx-c-heading fdx-c-heading--h4 fdx-u-align--center fdx-u-mb--6">{{ __('ui.common.actions.create_a_user_id_2') }}</h2>

        <fdx-form-field>
          <fdx-label id="email2_label" for="emailDisplay">{{ __('ui.common.fields.user_id') }}</fdx-label>
          <input id="emailDisplay" type="email" value="{{ old('email') }}" disabled>
          <div class="fdx-c-form__hint">{{ __('ui.auth.register.by_default_your_email_address_is_your_user_id') }}</div>
        </fdx-form-field>

        <div class="fdx-u-mb--4">
          <fdx-checkbox><input type="checkbox" id="useMyOwnUserId" value="1"></fdx-checkbox>
          <fdx-label for="useMyOwnUserId">{{ __('ui.auth.register.use_a_different_user_id') }}</fdx-label>
        </div>
        <fdx-form-field id="userIdField" hidden>
          <fdx-label id="userId_label" for="userId">{{ __('ui.common.fields.user_id') }}</fdx-label>
          <input id="userId" type="email" autocomplete="username" placeholder="name@example.com">
          <div class="fdx-c-form__hint">{{ __('ui.auth.register.your_user_id_must_be_a_valid_email_address_it') }}</div>
        </fdx-form-field>

        <fdx-form-field>
          <fdx-label id="password_label" for="password">{{ __('ui.common.fields.password') }}</fdx-label>
          <app-password-input identifier="password">
            <input id="password" name="password" type="password" autocomplete="new-password" required>
          </app-password-input>
          <div class="fdx-c-form__hint" id="passwordRules">{{ __('ui.auth.register.your_password_must_be_at_least_8_characters_lo') }}</div>
          <div class="fdx-c-form__hint" id="passwordError" style="color:#b9002b" hidden></div>
        </fdx-form-field>

        <div class="fdx-u-mb--4">
          <fdx-checkbox><input type="checkbox" id="consentMarketing" name="consent_marketing" value="1"></fdx-checkbox>
          <fdx-label for="consentMarketing">{{ __('ui.auth.register.email_me_about_fedex_products_services_and_off') }}</fdx-label>
        </div>
        <div class="fdx-u-mb--4">
          <fdx-checkbox><input type="checkbox" id="terms" name="terms" value="1" required></fdx-checkbox>
          <fdx-label for="terms">{{ __('ui.auth.register.i_agree_to_the_fedex_terms_and_conditions_and') }}</fdx-label>
        </div>

        <div class="action-bar fdx-u-mt--8" style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
          <button type="button" data-back="1" class="fdx-c-button fdx-c-button--tertiary fdx-c-button--responsive">{{ __('ui.common.actions.back') }}</button>
          <button type="button" data-next="3" id="registerContinue2" class="fdx-c-button fdx-c-button--primary fdx-c-button--responsive" style="min-width:280px">{{ __('ui.common.actions.continue') }}</button>
        </div>
      </div>

      {{-- Step 3: Complete / review --}}
      <div data-panel="3" hidden>
        <h2 class="fdx-c-heading fdx-c-heading--h4 fdx-u-align--center fdx-u-mb--6">{{ __('ui.auth.register.review_and_complete') }}</h2>
        <div id="reviewBox" class="fdx-u-mb--6"></div>

        <div class="action-bar fdx-u-mt--8" style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
          <button type="button" data-back="2" class="fdx-c-button fdx-c-button--tertiary fdx-c-button--responsive">{{ __('ui.common.actions.back') }}</button>
          <button type="submit" data-test-id="accountFormSubmitButton" id="registerSubmit" class="fdx-c-button fdx-c-button--primary fdx-c-button--responsive" style="min-width:280px">{{ __('ui.common.actions.create_user_id') }}</button>
        </div>
      </div>
    </form>
  </div>

  <p style="text-align:center;margin-top:24px">{{ __('ui.auth.register.already_have_a_user_id') }} <a href="{{ url('/secure-login/en-us') }}">{{ __('ui.common.actions.log_in') }}</a></p>
</reg-app>
</div>

<script>
(function () {
  var form = document.getElementById('register-form');
  var panels = form.querySelectorAll('[data-panel]');
  var indicators = document.querySelectorAll('[data-indicator]');
  var progressRoot = document.getElementById('progressRoot');
  var progressMsg = document.getElementById('progressMsg');
  var progressBar = document.getElementById('progressBar');
  var stepNames = { 1: '{{ __('ui.common.fields.contact_details') }}', 2: '{{ __('ui.auth.register.account_details') }}', 3: 'Complete' };
  var current = 1;

  function showStep(n) {
    current = n;
    panels.forEach(function (p) { p.hidden = parseInt(p.getAttribute('data-panel'), 10) !== n; });
    indicators.forEach(function (el) {
      var s = parseInt(el.getAttribute('data-indicator'), 10);
      el.classList.toggle('fdx-c-progress__indicators__button--active', s === n);
      el.classList.toggle('fdx-c-progress__indicators__button--complete', s < n);
    });
    progressRoot.setAttribute('aria-valuenow', String(n));
    progressRoot.setAttribute('aria-valuetext', 'Step ' + n + ' of 3: ' + stepNames[n]);
    progressMsg.textContent = 'Step ' + n + ' of 3';
    progressBar.setAttribute('activeStepLabel', stepNames[n]);
    var emailDisplay = document.getElementById('emailDisplay');
    if (emailDisplay) emailDisplay.value = effectiveUserId();
    if (n === 3) buildReview();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function markInvalid(el, bad) { el.style.borderColor = bad ? '#b9002b' : ''; return !bad; }

  function panelValid(n) {
    var ok = true;
    var panel = form.querySelector('[data-panel="' + n + '"]');
    panel.querySelectorAll('[required]').forEach(function (el) {
      if (el.type === 'checkbox') {
        if (!el.checked) { ok = false; el.focus(); }
        return;
      }
      if (el.id === 'password' || el.hidden || el.closest('[hidden]')) return;
      if (!el.value.trim()) ok = markInvalid(el, true);
      else markInvalid(el, false);
    });
    if (n === 1) {
      var em = document.getElementById('email');
      if (em.value.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em.value.trim())) { markInvalid(em, true); ok = false; }
    }
    if (n === 2) {
      var pw = document.getElementById('password').value;
      var err = document.getElementById('passwordError');
      var pwOk = pw.length >= 8 && /[A-Za-z]/.test(pw) && /\d/.test(pw);
      markInvalid(document.getElementById('password'), !pwOk);
      err.hidden = pwOk;
      err.textContent = pwOk ? '' : 'Your password must be at least 8 characters long and include a combination of letters and numbers.';
      if (!pwOk) ok = false;
      if (!document.getElementById('terms').checked) ok = false;
      var toggle = document.getElementById('useMyOwnUserId');
      if (toggle.checked) {
        var uid = document.getElementById('userId');
        var uidOk = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(uid.value.trim());
        markInvalid(uid, !uidOk);
        if (!uidOk) ok = false;
      }
    }
    return ok;
  }

  function effectiveUserId() {
    var toggle = document.getElementById('useMyOwnUserId');
    var uid = document.getElementById('userId').value.trim();
    if (toggle.checked && uid) return uid;
    return document.getElementById('email').value.trim();
  }

  function val(id) { var el = document.getElementById(id); return el ? el.value.trim() : ''; }

  function buildReview() {
    var addr = [val('address1'), val('city'), val('state'), val('postal'), val('country')].filter(Boolean).join(', ');
    var phone = val('phone');
    var html = '' +
      '<p style="margin:0 0 8px"><b>Name:</b> ' + escapeHtml((val('first_name') + ' ' + val('last_name')).trim()) + '</p>' +
      '<p style="margin:0 0 8px"><b>User ID:</b> ' + escapeHtml(effectiveUserId()) + '</p>' +
      (phone ? '<p style="margin:0 0 8px"><b>Phone:</b> ' + escapeHtml(phone) + '</p>' : '') +
      (addr ? '<p style="margin:0 0 8px"><b>Address:</b> ' + escapeHtml(addr) + '</p>' : '') +
      '<p class="fdx-c-form__hint">Check your details, then select <b>Create user ID</b> to finish registration.</p>';
    document.getElementById('reviewBox').innerHTML = html;
  }

  function escapeHtml(s) {
    return s.replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }

  form.querySelectorAll('[data-next]').forEach(function (b) {
    b.addEventListener('click', function () {
      var next = parseInt(b.getAttribute('data-next'), 10);
      if (panelValid(current)) showStep(next);
    });
  });
  form.querySelectorAll('[data-back]').forEach(function (b) {
    b.addEventListener('click', function () { showStep(parseInt(b.getAttribute('data-back'), 10)); });
  });

  document.getElementById('useMyOwnUserId').addEventListener('change', function () {
    var field = document.getElementById('userIdField');
    field.hidden = !this.checked;
    document.getElementById('emailDisplay').value = effectiveUserId();
    if (this.checked) document.getElementById('userId').focus();
  });
  document.getElementById('email').addEventListener('input', function () {
    document.getElementById('emailDisplay').value = effectiveUserId();
  });

  form.addEventListener('submit', function (e) {
    if (current < 3) {
      e.preventDefault();
      if (panelValid(current)) showStep(current + 1);
      return;
    }
    var first = val('first_name'), last = val('last_name');
    document.getElementById('fullName').value = (first + ' ' + last).trim();
    document.getElementById('password_confirmation').value = document.getElementById('password').value;
    var emailEl = document.getElementById('email');
    emailEl.value = effectiveUserId();
    var phoneEl = document.getElementById('phone');
    var code = document.getElementById('countryCallingCode').value;
    if (phoneEl.value.trim() && phoneEl.value.trim().charAt(0) !== '+') {
      phoneEl.value = code + phoneEl.value.trim().replace(/[^\d]/g, '');
    }
    if (!document.getElementById('terms').checked) {
      e.preventDefault();
      showStep(2);
      document.getElementById('terms').focus();
    }
  });

  var errorStep = parseInt(form.getAttribute('data-error-step') || '1', 10);
  showStep(isNaN(errorStep) || errorStep < 1 || errorStep > 3 ? 1 : errorStep);
})();
</script>
@endsection
