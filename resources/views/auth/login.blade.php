@extends('layouts.auth')
@section('title', __('ui.auth.login.login'))
@section('auth-css')
<link rel="stylesheet" href="/portal-assets/fedex-login/styles.css?v=20261214b" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="/portal-assets/fedex-login/styles.css?v=20261214b"></noscript>
@endsection
@section('content')
<div class="wlgn-wrap">
<wlgn-credentials>
  <h2 id="title" class="fdx-u-align--center">{{ __('ui.auth.login.enter_your_user_id_and_password_to_log_in') }}</h2>
  <section>
    <form id="login-form" method="POST" action="{{ ($mode ?? 'customer') === 'admin' ? route('admin.login.post') : (($mode ?? 'customer') === 'staff' ? route('staff.login.post') : route('portal.login.post')) }}" novalidate>
      @csrf
      <fdx-grid gutter="extra-large" class="fdx-u-pt--8 fdx-u-overflow--x-hidden@medium-only fdx-u-overflow--x-hidden@small-only fdx-u-overflow--x-hidden@x-small-only">
        <fdx-grid-row>
          <fdx-grid-item columns="12" id="userIDSubTitle" class="fdx-u-align--center">
            @if(($mode ?? 'customer') === 'customer')
            <wlgn-credentials-create-user-link><a fdxButton="text" id="createUserId" class="fdx-c-button fdx-c-button--text fdx-c-button--responsive" href="{{ url('/register') }}">{{ __('ui.common.actions.create_a_user_id') }}</a></wlgn-credentials-create-user-link>
            @elseif(($mode ?? 'customer') === 'staff')
            <span class="fdx-u-color--grey-40">{{ __('ui.auth.login.staff_accounts_are_created_by_an_administrator') }} <a href="{{ url('/secure-login/en-us') }}">{{ __('ui.auth.login.customer_login') }}</a></span>
            @else
            <span class="fdx-u-color--grey-40">{{ __('ui.auth.login.administrators_only_staff') }} <a href="{{ url('/staff/login') }}">{{ __('ui.auth.login.staff_login') }}</a> · {{ __('ui.auth.login.customers') }} <a href="{{ url('/secure-login/en-us') }}">{{ __('ui.auth.login.customer_login') }}</a></span>
            @endif
          </fdx-grid-item>
        </fdx-grid-row>

        <fdx-grid-row position="center">
          <fdx-grid-item columns="12">
            <fdx-form-field>
              <fdx-label id="username_label" for="username">{{ __('ui.common.fields.user_id') }}</fdx-label>
              <input autocomplete="username" fdxInput="" id="username" name="email" maxlength="80" minlength="6" type="text" value="{{ old('email') }}" aria-describedby="numCharError invalidCredentials" autofocus>
            </fdx-form-field>
          </fdx-grid-item>
        </fdx-grid-row>

        <fdx-grid-row position="center">
          <fdx-grid-item columns="12">
            <fdx-form-field>
              <fdx-label id="password_label" for="password">{{ __('ui.common.fields.password') }}</fdx-label>
              <input autocomplete="current-password" fdxInput="" id="password" name="password" type="password" aria-describedby="numCharError invalidCredentials">
              <fdx-message status="error" id="numCharError" hidden>{{ __('ui.auth.login.both_user_id_and_password_are_required_to_log') }}</fdx-message>
              <fdx-message status="error" id="userIdMinLenErr" class="fdx-c-form__message__item fdx-c-form__message__item--error" hidden>{{ __('ui.auth.login.user_id_must_be_at_least_6_characters') }}</fdx-message>
              <fdx-message status="error" id="invalidCredentials" @if($errors->any())role="alert"@else hidden @endif>
                @if($errors->any()){{ $errors->first() }}@else {{ __('ui.auth.login.login_incorrect_either_the_user_id_or_password') }}@endif
              </fdx-message>
              <fdx-suffix>
                <button type="button" id="togglePassword" aria-pressed="false" aria-label="{{ __('ui.auth.login.show_password') }}">
                  <span id="togglePasswordText">SHOW</span>
                  <ciam-icon key="utility_show" size="2em" color="#007ab7" id="eyeIcon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#007ab7" stroke-width="1.8"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg></ciam-icon>
                </button>
              </fdx-suffix>
            </fdx-form-field>
          </fdx-grid-item>
        </fdx-grid-row>

        <fdx-grid-row position="center">
          <fdx-grid-item columns="12">
            <input aria-describedby="phoneNumberAPP3537405Labels" autocomplete="off" formControlName="phoneNumberAPP3537405" hidden="" id="phoneNumberAPP3537405" maxlength="80" minlength="1" name="phoneNumberAPP3537405" type="text">
            <label for="phoneNumberAPP3537405" id="phoneNumberAPP3537405Label" hidden="">{{ __('ui.common.fields.phone_number') }}</label>
            <fdx-grid-row>
              <fdx-grid-item columns="12" class="fdx-u-align--center">
                <div class="remember-row">
                  <input type="checkbox" id="rememberMe" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                  <label id="remember_label" for="rememberMe">{{ __('ui.auth.login.remember_my_user_id') }}</label>
                </div>
              </fdx-grid-item>
            </fdx-grid-row>
          </fdx-grid-item>
        </fdx-grid-row>
      </fdx-grid>

      <fdx-button-group align="center" class="fdx-u-pt--8">
        <button fdxButton="" id="login_button" minWidth="" type="submit" class="fdx-c-button fdx-c-button--primary fdx-c-button--full-width fdx-c-button--responsive">{{ __('ui.common.actions.log_in') }}</button>
      </fdx-button-group>
    </form>

    <wlgn-forgot-userid>
      <fdx-grid class="fdx-u-pt--8">
        <fdx-grid-row position="center">
          <fdx-grid-item class="fdx-u-align--center">
            <a fdxButton="text" aria-atomic="true" aria-live="assertive" id="requestCode-btn" tabindex="0" class="fdx-c-button fdx-c-button--text fdx-c-button--responsive" href="{{ url('/forgot-login-password/en-us') }}">{{ __('ui.auth.login.forgot_your_user_id_or_password') }}</a>
          </fdx-grid-item>
        </fdx-grid-row>
      </fdx-grid>
    </wlgn-forgot-userid>

    <div id="error-live-region" class="sr-only" aria-live="assertive" aria-atomic="true"></div>
  </section>
