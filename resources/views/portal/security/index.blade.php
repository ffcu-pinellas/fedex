@extends('layouts.portal')
@section('title', __('ui.user.security.sign_in_security'))

@section('content')

@if($recoveryCodes)
<div class="card" style="border:2px solid #FF6200;">
    <h2>{{ __('ui.user.security.save_your_recovery_codes') }}</h2>
    <p>{{ __('ui.user.security.each_code_can_be_used_once_if_you_lose_access') }}</p>
    <p style="font-family:monospace;font-size:16px;">{{ implode('  •  ', $recoveryCodes) }}</p>
</div>
@endif

<div class="card">
    <h2>{{ __('ui.user.security.two_step_verification') }}</h2>
    <p>{{ __('ui.user.security.mode') }} <strong>{{ $mode }}</strong> · {{ __('ui.user.security.enrolled_methods') }}
        @forelse($methods as $m)<span class="badge">{{ $m }}</span> @empty<em>none</em>@endforelse
    </p>
    <table>
        <tr><th>{{ __('ui.common.fields.method') }}</th><th>Status</th><th>Action</th></tr>
        <tr>
            <td>{{ __('ui.common.status.email_code') }}</td>
            <td>{{ in_array('email', $methods, true) ? __('ui.common.status.enabled') : __('ui.common.status.not_enabled') }}</td>
            <td>
                <form method="POST" action="{{ route('portal.security.methods.email') }}" style="display:inline;">@csrf<button class="btn">{{ __('ui.user.security.send_test_code_enable') }}</button></form>
                @if(in_array('email', $methods, true))
                <form method="POST" action="{{ route('portal.security.methods.remove', 'email') }}" style="display:inline;" onsubmit="return confirm('{{ __('ui.user.security.remove_email_verification') }}');">@csrf
                    <input type="password" name="current_password" placeholder="{{ __('ui.user.security.confirm_password') }}" required>
                    <button class="btn">{{ __('ui.common.actions.remove') }}</button></form>
                @endif
            </td>
        </tr>
        <tr>
            <td>{{ __('ui.common.status.authenticator_app_totp') }}</td>
            <td>{{ $user->two_factor_enabled_at ? __('ui.common.status.enabled') : __('ui.common.status.not_enabled') }}</td>
            <td>
                <a class="btn" href="{{ route('portal.security.totp.setup') }}">{{ __('ui.user.security.set_up_re_set_up') }}</a>
                @if($user->two_factor_enabled_at)
                <form method="POST" action="{{ route('portal.security.totp.disable') }}" style="display:inline;margin-left:8px;" onsubmit="return confirm('{{ __('ui.user.security.disable_authenticator_app_sign_in') }}');">@csrf
                    <input type="password" name="current_password" placeholder="{{ __('ui.common.fields.password') }}" required>
                    <input type="text" name="code" placeholder="{{ __('ui.user.security.app_code') }}" maxlength="6" required>
                    <button class="btn">{{ __('ui.common.actions.disable') }}</button></form>
                <form method="POST" action="{{ route('portal.security.recovery.regenerate') }}" style="display:inline;margin-left:8px;" onsubmit="return confirm('{{ __('ui.user.security.generate_new_recovery_codes_old_codes_stop_wor') }}');">@csrf
                    <input type="password" name="current_password" placeholder="{{ __('ui.common.fields.password') }}" required>
                    <button class="btn">{{ __('ui.user.security.new_recovery_codes') }}</button></form>
                @endif
            </td>
        </tr>
        <tr>
            <td>{{ __('ui.user.security.passkeys_fingerprint_face_security_key') }}</td>
            <td>{{ in_array('passkey', $methods, true) ? $passkeys->count() . ' registered' : __('ui.common.status.none_registered') }}</td>
            <td>
                <button type="button" class="btn" id="passkey-register-btn">{{ __('ui.user.security.register_a_passkey') }}</button>
                <span class="field-err" id="passkey-error" style="display:none;"></span>
            </td>
        </tr>
    </table>

    @if($passkeys->isNotEmpty())
    <h3>{{ __('ui.user.security.your_passkeys') }}</h3>
    <ul>
        @foreach($passkeys as $pk)
        <li>
            {{ $pk->alias ?: __('ui.common.status.passkey') }} <span class="small">registered {{ $pk->created_at?->format('Y-m-d') }} · uses {{ $pk->counter ?? 0 }}</span>
            <form method="POST" action="{{ route('portal.security.passkeys.destroy', $pk->id) }}" style="display:inline;" onsubmit="return confirm('{{ __('ui.user.security.remove_this_passkey') }}');">@csrf @method('DELETE')<button class="btn">{{ __('ui.common.actions.remove') }}</button></form>
        </li>
        @endforeach
    </ul>
    @endif
