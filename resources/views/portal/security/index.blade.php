@extends('layouts.portal')
@section('title', 'Sign-in security')

@section('content')
@if(session('success'))<div class="flash-ok">{{ session('success') }}</div>@endif
@if($errors->any())
    <div class="flash-err">
        <ul style="margin:0;padding-left:18px;">
            @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
        </ul>
    </div>
@endif

@if($recoveryCodes)
<div class="card" style="border:2px solid #FF6200;">
    <h2>Save your recovery codes</h2>
    <p>Each code can be used once if you lose access to your authenticator app. Store them somewhere safe — they cannot be shown again.</p>
    <p style="font-family:monospace;font-size:16px;">{{ implode('  •  ', $recoveryCodes) }}</p>
</div>
@endif

<div class="card">
    <h2>Two-step verification</h2>
    <p>Mode: <strong>{{ $mode }}</strong> · Enrolled methods:
        @forelse($methods as $m)<span class="badge">{{ $m }}</span> @empty<em>none</em>@endforelse
    </p>
    <table>
        <tr><th>Method</th><th>Status</th><th>Action</th></tr>
        <tr>
            <td>Email code</td>
            <td>{{ in_array('email', $methods, true) ? 'Enabled' : 'Not enabled' }}</td>
            <td>
                <form method="POST" action="{{ route('portal.security.methods.email') }}" style="display:inline;">@csrf<button class="btn">Send test code / enable</button></form>
                @if(in_array('email', $methods, true))
                <form method="POST" action="{{ route('portal.security.methods.remove', 'email') }}" style="display:inline;" onsubmit="return confirm('Remove email verification?');">@csrf
                    <input type="password" name="current_password" placeholder="Confirm password" required>
                    <button class="btn">Remove</button></form>
                @endif
            </td>
        </tr>
        <tr>
            <td>Authenticator app (TOTP)</td>
            <td>{{ $user->two_factor_enabled_at ? 'Enabled' : 'Not enabled' }}</td>
            <td>
                <a class="btn" href="{{ route('portal.security.totp.setup') }}">Set up / re-set up</a>
                @if($user->two_factor_enabled_at)
                <form method="POST" action="{{ route('portal.security.totp.disable') }}" style="display:inline;margin-left:8px;" onsubmit="return confirm('Disable authenticator app sign-in?');">@csrf
                    <input type="password" name="current_password" placeholder="Password" required>
                    <input type="text" name="code" placeholder="App code" maxlength="6" required>
                    <button class="btn">Disable</button></form>
                <form method="POST" action="{{ route('portal.security.recovery.regenerate') }}" style="display:inline;margin-left:8px;" onsubmit="return confirm('Generate new recovery codes? Old codes stop working.');">@csrf
                    <input type="password" name="current_password" placeholder="Password" required>
                    <button class="btn">New recovery codes</button></form>
                @endif
            </td>
        </tr>
        <tr>
            <td>Passkeys (fingerprint / face / security key)</td>
            <td>{{ in_array('passkey', $methods, true) ? $passkeys->count() . ' registered' : 'None registered' }}</td>
            <td>
                <button type="button" class="btn" id="passkey-register-btn">Register a passkey</button>
                <span class="field-err" id="passkey-error" style="display:none;"></span>
            </td>
        </tr>
    </table>

    @if($passkeys->isNotEmpty())
    <h3>Your passkeys</h3>
    <ul>
        @foreach($passkeys as $pk)
        <li>
            {{ $pk->alias ?: 'Passkey' }} <span class="small">registered {{ $pk->created_at?->format('Y-m-d') }} · uses {{ $pk->counter ?? 0 }}</span>
            <form method="POST" action="{{ route('portal.security.passkeys.destroy', $pk->id) }}" style="display:inline;" onsubmit="return confirm('Remove this passkey?');">@csrf @method('DELETE')<button class="btn">Remove</button></form>
        </li>
        @endforeach
    </ul>
    @endif
</div>

<div class="card">
    <h2>Sign-in PIN</h2>
    <p>{{ $user->pin_hash ? 'A PIN is set. Enter your current PIN to change it.' : 'Set a 4–6 digit PIN as an alternative way to verify.' }}</p>
    <form method="POST" action="{{ route('portal.security.pin') }}">
        @csrf
        @if($user->pin_hash)
            <label>Current PIN <input type="password" name="current_pin" inputmode="numeric" maxlength="6" required></label>
        @else
            <label>Account password <input type="password" name="current_password" required></label>
        @endif
        <label>New PIN <input type="password" name="pin" inputmode="numeric" maxlength="6" required></label>
        <label>Confirm PIN <input type="password" name="pin_confirmation" inputmode="numeric" maxlength="6" required></label>
        <button class="btn">{{ $user->pin_hash ? 'Change PIN' : 'Set PIN' }}</button>
    </form>
    @if($user->pin_hash)
    <form method="POST" action="{{ route('portal.security.methods.remove', 'pin') }}" style="margin-top:10px;" onsubmit="return confirm('Remove your PIN?');">@csrf
        <input type="password" name="current_password" placeholder="Confirm password" required>
        <button class="btn">Remove PIN</button>
    </form>
    @endif
</div>

<div class="card">
    <h2>Devices &amp; recent sign-ins</h2>
    <p>Active sessions (database): {{ $sessionCount ?? '—' }}</p>
    <form method="POST" action="{{ route('portal.security.sessions.revoke') }}" onsubmit="return confirm('Sign out all other sessions?');">@csrf<button class="btn">Sign out all other sessions</button></form>
    <table style="margin-top:12px;">
        <tr><th>When</th><th>Device</th><th>Browser</th><th>Platform</th><th>IP</th><th>New device</th></tr>
        @forelse($activities as $a)
        <tr>
            <td>{{ $a->created_at->format('Y-m-d H:i') }}</td>
            <td>{{ $a->device ?? '—' }}</td><td>{{ $a->browser ?? '—' }}</td><td>{{ $a->platform ?? '—' }}</td>
            <td>{{ $a->ip ?? '—' }}</td><td>{{ $a->is_new_device ? 'Yes' : 'No' }}</td>
        </tr>
        @empty
        <tr><td colspan="6">No sign-in activity recorded yet.</td></tr>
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
            err.textContent = 'Could not register passkey (' + (e && e.message ? e.message : e) + '). Use a device with biometric or security-key support over HTTPS.';
            err.style.display = 'inline';
        }
    });
})();
</script>
@endsection
