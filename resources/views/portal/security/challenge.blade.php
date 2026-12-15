@extends('layouts.auth')
@section('title', __('ui.user.security.verify_your_identity'))

@section('auth-css')
<style>
.mfa-gate{font-family:"FedExSans","FedEx Sans",Arial,sans-serif;max-width:480px;margin:36px auto 8px;padding:0 16px;color:#232323}
.mfa-card{background:#fff;border:1px solid #dfe0e8;border-top:6px solid #4d148c;border-radius:4px;box-shadow:0 4px 24px rgba(43,11,89,.14);padding:28px 28px 24px;text-align:center}
.mfa-shield{width:64px;height:64px;margin:0 auto 14px;border-radius:50%;background:#f4eefc;border:2px solid #4d148c;color:#4d148c;display:flex;align-items:center;justify-content:center}
.mfa-title{font-size:26px;font-weight:600;line-height:1.25;color:#191919;margin:0 0 6px}
.mfa-subtitle{font-size:15px;color:#58595b;margin:0 0 4px}
.mfa-subtitle strong{color:#232323}
.mfa-role{font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#4d148c;margin:0 0 18px}
.mfa-alert{border-radius:4px;padding:10px 14px;font-size:14px;font-weight:600;text-align:left;margin:0 0 14px}
.mfa-alert--err{background:#fdecea;border:1px solid #b9002b;color:#7a0000}
.mfa-alert--ok{background:#e6f4ea;border:1px solid #1e7e34;color:#14532d}
.mfa-biometric{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;min-height:52px;border:0;border-radius:4px;background:#4d148c;color:#fff;font-family:inherit;font-size:16px;font-weight:700;cursor:pointer;padding:12px 16px;transition:background .15s}
.mfa-biometric:hover:not(:disabled){background:#6e329c}
.mfa-biometric:disabled{opacity:.55;cursor:not-allowed}
.mfa-biometric__hint{font-size:13px;color:#58595b;margin:8px 0 0}
.mfa-passkey-error{display:none;background:#fdecea;border:1px solid #b9002b;color:#7a0000;border-radius:4px;padding:10px 14px;font-size:14px;font-weight:600;text-align:left;margin-top:12px}
.mfa-register-link{background:none;border:0;color:#4d148c;font-family:inherit;font-size:14px;font-weight:700;cursor:pointer;padding:6px 4px;text-decoration:underline}
.mfa-register-link:hover:not(:disabled){color:#ff6200}
.mfa-divider{display:flex;align-items:center;gap:12px;color:#767676;font-size:13px;margin:18px 0 14px}
.mfa-divider::before,.mfa-divider::after{content:"";flex:1;border-top:1px solid #dfe0e8}
.mfa-tabs{display:flex;background:#f7f7fa;border:1px solid #dfe0e8;border-radius:999px;padding:4px;gap:4px;margin-bottom:20px}
.mfa-tab{flex:1;display:inline-flex;align-items:center;justify-content:center;gap:7px;border:0;border-radius:999px;background:transparent;color:#58595b;font-family:inherit;font-size:14px;font-weight:700;padding:9px 10px;cursor:pointer;transition:background .15s,color .15s}
.mfa-tab:hover:not(.active){color:#4d148c}
.mfa-tab.active{background:#4d148c;color:#fff;box-shadow:0 2px 8px rgba(77,20,140,.35)}
.mfa-panel{text-align:left}
.mfa-panel[hidden]{display:none}
.mfa-label-row{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px}
.mfa-label{font-size:14px;font-weight:700;color:#232323}
.mfa-toggle{background:none;border:0;color:#4d148c;font-family:inherit;font-size:13px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:5px;padding:4px 2px}
.mfa-toggle:hover{color:#ff6200}
.mfa-digits{display:flex;justify-content:center;gap:8px;margin-bottom:14px}
.mfa-digit-box{width:44px;height:52px;border:2px solid #d9d9e3;border-radius:4px;background:#f7f7fa;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:700;color:#232323;transition:border-color .15s,box-shadow .15s}
.mfa-digit-box.is-filled{border-color:#767676;background:#fff}
.mfa-digit-box.is-active{border-color:#4d148c;box-shadow:0 0 0 2px rgba(77,20,140,.25);background:#fff}
.mfa-digit-dot{width:10px;height:10px;border-radius:50%;background:#232323;display:block}
.mfa-code-input{width:100%;height:56px;border:1px solid #767676;border-radius:2px;padding:0 14px;font-family:inherit;font-size:20px;letter-spacing:.35em;text-align:center;color:#232323;background:#fff;box-sizing:border-box}
.mfa-code-input:focus{border-color:#4d148c;outline:2px solid #4d148c;outline-offset:0}
.mfa-code-input:disabled{background:#f7f7fa;color:#767676}
.mfa-field-error{background:#fdecea;border:1px solid #b9002b;color:#7a0000;border-radius:4px;padding:9px 12px;font-size:14px;font-weight:600;margin-top:10px}
.mfa-keypad{display:grid;grid-template-columns:repeat(3,1fr);gap:9px;margin:16px 0 4px}
.mfa-key{height:52px;border:1px solid #d9d9e3;border-radius:4px;background:#fff;color:#232323;font-family:inherit;font-size:19px;font-weight:600;display:flex;align-items:center;justify-content:center;cursor:pointer;transition:background .12s,border-color .12s}
.mfa-key:hover:not(:disabled){background:#f4eefc;border-color:#4d148c;color:#4d148c}
.mfa-key:active:not(:disabled){background:#4d148c;color:#fff}
.mfa-key:disabled{opacity:.5;cursor:not-allowed}
.mfa-key--util{color:#58595b}
.mfa-submit{width:100%;min-height:52px;margin-top:16px;border:0;border-radius:999px;background:#ff6200;color:#fff;font-family:inherit;font-size:16px;font-weight:700;cursor:pointer;padding:13px 20px;transition:background .15s}
.mfa-submit:hover:not(:disabled){background:#d95300}
.mfa-submit:disabled{opacity:.55;cursor:not-allowed}
.mfa-hint{font-size:13px;color:#58595b;margin:10px 0 0;text-align:center}
.mfa-resend-row{text-align:center;margin-top:14px}
.mfa-resend-btn{background:none;border:0;color:#4d148c;font-family:inherit;font-size:14px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;padding:4px}
.mfa-resend-btn:hover:not(:disabled){color:#ff6200;text-decoration:underline}
.mfa-resend-btn:disabled{color:#767676;cursor:not-allowed}
.mfa-setup-note{background:#faf7fd;border:1px solid #dfe0e8;border-left:4px solid #4d148c;border-radius:4px;padding:12px 14px;font-size:14px;text-align:left;margin-bottom:16px}
.mfa-signout{margin-top:18px;text-align:center}
.mfa-signout-btn{background:none;border:0;color:#58595b;font-family:inherit;font-size:14px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;padding:4px}
.mfa-signout-btn:hover{color:#b9002b;text-decoration:underline}
.mfa-toast{position:fixed;top:18px;left:50%;transform:translateX(-50%);background:#2b0b59;color:#fff;border-radius:4px;padding:12px 22px;font-family:"FedExSans","FedEx Sans",Arial,sans-serif;font-size:14px;font-weight:600;box-shadow:0 8px 28px rgba(43,11,89,.4);z-index:9999;display:none;align-items:center;gap:8px;max-width:min(92vw,480px)}
@media (max-width:520px){.mfa-card{padding:22px 18px 20px}.mfa-digit-box{width:38px;height:48px;font-size:19px}.mfa-tab{font-size:13px}}
</style>
@endsection

@section('content')
@php
    $hasPin = in_array('pin', $methods, true) || !empty($user->pin_hash);
    $hasPasskey = in_array('passkey', $methods, true);
    $hasTotp = in_array('totp', $methods, true) || !empty($user->two_factor_enabled_at);
    $roleLabel = $user->isAdmin() ? __('System Administrator') : ($user->isOfficer() ? __('Staff Associate') : __('FedEx Customer'));
    $initialTab = 'email';
    if ($errors->has('pin')) { $initialTab = 'pin'; }
    elseif ($errors->has('totp')) { $initialTab = 'totp'; }
    elseif (!$errors->any() && $hasPin) { $initialTab = 'pin'; }
    $redirectAfterMfa = session('mfa_stepup_intended') ?: $user->dashboardPath();
@endphp

<div class="mfa-toast" id="mfa-toast" role="status" aria-live="polite"><span id="mfa-toast-message"></span></div>

<div class="mfa-gate" data-gate="mfa-gate" data-initial-tab="{{ $initialTab }}">
    <div class="mfa-card">
        <div class="mfa-shield" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6l7-3z"/><path d="M9 11.8l2.2 2.2L15.5 9.5"/></svg>
        </div>
        <h1 class="mfa-title">{{ __('ui.user.security.verify_your_identity') }}</h1>
        <p class="mfa-subtitle">{{ __('Welcome back,') }} <strong>{{ $user->name }}</strong></p>
        <p class="mfa-role">{{ $roleLabel }}</p>
        <p class="mfa-subtitle">{{ __('ui.user.security.two_step_verification_required_for') }} <strong>{{ $user->email }}</strong>.</p>

        <div style="height:12px"></div>

        @if(session('success'))<div class="mfa-alert mfa-alert--ok" role="status">{{ session('success') }}</div>@endif
        @if($locked)
            <div class="mfa-alert mfa-alert--err" role="alert">Verification is temporarily locked. Try again in {{ $lockMinutes }} minute(s).</div>
        @endif

        @if(empty($methods))
        <div class="mfa-setup-note">
            <strong>{{ __('ui.user.security.no_sign_in_verification_method_is_set_up_yet_a') }}</strong>
            {{ __('A one-time email code is available right now below. You can also add a PIN, authenticator or passkey in the security centre.') }}
            <div style="margin-top:8px"><a class="mfa-register-link" href="{{ route('portal.security') }}">{{ __('ui.user.security.set_up_sign_in_verification') }}</a></div>
        </div>
        @endif

        {{-- Biometric / passkey (real WebAuthn assertion via Laragear) --}}
        <div id="mfa-biometric-block" data-gate-biometric="1">
            @if($hasPasskey)
                <button type="button" class="mfa-biometric" id="passkey-login-btn" {{ $locked ? 'disabled' : '' }}>
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M5 11a7 7 0 0 1 14 0v3"/><path d="M8 11a4 4 0 0 1 8 0v5"/><path d="M11 11v6"/><path d="M4 13a8 8 0 0 1 1.5-4"/><path d="M20 13a8 8 0 0 0-1-3.5"/><path d="M7 21c.6-1.5 1-3 1-5"/><path d="M16 21c-.5-1.6-1-3.4-1-5"/></svg>
                    {{ __('Sign in with Touch ID / Face ID / Windows Hello') }}
                </button>
                <p class="mfa-biometric__hint">{{ __('ui.user.security.use_your_fingerprint_face_or_security_key') }}</p>
            @else
                <button type="button" class="mfa-biometric" id="passkey-register-btn" style="background:#fff;color:#4d148c;border:2px solid #4d148c" {{ $locked ? 'disabled' : '' }}>
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M5 11a7 7 0 0 1 14 0v3"/><path d="M8 11a4 4 0 0 1 8 0v5"/><path d="M11 11v6"/><path d="M4 13a8 8 0 0 1 1.5-4"/><path d="M20 13a8 8 0 0 0-1-3.5"/><path d="M7 21c.6-1.5 1-3 1-5"/><path d="M16 21c-.5-1.6-1-3.4-1-5"/></svg>
                    {{ __('Register a passkey on this device') }}
                </button>
                <p class="mfa-biometric__hint">{{ __('Use fingerprint, face or a security key for next time — or continue with a code below.') }}</p>
            @endif
            <div class="mfa-passkey-error" id="passkey-error" role="alert"></div>
        </div>

        <div class="mfa-divider">{{ __('or verify with') }}</div>

        {{-- Method tabs: email code / PIN / authenticator --}}
        <div class="mfa-tabs" role="tablist" aria-label="{{ __('ui.user.security.two_step_verification') }}">
            <button type="button" class="mfa-tab gate-tab{{ $initialTab === 'email' ? ' active' : '' }}" role="tab" data-gate-tab="email" aria-selected="{{ $initialTab === 'email' ? 'true' : 'false' }}">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                {{ __('Email Code') }}
            </button>
            @if($hasPin)
            <button type="button" class="mfa-tab gate-tab{{ $initialTab === 'pin' ? ' active' : '' }}" role="tab" data-gate-tab="pin" aria-selected="{{ $initialTab === 'pin' ? 'true' : 'false' }}">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="M11 12l9-9"/><path d="M17 4l3 3"/></svg>
                {{ __('Security PIN') }}
            </button>
            @endif
            @if($hasTotp)
            <button type="button" class="mfa-tab gate-tab{{ $initialTab === 'totp' ? ' active' : '' }}" role="tab" data-gate-tab="totp" aria-selected="{{ $initialTab === 'totp' ? 'true' : 'false' }}">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/></svg>
                {{ __('ui.common.shared.authenticator_app') }}
            </button>
            @endif
        </div>

        {{-- Email code panel --}}
        <section class="mfa-panel" data-gate-panel="email" @if($initialTab !== 'email') hidden @endif>
            <div class="mfa-label-row">
                <span class="mfa-label" id="otp-label">{{ __('Enter the 6-digit code sent to your email') }}</span>
            </div>
            <div class="mfa-digits" data-digits-for="otp-code" data-count="6" data-mode="digits" aria-hidden="true"></div>
            <form method="POST" action="{{ route('portal.security.challenge.otp') }}" id="otp-form">
                @csrf
                <label for="otp-code" class="fdx-u-visual-hidden sr-only">{{ __('ui.user.security.email_verification_code') }}</label>
                <input type="text" id="otp-code" class="mfa-code-input" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]*" placeholder="––––––" required {{ $locked ? 'disabled' : '' }}>
                @error('otp')<div class="mfa-field-error" role="alert">{{ $message }}</div>@enderror
                @include('portal.security.partials.keypad')
                <button type="submit" class="mfa-submit" id="otp-submit" {{ $locked ? 'disabled' : '' }}>{{ __('ui.user.security.verify_code') }}</button>
            </form>
            <form method="POST" action="{{ route('portal.security.challenge.otp.send') }}" id="resend-form" class="mfa-resend-row">
                @csrf
                <button type="submit" class="mfa-resend-btn" id="resend-btn" {{ $locked ? 'disabled' : '' }}>
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.6-6.4"/><path d="M21 3v6h-6"/></svg>
                    <span id="resend-btn-text">{{ __('ui.user.security.email_me_a_code') }}</span>
                </button>
            </form>
            <p class="mfa-hint">{{ __('The code expires in 10 minutes. Check your spam folder if it does not arrive.') }}</p>
        </section>

        {{-- PIN panel --}}
        @if($hasPin)
        <section class="mfa-panel" data-gate-panel="pin" @if($initialTab !== 'pin') hidden @endif>
            <div class="mfa-label-row">
                <span class="mfa-label">{{ __('Enter your 4–6 digit PIN') }}</span>
                <button type="button" class="mfa-toggle" id="pin-toggle">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6z"/><circle cx="12" cy="12" r="3"/></svg>
                    <span id="pin-toggle-text">{{ __('Show') }}</span>
                </button>
            </div>
            <div class="mfa-digits" data-digits-for="pin-code" data-count="6" data-mode="dots" aria-hidden="true"></div>
            <form method="POST" action="{{ route('portal.security.challenge.pin') }}" id="pin-form">
                @csrf
                <label for="pin-code" class="sr-only">{{ __('ui.common.shared.pin') }}</label>
                <input type="password" id="pin-code" class="mfa-code-input" name="pin" inputmode="numeric" autocomplete="off" maxlength="6" pattern="[0-9]*" placeholder="••••••" required {{ $locked ? 'disabled' : '' }}>
                @error('pin')<div class="mfa-field-error" role="alert">{{ $message }}</div>@enderror
                @include('portal.security.partials.keypad')
                <button type="submit" class="mfa-submit" id="pin-submit" {{ $locked ? 'disabled' : '' }}>{{ __('ui.user.security.verify_pin') }}</button>
            </form>
            <p class="mfa-hint">{{ __('After 5 incorrect attempts verification is locked for a short time.') }}</p>
        </section>
        @endif

        {{-- Authenticator panel --}}
        @if($hasTotp)
        <section class="mfa-panel" data-gate-panel="totp" @if($initialTab !== 'totp') hidden @endif>
            <div class="mfa-label-row"><span class="mfa-label">{{ __('Enter the code from your authenticator app') }}</span></div>
            <form method="POST" action="{{ route('portal.security.challenge.totp') }}" id="totp-form">
                @csrf
                <label for="totp-code" class="sr-only">6-digit code or recovery code</label>
                <input type="text" id="totp-code" class="mfa-code-input" name="code" autocomplete="off" style="letter-spacing:.15em" required {{ $locked ? 'disabled' : '' }}>
                @error('totp')<div class="mfa-field-error" role="alert">{{ $message }}</div>@enderror
                <button type="submit" class="mfa-submit" {{ $locked ? 'disabled' : '' }}>{{ __('ui.user.security.verify') }}</button>
            </form>
            <p class="mfa-hint">{{ __('You can also enter one of your recovery codes.') }}</p>
        </section>
        @endif

        @unless($hasPin)
            <p class="mfa-hint" style="margin-top:14px">{{ __('No PIN set yet.') }} <a href="{{ route('portal.security') }}" style="color:#4d148c;font-weight:700">{{ __('ui.user.security.set_up_sign_in_verification') }}</a></p>
        @endunless

        <div class="mfa-signout">
            <form method="POST" action="{{ route('portal.logout') }}">
                @csrf
                <button type="submit" class="mfa-signout-btn">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="M11 6l-6 6 6 6"/></svg>
                    {{ __('ui.user.security.sign_out_instead') }}
                </button>
            </form>
        </div>
    </div>
</div>

<script src="/portal-assets/webauthn.js?v=20261215a"></script>
<script>
(function () {
    var gate = document.querySelector('[data-gate="mfa-gate"]');
    if (!gate) return;
    var locked = {{ $locked ? 'true' : 'false' }};
    var showPinDigits = false;

    /* ---------- toast ---------- */
    var toast = document.getElementById('mfa-toast');
    var toastMsg = document.getElementById('mfa-toast-message');
    var toastTimer = null;
    function showToast(msg) {
        if (!toast || !toastMsg) return;
        toastMsg.textContent = msg;
        toast.style.display = 'inline-flex';
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { toast.style.display = 'none'; }, 4500);
    }

    /* ---------- tabs ---------- */
    var tabs = gate.querySelectorAll('[data-gate-tab]');
    var panels = gate.querySelectorAll('[data-gate-panel]');
    function switchTab(name) {
        tabs.forEach(function (t) {
            var on = t.getAttribute('data-gate-tab') === name;
            t.classList.toggle('active', on);
            t.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        panels.forEach(function (p) { p.hidden = p.getAttribute('data-gate-panel') !== name; });
        var panel = gate.querySelector('[data-gate-panel="' + name + '"] input.mfa-code-input:not([disabled])');
        if (panel) { try { panel.focus({ preventScroll: true }); } catch (e) { panel.focus(); } }
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { switchTab(t.getAttribute('data-gate-tab')); }); });

    /* ---------- digit boxes (visual reflection of the real inputs) ---------- */
    function renderBoxes(input) {
        if (!input) return;
        var wrap = gate.querySelector('[data-digits-for="' + input.id + '"]');
        if (!wrap) return;
        var count = parseInt(wrap.getAttribute('data-count') || '6', 10);
        var mode = wrap.getAttribute('data-mode') || 'digits';
        var val = String(input.value || '');
        var showDigits = mode === 'digits' || showPinDigits;
        wrap.innerHTML = '';
        for (var i = 0; i < count; i++) {
            var box = document.createElement('div');
            box.className = 'mfa-digit-box';
            if (i < val.length) {
                box.classList.add('is-filled');
                if (showDigits) { box.textContent = val[i]; }
                else { var dot = document.createElement('span'); dot.className = 'mfa-digit-dot'; box.appendChild(dot); }
            }
            if (i === val.length && !input.disabled) box.classList.add('is-active');
            wrap.appendChild(box);
        }
    }

    /* ---------- code inputs + keypad ---------- */
    var otpInput = document.getElementById('otp-code');
    var pinInput = document.getElementById('pin-code');
    var pinSubmit = document.getElementById('pin-submit');
    var otpForm = document.getElementById('otp-form');
    var otpAutoSent = false;

    function bindCodeInput(input, onChange) {
        if (!input) return;
        input.addEventListener('input', function () {
            var digits = String(input.value || '').replace(/\D/g, '').slice(0, 6);
            if (digits !== input.value) input.value = digits;
            renderBoxes(input);
            if (onChange) onChange(digits);
        });
        renderBoxes(input);
    }
    bindCodeInput(otpInput, function (digits) {
        otpAutoSent = digits.length === 6 && otpAutoSent === false;
        if (digits.length === 6 && !locked && otpForm) {
            setTimeout(function () { if (!otpInput.disabled) otpForm.submit(); }, 250);
        }
    });
    bindCodeInput(pinInput, function (digits) {
        if (pinSubmit && !locked) pinSubmit.disabled = digits.length < 4;
    });
    if (pinSubmit && pinInput && String(pinInput.value || '').length < 4) pinSubmit.disabled = locked;

    var pinToggle = document.getElementById('pin-toggle');
    if (pinToggle && pinInput) {
        pinToggle.addEventListener('click', function () {
            showPinDigits = !showPinDigits;
            pinInput.type = showPinDigits ? 'text' : 'password';
            var t = document.getElementById('pin-toggle-text');
            if (t) t.textContent = showPinDigits ? '{{ __('Hide') }}' : '{{ __('Show') }}';
            renderBoxes(pinInput);
            pinInput.focus();
        });
    }

    gate.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-key]') : null;
        if (!btn || btn.disabled) return;
        var panel = btn.closest('[data-gate-panel]');
        var input = panel ? panel.querySelector('input.mfa-code-input') : null;
        if (!input || input.disabled) return;
        var key = btn.getAttribute('data-key');
        if (key === 'clear') { input.value = ''; }
        else if (key === 'back') { input.value = String(input.value || '').slice(0, -1); }
        else if (input.value.length < 6) { input.value += key; }
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.focus();
    });

    /* ---------- resend email code (AJAX, graceful fallback to the form POST) ---------- */
    var resendForm = document.getElementById('resend-form');
    var resendBtn = document.getElementById('resend-btn');
    var resendText = document.getElementById('resend-btn-text');
    if (resendForm) {
        resendForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (resendBtn) resendBtn.disabled = true;
            fetch(resendForm.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
            }).then(function (r) { return r.json().catch(function () { return { message: '{{ __('Code sent to your email.') }}' }; }); })
              .then(function (data) {
                  showToast((data && data.message) || '{{ __('Code sent to your email.') }}');
                  if (otpInput) { otpInput.value = ''; renderBoxes(otpInput); otpInput.focus(); }
              })
              .catch(function () { resendForm.submit(); })
              .finally(function () {
                  if (resendBtn) resendBtn.disabled = locked;
                  if (resendText && resendBtn) {
                      var orig = '{{ __('ui.user.security.email_me_a_code') }}';
                      var secs = 10;
                      resendBtn.disabled = true;
                      resendText.textContent = orig + ' (' + secs + 's)';
                      var iv = setInterval(function () {
                          secs--;
                          if (secs <= 0) { clearInterval(iv); resendText.textContent = orig; resendBtn.disabled = locked; }
                          else { resendText.textContent = orig + ' (' + secs + 's)'; }
                      }, 1000);
                  }
              });
        });
    }

    /* ---------- biometric passkey (real WebAuthn via Laragear) ---------- */
    var passkeyError = document.getElementById('passkey-error');
    function showPasskeyError(msg) {
        if (!passkeyError) return;
        passkeyError.textContent = msg;
        passkeyError.style.display = 'block';
    }
    if (!window.PublicKeyCredential) {
        var block = document.getElementById('mfa-biometric-block');
        if (block) block.style.display = 'none';
    }
    var loginBtn = document.getElementById('passkey-login-btn');
    if (loginBtn) {
        loginBtn.addEventListener('click', async function () {
            if (passkeyError) passkeyError.style.display = 'none';
            loginBtn.disabled = true;
            try {
                var wa = new WebAuthn({ loginOptions: '/webauthn/login/options', login: '/webauthn/login' }, {}, false, '{{ csrf_token() }}');
                await wa.login({});
                window.location.href = @json($redirectAfterMfa);
            } catch (e) {
                showPasskeyError('{{ __('ui.user.security.passkey_verification_did_not_complete') }}' + (e && e.message ? ' (' + e.message + ').' : '.'));
                loginBtn.disabled = locked;
            }
        });
    }
    var registerBtn = document.getElementById('passkey-register-btn');
    if (registerBtn) {
        registerBtn.addEventListener('click', async function () {
            if (passkeyError) passkeyError.style.display = 'none';
            registerBtn.disabled = true;
            try {
                var wa2 = new WebAuthn({ registerOptions: '/webauthn/register/options', register: '/webauthn/register' }, {}, false, '{{ csrf_token() }}');
                await wa2.register({});
                window.location.reload();
            } catch (e) {
                showPasskeyError('{{ __('ui.user.security.could_not_register_passkey') }}' + (e && e.message ? ' (' + e.message + ').' : '.'));
                registerBtn.disabled = locked;
            }
        });
    }
})();
</script>
@endsection
