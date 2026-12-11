@extends('layouts.auth')
@section('title', 'Forgot Your User ID or Password')
@section('content')
<div class="login-wrap">
  <h1 class="login-title">Forgot your user ID or password?</h1>
  <p class="sub">Enter the email address you registered with and we will email you a reset link.</p>
  <form method="POST" action="{{ route('portal.password.email') }}">
    @csrf
    <label class="f" for="inputUserId">User ID (email)</label>
    <input id="inputUserId" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
    <button class="btn fxg-submit login-submit" style="margin-top:22px" type="submit">Send reset link</button>
  </form>
  <div class="login-help">
    <h2>Need help?</h2>
    <p>Contact <a href="/portal/support">Customer Support</a> or call <a href="tel:+18004633339">1.800.GoFedEx (463.3339)</a>.</p>
  </div>
  <div class="auth-alt"><a href="{{ url('/secure-login/en-us') }}">← Back to log in</a></div>
</div>
@endsection
