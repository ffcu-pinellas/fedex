@extends('layouts.auth')
@section('title', 'Register')
@section('content')
<form method="POST" action="{{ route('portal.register.post') }}">
  @csrf
  <h1 style="color:var(--purple-dark);margin:18px 0 4px;font-size:24px">Create Account</h1>
  <p class="small" style="margin-top:0">Ship, track and manage deliveries in one place.</p>
  <label class="f" for="name">Full name</label>
  <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus>
  <label class="f" for="email">Email</label>
  <input id="email" type="email" name="email" value="{{ old('email') }}" required>
  <label class="f" for="phone">Phone (optional)</label>
  <input id="phone" type="text" name="phone" value="{{ old('phone') }}">
  <label class="f" for="password">Password</label>
  <input id="password" type="password" name="password" required>
  <label class="f" for="password_confirmation">Confirm password</label>
  <input id="password_confirmation" type="password" name="password_confirmation" required>
  <button class="btn orange" style="width:100%;margin-top:20px" type="submit">Create Account</button>
</form>
<div class="alt">
  Already have an account? <a href="{{ route('portal.login') }}">Log in</a>
</div>
@endsection