</div>

<div class="card">
    <h2>{{ __('ui.user.security.sign_in_pin') }}</h2>
    <p>{{ $user->pin_hash ? 'A PIN is set. Enter your current PIN to change it.' : 'Set a 4–6 digit PIN as an alternative way to verify.' }}</p>
    <form method="POST" action="{{ route('portal.security.pin') }}">
        @csrf
        @if($user->pin_hash)
            <label>{{ __('ui.user.security.current_pin') }} <input type="password" name="current_pin" inputmode="numeric" maxlength="6" required></label>
        @else
            <label>{{ __('ui.user.security.account_password') }} <input type="password" name="current_password" required></label>
        @endif
        <label>{{ __('ui.user.security.new_pin') }} <input type="password" name="pin" inputmode="numeric" maxlength="6" required></label>
        <label>{{ __('ui.user.security.confirm_pin') }} <input type="password" name="pin_confirmation" inputmode="numeric" maxlength="6" required></label>
        <button class="btn">{{ $user->pin_hash ? 'Change PIN' : 'Set PIN' }}</button>
    </form>
    @if($user->pin_hash)
    <form method="POST" action="{{ route('portal.security.methods.remove', 'pin') }}" style="margin-top:10px;" onsubmit="return confirm('{{ __('ui.user.security.remove_your_pin') }}');">@csrf
        <input type="password" name="current_password" placeholder="{{ __('ui.user.security.confirm_password') }}" required>
        <button class="btn">{{ __('ui.common.shared.remove_pin') }}</button>
    </form>
    @endif
</div>

<div class="card">
    <h2>{{ __('ui.user.security.devices_recent_sign_ins') }}</h2>
    <p>{{ __('ui.common.status.active_sessions_database') }} {{ $sessionCount ?? '—' }}</p>
    <form method="POST" action="{{ route('portal.security.sessions.revoke') }}" onsubmit="return confirm('{{ __('ui.user.security.sign_out_all_other_sessions') }}');">@csrf<button class="btn">{{ __('ui.common.actions.sign_out_all_other_sessions') }}</button></form>
    <table style="margin-top:12px;">
        <tr><th>{{ __('ui.common.fields.when') }}</th><th>{{ __('ui.common.fields.device') }}</th><th>{{ __('ui.common.fields.browser') }}</th><th>{{ __('ui.common.fields.platform') }}</th><th>IP</th><th>{{ __('ui.common.status.new_device') }}</th></tr>
        @forelse($activities as $a)
        <tr>
            <td>{{ $a->created_at->format('Y-m-d H:i') }}</td>
            <td>{{ $a->device ?? '—' }}</td><td>{{ $a->browser ?? '—' }}</td><td>{{ $a->platform ?? '—' }}</td>
            <td>{{ $a->ip ?? '—' }}</td><td>{{ $a->is_new_device ? 'Yes' : 'No' }}</td>
        </tr>
        @empty
        <tr><td colspan="6">{{ __('ui.user.security.no_sign_in_activity_recorded_yet') }}</td></tr>
        @endforelse
    </table>
</div>

<script src="/portal-assets/webauthn.js"></script>
<script>
(function () {
    var btn = document.getElementById('passkey-register-btn');
    var err = document.getElementById('passkey-error');
    if (!btn) return;
    btn.addEventListener('click', async function () {
        err.style.display = 'none';
        try {
            var wa = new WebAuthn({registerOptions: '/webauthn/register/options', register: '/webauthn/register'}, {}, false, '{{ csrf_token() }}');
            await wa.register({});
            window.location.reload();
        } catch (e) {
            err.textContent = '{{ __('ui.user.security.could_not_register_passkey') }}' + (e && e.message ? e.message : e) + '). Use a device with biometric or security-key support over HTTPS.';
            err.style.display = 'inline';
        }
    });
})();
</script>
@endsection