</wlgn-credentials>

<wlgn-customer-support>
  <fdx-grid class="fdx-u-pt--16">
    <fdx-grid-row position="center">
      <fdx-grid-item class="fdx-u-align--center">
        <h4>{{ __('ui.common.shared.need_help') }}</h4>
      </fdx-grid-item>
    </fdx-grid-row>
    <fdx-grid-row position="center">
      <fdx-grid-item class="fdx-u-align--center">
        <a fdxButton="secondary outline" target="_blank" rel="noopener noreferrer" id="support-link" tabindex="0" class="fdx-c-button fdx-c-button--primary-outline fdx-c-button--responsive fdx-u-mb--7" href="/portal/support" aria-label="{{ __('ui.common.nav.customer_support') }}">{{ __('ui.common.nav.customer_support') }}</a>
      </fdx-grid-item>
    </fdx-grid-row>
  </fdx-grid>
</wlgn-customer-support>
</div>

<script>
(function () {
  var form = document.getElementById('login-form');
  var uid = document.getElementById('username');
  var pw = document.getElementById('password');
  var toggle = document.getElementById('togglePassword');
  var toggleText = document.getElementById('togglePasswordText');
  var eye = document.getElementById('eyeIcon');
  var errRequired = document.getElementById('numCharError');
  var errMinLen = document.getElementById('userIdMinLenErr');
  var errInvalid = document.getElementById('invalidCredentials');
  var live = document.getElementById('error-live-region');
  var eyeShow = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#007ab7" stroke-width="1.8"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var eyeHide = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#007ab7" stroke-width="1.8"><path d="M17.94 17.94A10.6 10.6 0 0 1 12 19c-7 0-11-7-11-7a17.6 17.6 0 0 1 4.06-4.94M9.9 4.24A9.5 9.5 0 0 1 12 4c7 0 11 7 11 7a18.4 18.4 0 0 1-2.16 3.19M14.12 14.12A3 3 0 1 1 9.88 9.88"/><line x1="2" y1="2" x2="22" y2="22"/></svg>';

  toggle.addEventListener('click', function () {
    var show = pw.type === 'password';
    pw.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
    toggle.setAttribute('aria-label', (show ? 'HIDE' : 'SHOW') + ' PASSWORD');
    toggleText.textContent = show ? 'HIDE' : 'SHOW';
    eye.setAttribute('key', show ? 'utility_hide' : 'utility_show');
    eye.innerHTML = show ? eyeHide : eyeShow;
    pw.focus();
  });

  function clearErrors() {
    errRequired.hidden = true;
    errMinLen.hidden = true;
    if (!live.textContent || errInvalid.hidden) live.textContent = '';
  }
  uid.addEventListener('focus', function () { errInvalid.hidden = true; clearErrors(); });
  pw.addEventListener('focus', function () { errInvalid.hidden = true; clearErrors(); });

  form.addEventListener('submit', function (e) {
    var u = uid.value.trim();
    if (!u || !pw.value) {
      e.preventDefault();
      errRequired.hidden = false;
      live.textContent = errRequired.textContent;
      (!u ? uid : pw).focus();
      return;
    }
    if (u.length < 6) {
      e.preventDefault();
      errMinLen.hidden = false;
      live.textContent = errMinLen.textContent;
      uid.focus();
    }
  });
})();
</script>
@endsection
