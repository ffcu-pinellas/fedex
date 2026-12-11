@extends('layouts.auth')
@section('title', 'Reset Password')
@section('content')
<form method="POST" action="{{ route('portal.password.update') }}">
  @csrf
  <input type="hidden" name="token" value="{{ $token }}">
  <h1 style="color:var(--purple-dark);margin:18px 0 4px;font-size:24px">Reset Password</h1>
  <label class="f" for="email">Email</label>
  <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required>
  <label class="f" for="password">New password</label>
  <input id="password" type="password" name="password" required>
  <label class="f" for="password_confirmation">Confirm new password</label>
  <input id="password_confirmation" type="password" name="password_confirmation" required>
  <button class="btn orange" style="width:100%;margin-top:20px" type="submit">Reset Password</button>
</form>
@endsection
