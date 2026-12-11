@extends('layouts.auth')
@section('title', 'FedEx user ID and account registration')
@section('content')
<h1 class="login-title">Create your user ID</h1>
<p class="sub">Register in three short steps so you can ship, track and manage deliveries.</p>

<div class="steps" aria-label="Registration steps">
  <div class="step active" data-dot="1"><span class="dot">1</span> Account</div><div class="barline"></div>
  <div class="step" data-dot="2"><span class="dot">2</span> Your details</div><div class="barline"></div>
  <div class="step" data-dot="3"><span class="dot">3</span> Review</div>
</div>

<form method="POST" action="{{ route('portal.register.post') }}" id="reg-form" novalidate>
  @csrf

  <div class="reg-step show" data-panel="1">
    <label class="f" for="email">Email address</label>
    <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" autofocus>
    <div class="field-err" id="err-email">Please enter a valid email address.</div>
    <label class="f">Account type</label>
    <div class="radio-row">
      <label><input type="radio" name="account_type" value="personal" checked> Personal</label>
      <label><input type="radio" name="account_type" value="business"> Business</label>
    </div>
    <div class="reg-nav">
      <button class="btn fxg-submit" type="button" id="reg-next1">Continue</button>
    </div>
  </div>

  <div class="reg-step" data-panel="2">
    <label class="f" for="name">Full name</label>
    <input id="name" type="text" name="name" value="{{ old('name') }}" autocomplete="name">
    <label class="f" for="phone">Phone (optional)</label>
    <input id="phone" type="text" name="phone" value="{{ old('phone') }}" autocomplete="tel">
    <label class="f" for="password">Password</label>
    <div class="pw-wrap">
      <input id="password" type="password" name="password" autocomplete="new-password">
      <button type="button" class="pw-toggle" id="pw-toggle">Show Password</button>
    </div>
    <div class="field-note">Use at least 8 characters.</div>
    <label class="f" for="password_confirmation">Confirm password</label>
    <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password">
    <div class="field-err" id="err-step2">Please enter your name and a password of at least 8 characters that matches the confirmation.</div>
    <div class="reg-nav">
      <button class="btn secondary" type="button" data-back="1">Back</button>
      <button class="btn fxg-submit" type="button" id="reg-next2">Continue</button>
    </div>
  </div>

  <div class="reg-step" data-panel="3">
    <dl class="review-box">
      <dt>Email</dt><dd id="rev-email">—</dd>
      <dt>Account type</dt><dd id="rev-type">Personal</dd>
      <dt>Name</dt><dd id="rev-name">—</dd>
      <dt>Phone</dt><dd id="rev-phone">—</dd>
    </dl>
    <label style="display:flex;gap:9px;align-items:flex-start;font-size:14px;color:#333">
      <input type="checkbox" name="terms" required style="margin-top:3px">
      <span>I agree to the terms and conditions of this service.</span>
    </label>
    <div class="reg-nav">
      <button class="btn secondary" type="button" data-back="2">Back</button>
      <button class="btn fxg-submit" type="submit">Create Account</button>
    </div>
  </div>
</form>

<div class="auth-alt">
  Already have an account? <a href="{{ url('/secure-login/en-us') }}">Log in</a>
</div>

<script>
(function () {
  var form = document.getElementById('reg-form');
  function val(id) { var el = document.getElementById(id); return el ? el.value.trim() : ''; }
  function showStep(n) {
    document.querySelectorAll('.reg-step').forEach(function (p) { p.classList.toggle('show', p.getAttribute('data-panel') == n); });
    document.querySelectorAll('.step').forEach(function (s) {
      var d = parseInt(s.getAttribute('data-dot'), 10);
      s.classList.toggle('active', d === n);
      s.classList.toggle('done', d < n);
      s.querySelector('.dot').textContent = d < n ? '✓' : d;
    });
    if (n === 3) {
      document.getElementById('rev-email').textContent = val('email');
      var t = form.querySelector('input[name="account_type"]:checked');
      document.getElementById('rev-type').textContent = t && t.value === 'business' ? 'Business' : 'Personal';
      document.getElementById('rev-name').textContent = val('name');
      document.getElementById('rev-phone').textContent = val('phone') || '—';
    }
  }
  document.getElementById('reg-next1').addEventListener('click', function () {
    var ok = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val('email'));
    document.getElementById('err-email').classList.toggle('show', !ok);
    if (ok) showStep(2);
  });
  document.getElementById('reg-next2').addEventListener('click', function () {
    var ok = val('name').length > 0 && document.getElementById('password').value.length >= 8 && document.getElementById('password').value === document.getElementById('password_confirmation').value;
    document.getElementById('err-step2').classList.toggle('show', !ok);
    if (ok) showStep(3);
  });
  document.querySelectorAll('[data-back]').forEach(function (b) {
    b.addEventListener('click', function () { showStep(parseInt(b.getAttribute('data-back'), 10)); });
  });
  var pwToggle = document.getElementById('pw-toggle');
  if (pwToggle) pwToggle.addEventListener('click', function () {
    var p = document.getElementById('password');
    var c = document.getElementById('password_confirmation');
    var show = p.type === 'password';
    p.type = show ? 'text' : 'password';
    c.type = p.type;
    pwToggle.textContent = show ? 'Hide Password' : 'Show Password';
    p.focus();
  });
  @if($errors->any()) showStep(2); @endif
})();
</script>
@endsection
