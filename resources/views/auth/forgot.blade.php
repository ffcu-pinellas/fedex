@extends('layouts.auth')
@section('title', __('ui.auth.forgot.forgot_your_user_id_or_password'))
@section('auth-css')
<link rel="stylesheet" href="/portal-assets/fedex-login/styles.css?v=20261214b" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="/portal-assets/fedex-login/styles.css?v=20261214b"></noscript>
@endsection
@section('content')
<div class="wlgn-wrap">
  <h2 id="title" class="fdx-u-align--center">{{ __('ui.auth.forgot.forgot_your_user_id_or_password_2') }}</h2>
  <p style="text-align:center;color:#58595b">{{ __('ui.auth.forgot.enter_the_email_address_you_registered_with_an') }}</p>
  <form method="POST" action="{{ route('portal.password.email') }}">
    @csrf
    <fdx-form-field>
      <fdx-label id="username_label" for="username">{{ __('ui.common.fields.user_id') }}</fdx-label>
      <input autocomplete="username" fdxInput="" id="username" name="email" type="email" value="{{ old('email') }}" required autofocus>
    </fdx-form-field>
    <fdx-button-group align="center" class="fdx-u-pt--8">
      <button fdxButton="" id="login_button" type="submit" class="fdx-c-button fdx-c-button--primary fdx-c-button--full-width fdx-c-button--responsive">{{ __('ui.common.actions.send_reset_link') }}</button>
    </fdx-button-group>
  </form>
  <wlgn-forgot-userid>
    <fdx-grid class="fdx-u-pt--8">
      <fdx-grid-row position="center">
        <fdx-grid-item class="fdx-u-align--center">
          <a fdxButton="text" id="requestCode-btn" class="fdx-c-button fdx-c-button--text fdx-c-button--responsive" href="{{ url('/secure-login/en-us') }}">{{ __('ui.auth.forgot.back_to_log_in') }}</a>
        </fdx-grid-item>
      </fdx-grid-row>
    </fdx-grid>
  </wlgn-forgot-userid>
</div>
@endsection
