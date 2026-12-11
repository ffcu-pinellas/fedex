@extends('layouts.auth')
@section('title', 'Forgot Your User ID or Password')
@section('auth-css')
<link rel="stylesheet" href="/portal-assets/fedex-login/styles.css" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="/portal-assets/fedex-login/styles.css"></noscript>
@endsection
@section('content')
<div class="wlgn-wrap">
  <h2 id="title" class="fdx-u-align--center">Forgot your user ID or password?</h2>
  <p style="text-align:center;color:#58595b">Enter the email address you registered with and we will email you a reset link.</p>
  <form method="POST" action="{{ route('portal.password.email') }}">
    @csrf
    <fdx-form-field>
      <fdx-label id="username_label" for="username">User ID</fdx-label>
      <input autocomplete="username" fdxInput="" id="username" name="email" type="email" value="{{ old('email') }}" required autofocus>
    </fdx-form-field>
    <fdx-button-group align="center" class="fdx-u-pt--8">
      <button fdxButton="" id="login_button" type="submit" class="fdx-c-button fdx-c-button--primary fdx-c-button--full-width fdx-c-button--responsive">Send reset link</button>
    </fdx-button-group>
  </form>
  <wlgn-forgot-userid>
    <fdx-grid class="fdx-u-pt--8">
      <fdx-grid-row position="center">
        <fdx-grid-item class="fdx-u-align--center">
          <a fdxButton="text" id="requestCode-btn" class="fdx-c-button fdx-c-button--text fdx-c-button--responsive" href="{{ url('/secure-login/en-us') }}">BACK TO LOG IN</a>
        </fdx-grid-item>
      </fdx-grid-row>
    </fdx-grid>
  </wlgn-forgot-userid>
</div>
@endsection
