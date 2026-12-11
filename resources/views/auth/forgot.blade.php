@extends('layouts.auth')
@section('title', 'Forgot Password')
@section('content')
<form method="POST" action="{{ route('portal.password.email') }}">
  @csrf
  <h1 style="color:var(--purple-dark);margin:18px 0 4px;font-size:24px">Forgot Password</h1>
  <p class="small" style="margin-top:0">We will email you a reset link.</p>
  <label class="f" for="email">Email</label>
  <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
  <button class="btn orange" style="width:100%;margin-top:20px" type="submit">Send Reset Link</button>
</form>
<div class="alt"><a href="{{ route('portal.login') }}">Back to log in</a></div>
@endsection
