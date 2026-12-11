@extends('layouts.auth')
@section('title', 'Log In')
@section('content')
<h1>Log In</h1>
<p class="sub">Log in with your user ID to track shipments, get rates and manage your account.</p>
<form method="POST" action="{{ route('portal.login.post') }}">
  @csrf
  <label class="f" for="email">Username or email</label>
  <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
  <label class="f" for="password">Password</label>
  <input id="password" type="password" name="password" autocomplete="current-password" required>
  <div class="auth-row">
    <label style="font-size:14px"><input type="checkbox" name="remember" value="1"> Remember me</label>
    <a href="{{ route('portal.password.request') }}">Forgot your password?</a>
  </div>
  <button class="btn fxg-submit" type="submit">Log In</button>
</form>
<div class="auth-alt">
  Don&rsquo;t have an account? <a href="{{ url('/register') }}">Create an account</a>
</div>
@endsection
