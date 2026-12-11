@extends('layouts.auth')
@section('title', 'Log In')
@section('content')
<div class="login-wrap">
  <h1 class="login-title">Enter your user ID and password to log in</h1>

  <form method="POST" action="{{ ($mode ?? 'customer') === 'admin' ? route('admin.login.post') : (($mode ?? 'customer') === 'staff' ? route('staff.login.post') : route('portal.login.post')) }}" id="login-form" novalidate>
    @csrf

    <label class="f" for="inputUserId">User ID</label>
    <input id="inputUserId" type="text" name="email" value="{{ old('email') }}" autocomplete="username" autofocus>
    <div class="field-note">Your user ID is the email address you registered with.</div>

    <label class="f" for="inputPassword1">Password</label>
    <div class="pw-wrap">
      <input id="inputPassword1" type="password" name="password" autocomplete="current-password">
      <button type="button" class="pw-toggle" id="pw-toggle" aria-controls="inputPassword1">Show Password</button>
    </div>

    <label class="remember-row" for="rememberMyUserIdCheckbox">
      <input id="rememberMyUserIdCheckbox" type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
      <span>Remember my user ID.</span>
    </label>

    <button class="btn fxg-submit login-submit" type="submit" id="login-btn">Log in</button>
  </form>

  <p class="forgot-row">
    <a href="{{ url('/forgot-login-password/en-us') }}">Forgot your user ID or password?</a>
  </p>

  @if(($mode ?? 'customer') === 'customer')
  <div class="login-alt">
    <p>Don&rsquo;t have a FedEx user ID?</p>
    <a class="btn secondary login-create" href="{{ url('/register') }}">Create a user ID</a>
  </div>
  @elseif(($mode ?? 'customer') === 'staff')
  <div class="login-alt">
    <p>Staff accounts are created by an administrator. Customers: <a href="{{ url('/secure-login/en-us') }}">use the customer login</a>.</p>
    <p>Officers sign in here to update shipment scans at <a href="{{ url('/staff/login') }}">{{ url('/staff/login') }}</a>.</p>
  </div>
  @else
  <div class="login-alt">
    <p>Administrator accounts only. Staff officers: <a href="{{ url('/staff/login') }}">{{ url('/staff/login') }}</a> · Customers: <a href="{{ url('/secure-login/en-us') }}">customer login</a>.</p>
  </div>
  @endif

  <div class="login-help">
    <h2>Need help?</h2>
    <p>Contact <a href="/portal/support">Customer Support</a> or call <a href="tel:+18004633339">1.800.GoFedEx (463.3339)</a>.</p>
  </div>
</div>

<script>
(function () {
  var pw = document.getElementById('inputPassword1');
  var toggle = document.getElementById('pw-toggle');
  var form = document.getElementById('login-form');
  toggle.addEventListener('click', function () {
    var show = pw.type === 'password';
    pw.type = show ? 'text' : 'password';
    toggle.textContent = show ? 'Hide Password' : 'Show Password';
    pw.focus();
  });
  form.addEventListener('submit', function (e) {
    var uid = document.getElementById('inputUserId');
    if (!uid.value.trim() || !pw.value) {
      e.preventDefault();
      if (!uid.value.trim()) uid.focus();
      else pw.focus();
    }
  });
})();
</script>
@endsection
