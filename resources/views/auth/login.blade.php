@extends('layouts.auth')
@section('title', 'Sign In')
@section('content')
<form method="POST" action="{{ route('portal.login.post') }}">
  @csrf
  <h1 style="color:var(--purple-dark);margin:18px 0 4px;font-size:24px">Log In</h1>
  <p class="small" style="margin-top:0">Access tracking, shipping and your account.</p>
  <label class="f" for="email">Email</label>
  <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
  <label class="f" for="password">Password</label>
  <input id="password" type="password" name="password" required>
  <div style="display:flex;justify-content:space-between;align-items:center;margin:14px 0">
    <label style="font-size:14px"><input type="checkbox" name="remember" value="1"> Remember me</label>
    <a href="{{ route('portal.password.request') }}" style="font-size:14px">Forgot password?</a>
  </div>
  <button class="btn orange" style="width:100%" type="submit">Log In</button>
</form>
<div class="alt">
  New to FedEx? <a href="{{ route('portal.register') }}">Create an account</a>
</div>
@endsection
