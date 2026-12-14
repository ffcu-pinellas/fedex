@extends('layouts.auth')
@section('title', __('ui.common.actions.reset_password'))
@section('auth-css')
<link rel="stylesheet" href="/portal-assets/fedex-login/styles.css?v=20261214b" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="/portal-assets/fedex-login/styles.css?v=20261214b"></noscript>
@endsection
@section('content')
<div class="wlgn-wrap">
  <h2 id="title" class="fdx-u-align--center">{{ __('ui.common.shared.reset_your_password') }}</h2>
  <form method="POST" action="{{ route('portal.password.update') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <fdx-form-field>
      <fdx-label id="username_label" for="username">{{ __('ui.common.fields.user_id') }}</fdx-label>
      <input autocomplete="username" fdxInput="" id="username" name="email" type="email" value="{{ old('email', $email) }}" required autofocus>
    </fdx-form-field>
    <fdx-form-field>
      <fdx-label id="password_label" for="password">{{ __('ui.auth.reset.new_password') }}</fdx-label>
      <input autocomplete="new-password" fdxInput="" id="password" name="password" type="password" required>
      <fdx-suffix>
        <button type="button" id="togglePassword" aria-pressed="false" aria-label="{{ __('ui.auth.login.show_password') }}"><span id="togglePasswordText">SHOW</span></button>
      </fdx-suffix>
    </fdx-form-field>
    <fdx-form-field>
      <fdx-label for="password_confirmation">{{ __('ui.auth.reset.confirm_new_password') }}</fdx-label>
      <input autocomplete="new-password" fdxInput="" id="password_confirmation" name="password_confirmation" type="password" required>
    </fdx-form-field>
    <fdx-button-group align="center" class="fdx-u-pt--8">
      <button fdxButton="" id="login_button" type="submit" class="fdx-c-button fdx-c-button--primary fdx-c-button--full-width fdx-c-button--responsive">{{ __('ui.common.actions.reset_password_2') }}</button>
    </fdx-button-group>
  </form>
</div>
<script>
(function () {
  var pw = document.getElementById('password');
  var cf = document.getElementById('password_confirmation');
  var t = document.getElementById('togglePassword');
  t.addEventListener('click', function () {
    var show = pw.type === 'password';
    pw.type = show ? 'text' : 'password';
    cf.type = pw.type;
    t.setAttribute('aria-pressed', show ? 'true' : 'false');
    t.setAttribute('aria-label', (show ? 'HIDE' : 'SHOW') + ' PASSWORD');
    document.getElementById('togglePasswordText').textContent = show ? 'HIDE' : 'SHOW';
    pw.focus();
  });
})();
</script>
@endsection
