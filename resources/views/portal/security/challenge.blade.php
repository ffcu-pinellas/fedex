@extends('layouts.auth')
@section('title', 'Verify your identity')

@section('content')
<div class="login-wrap" style="max-width:560px;margin:40px auto;">
    <h1 class="login-title">Verify your identity</h1>
    <p class="subtitle">Two-step verification required for <strong>{{ $user->email }}</strong>.</p>

    @if(session('success'))<div class="flash-ok">{{ session('success') }}</div>@endif
    @if($locked)
        <div class="flash-err">Verification is temporarily locked. Try again in {{ $lockMinutes }} minute(s).</div>
    @endif

    @if(empty($methods))
        <p>No sign-in verification method is set up yet. Add a PIN, authenticator app, passkey, or email verification to continue.</p>
        <p><a class="btn" href="{{ route('portal.security') }}">Set up sign-in verification</a></p>
    @endif

    @if(in_array('passkey', $methods, true))
    <div class="card" style="margin:16px 0;">
        <h2>Passkey / biometrics</h2>
        <p class="field-note">Use your fingerprint, face, or security key.</p>
        <button type="button" class="btn" id="passkey-login-btn">Verify with passkey</button>
        <div class="field-err" id="passkey-error" style="display:none;"></div>
    </div>
    @endif

    <div class="card" style="margin:16px 0;">
        <h2>Email verification code</h2>
        <form method="POST" action="{{ route('portal.security.challenge.otp.send') }}">
            @csrf
            <button type="submit" class="btn" {{ $locked ? 'disabled' : '' }}>Email me a code</button>
        </form>
        <form method="POST" action="{{ route('portal.security.challenge.otp') }}" style="margin-top:12px;">
            @csrf
            <label>6-digit code
                <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required {{ $locked ? 'disabled' : '' }}>
            </label>
            @error('otp')<div class="field-err">{{ $message }}</div>@enderror
            <button type="submit" class="btn" {{ $locked ? 'disabled' : '' }}>Verify code</button>
        </form>
    </div>

    @if(in_array('pin', $methods, true))
    <div class="card" style="margin:16px 0;">
        <h2>Sign-in PIN</h2>
        <form method="POST" action="{{ route('portal.security.challenge.pin') }}">
            @csrf
            <label>PIN
                <input type="password" name="pin" inputmode="numeric" autocomplete="off" maxlength="6" required {{ $locked ? 'disabled' : '' }}>
            </label>
            @error('pin')<div class="field-err">{{ $message }}</div>@enderror
            <button type="submit" class="btn" {{ $locked ? 'disabled' : '' }}>Verify PIN</button>
        </form>
    </div>
    @endif

    @if(in_array('totp', $methods, true) || $user->two_factor_enabled_at)
    <div class="card" style="margin:16px 0;">
        <h2>Authenticator app</h2>
        <form method="POST" action="{{ route('portal.security.challenge.totp') }}">
            @csrf
            <label>6-digit code or recovery code
                <input type="text" name="code" autocomplete="off" required {{ $locked ? 'disabled' : '' }}>
            </label>
            @error('totp')<div class="field-err">{{ $message }}</div>@enderror
            <button type="submit" class="btn" {{ $locked ? 'disabled' : '' }}>Verify</button>
        </form>
    </div>
    @endif

    <form method="POST" action="{{ route('portal.logout') }}" style="margin-top:16px;">
        @csrf
        <button type="submit" class="btn">Sign out instead</button>
    </form>
</div>

@if(in_array('passkey', $methods, true))
<script src="/portal-assets/webauthn.js"></script>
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
            err.textContent = 'Passkey verification did not complete (' + (e && e.message ? e.message : e) + ').';
            err.style.display = 'block';
        }
    });
})();
</script>
@endif
@endsection
