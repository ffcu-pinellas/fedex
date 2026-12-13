@extends('layouts.auth')
@section('title', 'Login')
@section('auth-css')
<link rel="stylesheet" href="/portal-assets/fedex-login/styles.css" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="/portal-assets/fedex-login/styles.css"></noscript>
@endsection
@section('content')
<div class="wlgn-wrap">
<wlgn-credentials>
  <h2 id="title" class="fdx-u-align--center">Enter your user ID and password to log in</h2>
  <section>
    <form id="login-form" method="POST" action="{{ ($mode ?? 'customer') === 'admin' ? route('admin.login.post') : (($mode ?? 'customer') === 'staff' ? route('staff.login.post') : route('portal.login.post')) }}" novalidate>
      @csrf
      <fdx-grid gutter="extra-large" class="fdx-u-pt--8 fdx-u-overflow--x-hidden@medium-only fdx-u-overflow--x-hidden@small-only fdx-u-overflow--x-hidden@x-small-only">
        <fdx-grid-row>
          <fdx-grid-item columns="12" id="userIDSubTitle" class="fdx-u-align--center">
            @if(($mode ?? 'customer') === 'customer')
            <wlgn-credentials-create-user-link><a fdxButton="text" id="createUserId" class="fdx-c-button fdx-c-button--text fdx-c-button--responsive" href="{{ url('/register') }}">CREATE A USER ID</a></wlgn-credentials-create-user-link>
            @elseif(($mode ?? 'customer') === 'staff')
            <span class="fdx-u-color--grey-40">Staff accounts are created by an administrator. Customers: <a href="{{ url('/secure-login/en-us') }}">customer login</a></span>
            @else
            <span class="fdx-u-color--grey-40">Administrators only. Staff: <a href="{{ url('/staff/login') }}">staff login</a> · Customers: <a href="{{ url('/secure-login/en-us') }}">customer login</a></span>
            @endif
          </fdx-grid-item>
        </fdx-grid-row>

        <fdx-grid-row position="center">
          <fdx-grid-item columns="12">
            <fdx-form-field>
              <fdx-label id="username_label" for="username">User ID</fdx-label>
              <input autocomplete="username" fdxInput="" id="username" name="email" maxlength="80" minlength="6" type="text" value="{{ old('email') }}" aria-describedby="numCharError invalidCredentials" autofocus>
            </fdx-form-field>
          </fdx-grid-item>
        </fdx-grid-row>

        <fdx-grid-row position="center">
          <fdx-grid-item columns="12">
            <fdx-form-field>
              <fdx-label id="password_label" for="password">Password</fdx-label>
              <input autocomplete="current-password" fdxInput="" id="password" name="password" type="password" aria-describedby="numCharError invalidCredentials">
              <fdx-message status="error" id="numCharError" hidden>Both user ID and password are required to log in.</fdx-message>
              <fdx-message status="error" id="userIdMinLenErr" class="fdx-c-form__message__item fdx-c-form__message__item--error" hidden>User ID must be at least 6 characters.</fdx-message>
              <fdx-message status="error" id="invalidCredentials" @if($errors->any())role="alert"@else hidden @endif>
                @if($errors->any()){{ $errors->first() }}@else Login incorrect. Either the user ID or password combination is incorrect or the account has been locked. Please try again or reset your password.@endif
              </fdx-message>
              <fdx-suffix>
                <button type="button" id="togglePassword" aria-pressed="false" aria-label="SHOW PASSWORD">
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
            <label for="phoneNumberAPP3537405" id="phoneNumberAPP3537405Label" hidden="">Phone Number</label>
            <fdx-grid-row>
              <fdx-grid-item columns="12" class="fdx-u-align--center fdx-o-grid__item--12 fdx-o-grid__item--7@medium" style="text-align:center">
                <fdx-checkbox class="fdx-u-mr--8"><input type="checkbox" id="rememberMe" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}></fdx-checkbox>
                <fdx-label id="remember_label" for="rememberMe">Remember my user ID.</fdx-label>
              </fdx-grid-item>
            </fdx-grid-row>
          </fdx-grid-item>
        </fdx-grid-row>
      </fdx-grid>

      <fdx-button-group align="center" class="fdx-u-pt--8">
        <button fdxButton="" id="login_button" minWidth="" type="submit" class="fdx-c-button fdx-c-button--primary fdx-c-button--full-width fdx-c-button--responsive">Log in</button>
      </fdx-button-group>
    </form>

    <wlgn-forgot-userid>
      <fdx-grid class="fdx-u-pt--8">
        <fdx-grid-row position="center">
          <fdx-grid-item class="fdx-u-align--center">
            <a fdxButton="text" aria-atomic="true" aria-live="assertive" id="requestCode-btn" tabindex="0" class="fdx-c-button fdx-c-button--text fdx-c-button--responsive" href="{{ url('/forgot-login-password/en-us') }}">FORGOT YOUR USER ID OR PASSWORD?</a>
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
        <h4>Need help?</h4>
      </fdx-grid-item>
    </fdx-grid-row>
    <fdx-grid-row position="center">
      <fdx-grid-item class="fdx-u-align--center">
        <a fdxButton="secondary outline" target="_blank" rel="noopener noreferrer" id="support-link" tabindex="0" class="fdx-c-button fdx-c-button--primary-outline fdx-c-button--responsive fdx-u-mb--7" href="/portal/support" aria-label="CUSTOMER SUPPORT">CUSTOMER SUPPORT</a>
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
