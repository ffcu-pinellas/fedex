@extends('layouts.auth')
@section('title', __('ui.user.security.verify_your_identity'))

@section('content')
<div class="login-wrap" style="max-width:560px;margin:40px auto;">
    <h1 class="login-title">{{ __('ui.user.security.verify_your_identity') }}</h1>
    <p class="subtitle">{{ __('ui.user.security.two_step_verification_required_for') }} <strong>{{ $user->email }}</strong>.</p>

    @if(session('success'))<div class="flash-ok">{{ session('success') }}</div>@endif
    @if($locked)
        <div class="flash-err">Verification is temporarily locked. Try again in {{ $lockMinutes }} minute(s).</div>
    @endif

    @if(empty($methods))
        <p>{{ __('ui.user.security.no_sign_in_verification_method_is_set_up_yet_a') }}</p>
        <p><a class="btn" href="{{ route('portal.security') }}">{{ __('ui.user.security.set_up_sign_in_verification') }}</a></p>
    @endif

    @if(in_array('passkey', $methods, true))
    <div class="card" style="margin:16px 0;">
        <h2>{{ __('ui.user.security.passkey_biometrics') }}</h2>
        <p class="field-note">{{ __('ui.user.security.use_your_fingerprint_face_or_security_key') }}</p>
        <button type="button" class="btn" id="passkey-login-btn">{{ __('ui.user.security.verify_with_passkey') }}</button>
        <div class="field-err" id="passkey-error" style="display:none;"></div>
    </div>
    @endif

    <div class="card" style="margin:16px 0;">
        <h2>{{ __('ui.user.security.email_verification_code') }}</h2>
        <form method="POST" action="{{ route('portal.security.challenge.otp.send') }}">
            @csrf
            <button type="submit" class="btn" {{ $locked ? 'disabled' : '' }}>{{ __('ui.user.security.email_me_a_code') }}</button>
        </form>
        <form method="POST" action="{{ route('portal.security.challenge.otp') }}" style="margin-top:12px;">
            @csrf
            <label>6-digit code
                <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required {{ $locked ? 'disabled' : '' }}>
            </label>
            @error('otp')<div class="field-err">{{ $message }}</div>@enderror
            <button type="submit" class="btn" {{ $locked ? 'disabled' : '' }}>{{ __('ui.user.security.verify_code') }}</button>
        </form>
    </div>

    @if(in_array('pin', $methods, true))
    <div class="card" style="margin:16px 0;">
        <h2>{{ __('ui.user.security.sign_in_pin') }}</h2>
        <form method="POST" action="{{ route('portal.security.challenge.pin') }}">
            @csrf
            <label>{{ __('ui.common.shared.pin') }}
                <input type="password" name="pin" inputmode="numeric" autocomplete="off" maxlength="6" required {{ $locked ? 'disabled' : '' }}>
            </label>
            @error('pin')<div class="field-err">{{ $message }}</div>@enderror
            <button type="submit" class="btn" {{ $locked ? 'disabled' : '' }}>{{ __('ui.user.security.verify_pin') }}</button>
        </form>
    </div>
    @endif

    @if(in_array('totp', $methods, true) || $user->two_factor_enabled_at)
    <div class="card" style="margin:16px 0;">
        <h2>{{ __('ui.common.shared.authenticator_app') }}</h2>
        <form method="POST" action="{{ route('portal.security.challenge.totp') }}">
            @csrf
            <label>6-digit code or recovery code
                <input type="text" name="code" autocomplete="off" required {{ $locked ? 'disabled' : '' }}>
            </label>
            @error('totp')<div class="field-err">{{ $message }}</div>@enderror
            <button type="submit" class="btn" {{ $locked ? 'disabled' : '' }}>{{ __('ui.user.security.verify') }}</button>
        </form>
    </div>
    @endif

    <form method="POST" action="{{ route('portal.logout') }}" style="margin-top:16px;">
        @csrf
        <button type="submit" class="btn">{{ __('ui.user.security.sign_out_instead') }}</button>
    </form>
</div>

@if(in_array('passkey', $methods, true))
<script src="/portal-assets/webauthn.js?v=20261214b"></script>
<script>
(function () {
    var btn = document.getElementById('passkey-login-btn');
    var err = document.getElementById('passkey-error');
    if (!btn) return;
    btn.addEventListener('click', async function () {
        err.style.display = 'none';
        try {
            var wa = new WebAuthn({loginOptions: '/webauthn/login/options', login: '/webauthn/login'}, {}, false, '{{ csrf_token() }}');
            await wa.login({});
            window.location.href = @json(session('mfa_stepup_intended') ?: $user->dashboardPath());
        } catch (e) {
            err.textContent = '{{ __('ui.user.security.passkey_verification_did_not_complete') }}' + (e && e.message ? e.message : e) + ').';
            err.style.display = 'block';
        }
    });
})();
</script>
@endif
@endsection
