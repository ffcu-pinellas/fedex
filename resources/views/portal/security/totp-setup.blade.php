@extends('layouts.portal')
@section('title', __('ui.user.security.set_up_authenticator_app'))

@section('content')


<div class="card">
    <h2>{{ __('ui.user.security.authenticator_app_setup') }}</h2>
    <ol>
        <li>{{ __('ui.user.security.install_an_authenticator_app_google_authentica') }}</li>
        <li>{{ __('ui.user.security.scan_the_qr_code_with_the_app_or_enter_the_set') }}</li>
        <li>{{ __('ui.user.security.enter_the_6_digit_code_from_the_app_to_finish') }}</li>
    </ol>

    <div style="display:flex;gap:28px;flex-wrap:wrap;align-items:flex-start;margin:18px 0">
        <div>
            <p style="margin:0 0 8px;font-weight:600">{{ __('ui.user.security.scan_this_qr_code') }}</p>
            @if($qr)
            <div class="totp-qr" style="background:#fff;display:inline-block;padding:14px;border:1px solid #dfe0e8;border-radius:4px;">{!! $qr !!}</div>
            @else
            <p class="small">{{ __('ui.user.security.qr_code_unavailable_use_the_manual_setup_key') }}</p>
            @endif
        </div>
        <div>
            <p style="margin:0 0 8px;font-weight:600">{{ __('ui.user.security.or_enter_this_setup_key_manually') }}</p>
            <code id="totp-secret" data-secret="{{ $secret }}" style="font-size:18px;letter-spacing:1px;background:#f7f7fa;border:1px solid #dfe0e8;padding:10px 14px;display:inline-block;border-radius:4px;">{{ implode(' ', str_split($secret, 4)) }}</code>
            <div style="margin-top:10px">
                <button type="button" class="btn" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('totp-secret').dataset.secret);this.textContent='Copied';">{{ __('ui.user.security.copy_key') }}</button>
            </div>
            <p class="small" style="margin-top:10px;max-width:320px">{{ __('ui.user.security.in_your_authenticator_app_choose_enter_a_setup') }}</p>
            <p class="small" style="max-width:320px">In Duo, choose “Enter a setup key”, paste the key exactly as shown (spaces are fine), and use account name <strong>{{ config('app.name', 'FedEx') }}</strong>. Keep this page open — the key stays the same until you enable or cancel.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('portal.security.totp.enable') }}">
        @csrf
        <label>6-digit code from your app
            <input type="text" name="code" inputmode="numeric" maxlength="6" required>
        </label>
        <button class="btn">{{ __('ui.user.security.verify_enable') }}</button>
        <a href="{{ route('portal.security') }}">{{ __('ui.common.actions.cancel') }}</a>
    </form>
</div>
<style>.totp-qr svg{width:220px;height:220px}</style>
@endsection
