@extends('layouts.auth')
@section('title', 'Reset Password')
@section('content')
<div class="login-wrap">
  <h1 class="login-title">Reset your password</h1>
  <form method="POST" action="{{ route('portal.password.update') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <label class="f" for="inputUserId">User ID (email)</label>
    <input id="inputUserId" type="email" name="email" value="{{ old('email', $email) }}" required>
    <label class="f" for="inputPassword1">New password</label>
    <div class="pw-wrap">
      <input id="inputPassword1" type="password" name="password" autocomplete="new-password" required>
      <button type="button" class="pw-toggle" id="pw-toggle">Show Password</button>
    </div>
    <label class="f" for="password_confirmation">Confirm new password</label>
    <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required>
    <button class="btn fxg-submit login-submit" style="margin-top:22px" type="submit">Reset password</button>
  </form>
</div>
<script>
(function () {
  var pw = document.getElementById('inputPassword1');
  var toggle = document.getElementById('pw-toggle');
  toggle.addEventListener('click', function () {
    var show = pw.type === 'password';
    pw.type = show ? 'text' : 'password';
    document.getElementById('password_confirmation').type = pw.type;
    toggle.textContent = show ? 'Hide Password' : 'Show Password';
    pw.focus();
  });
})();
</script>
@endsection
