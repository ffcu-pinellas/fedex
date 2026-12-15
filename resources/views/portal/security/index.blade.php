@extends('layouts.portal')
@section('title', __('ui.user.security.sign_in_security'))

@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('ui.user.security.sign_in_security') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('ui.user.security.two_step_verification') }} · {{ __('ui.user.security.mode') }} <strong>{{ $mode }}</strong></p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="{{ route('portal.account') }}">{{ __('fedex.my_account') }}</a>
  </div>
</div>

@if($recoveryCodes)
<div class="card" style="border:2px solid var(--orange);background:#fffdf8">
  <h2>{{ __('ui.user.security.save_your_recovery_codes') }}</h2>
  <p>{{ __('ui.user.security.each_code_can_be_used_once_if_you_lose_access') }}</p>
  <p class="recovery-codes">{{ implode('  •  ', $recoveryCodes) }}</p>
</div>
@endif

<div class="card">
  <div class="card-title">
    <h2>{{ __('ui.user.security.two_step_verification') }}</h2>
    <span class="small">{{ __('ui.user.security.enrolled_methods') }}
      @forelse($methods as $m)<span class="badge green">{{ $m }}</span> @empty<span class="badge grey">{{ __('fedex.none') }}</span>@endforelse
    </span>
  </div>
  @if(app(\App\Services\MfaService::class)->globallySuspended())
    <p class="small" style="margin-top:0;color:#b9002b;font-weight:600">Two-step verification is temporarily suspended for all accounts by an administrator. It will switch back on automatically.</p>
  @elseif($user->isMfaSuspended())
    <p class="small" style="margin-top:0;color:#b9002b;font-weight:600">Two-step verification is temporarily suspended for your account until {{ $user->mfa_suspended_until->format('Y-m-d H:i') }}.</p>
  @elseif($user->mfaEnforcementOverride() === 'exempt')
    <p class="small" style="margin-top:0;font-weight:600">Two-step verification is exempted for your account by an administrator (you will not be challenged at sign-in).</p>
  @elseif($user->mfaEnforcementOverride() === 'required')
    <p class="small" style="margin-top:0;font-weight:600">Two-step verification is always required for your account.</p>
  @endif

  <div class="method-row">
    <div>
      <b>{{ __('ui.common.status.email_code') }}</b>
      <div class="small">
        {{ in_array('email', $methods, true) ? __('ui.common.status.enabled') : __('ui.common.status.not_enabled') }}
        — {{ __('ui.user.security.send_test_code_enable') }}
      </div>
    </div>
    <div class="btn-group">
      <form method="POST" action="{{ route('portal.security.methods.email') }}">
        @csrf
        <button class="btn sm light" type="submit">{{ __('ui.user.security.send_test_code_enable') }}</button>
      </form>
      @if(in_array('email', $methods, true))
        <form method="POST" action="{{ route('portal.security.methods.remove', 'email') }}" class="inline-form" data-confirm="{{ __('ui.user.security.remove_email_verification') }}">
          @csrf
          <input type="password" name="current_password" placeholder="{{ __('ui.user.security.confirm_password') }}" required autocomplete="current-password" aria-label="{{ __('ui.user.security.confirm_password') }}" style="max-width:180px">
          <button class="btn sm light" type="submit">{{ __('ui.common.actions.remove') }}</button>
        </form>
      @endif
    </div>
  </div>

  <div class="method-row">
    <div>
      <b>{{ __('ui.common.status.authenticator_app_totp') }}</b>
      <div class="small">{{ $user->two_factor_enabled_at ? __('ui.common.status.enabled') : __('ui.common.status.not_enabled') }}</div>
    </div>
    <div class="btn-group">
      <a class="btn sm light" href="{{ route('portal.security.totp.setup') }}">{{ __('ui.user.security.set_up_re_set_up') }}</a>
      @if($user->two_factor_enabled_at)
        <form method="POST" action="{{ route('portal.security.totp.disable') }}" class="inline-form" data-confirm="{{ __('ui.user.security.disable_authenticator_app_sign_in') }}">
          @csrf
          <input type="password" name="current_password" placeholder="{{ __('ui.common.fields.password') }}" required autocomplete="current-password" aria-label="{{ __('ui.common.fields.password') }}" style="max-width:160px">
          <input type="text" name="code" placeholder="{{ __('ui.user.security.app_code') }}" maxlength="6" inputmode="numeric" required aria-label="{{ __('ui.user.security.app_code') }}" style="max-width:120px">
          <button class="btn sm light" type="submit">{{ __('ui.common.actions.disable') }}</button>
        </form>
        <form method="POST" action="{{ route('portal.security.recovery.regenerate') }}" class="inline-form" data-confirm="{{ __('ui.user.security.generate_new_recovery_codes_old_codes_stop_wor') }}">
          @csrf
          <input type="password" name="current_password" placeholder="{{ __('ui.common.fields.password') }}" required autocomplete="current-password" aria-label="{{ __('ui.common.fields.password') }}" style="max-width:160px">
          <button class="btn sm light" type="submit">{{ __('ui.user.security.new_recovery_codes') }}</button>
        </form>
      @endif
    </div>
  </div>

  <div class="method-row">
    <div>
      <b>{{ __('ui.user.security.passkeys_fingerprint_face_security_key') }}</b>
      <div class="small">{{ in_array('passkey', $methods, true) ? $passkeys->count() . ' ' . __('ui.admin.users.passkeys') : __('ui.common.status.none_registered') }}</div>
    </div>
    <div class="btn-group">
      <button type="button" class="btn sm light" id="passkey-register-btn">{{ __('ui.user.security.register_a_passkey') }}</button>
      <span class="field-err" id="passkey-error" style="display:none;"></span>
    </div>
  </div>

  @if($passkeys->isNotEmpty())
    <h3 class="section-title">{{ __('ui.user.security.your_passkeys') }}</h3>
    <div class="data-list">
      @foreach($passkeys as $pk)
        <div class="method-row">
          <div>
            <b>{{ $pk->alias ?: __('ui.common.status.passkey') }}</b>
            <div class="small">{{ __('fedex.registered') }} {{ $pk->created_at?->format('Y-m-d') }} · uses {{ $pk->counter ?? 0 }}</div>
          </div>
          <form method="POST" action="{{ route('portal.security.passkeys.destroy', $pk->id) }}" data-confirm="{{ __('ui.user.security.remove_this_passkey') }}">
            @csrf @method('DELETE')
            <button class="btn sm light" type="submit">{{ __('ui.common.actions.remove') }}</button>
          </form>
        </div>
      @endforeach
    </div>
  @endif
</div>

<div class="card">
  <h2>{{ __('ui.user.security.sign_in_pin') }}</h2>
  <p class="small" style="margin-top:0">{{ $user->pin_hash ? 'A PIN is set. Enter your current PIN to change it.' : 'Set a 4–6 digit PIN as an alternative way to verify.' }}</p>
  <form method="POST" action="{{ route('portal.security.pin') }}">
    @csrf
    <div class="frow3">
      @if($user->pin_hash)
        <div>
          <label class="f" for="pin-current">{{ __('ui.user.security.current_pin') }}</label>
          <input id="pin-current" type="password" name="current_pin" inputmode="numeric" maxlength="6" required autocomplete="off">
        </div>
      @else
        <div>
          <label class="f" for="pin-password">{{ __('ui.user.security.account_password') }}</label>
          <input id="pin-password" type="password" name="current_password" required autocomplete="current-password">
        </div>
      @endif
      <div>
        <label class="f" for="pin-new">{{ __('ui.user.security.new_pin') }}</label>
        <input id="pin-new" type="password" name="pin" inputmode="numeric" maxlength="6" required autocomplete="off">
      </div>
      <div>
        <label class="f" for="pin-confirm">{{ __('ui.user.security.confirm_pin') }}</label>
        <input id="pin-confirm" type="password" name="pin_confirmation" inputmode="numeric" maxlength="6" required autocomplete="off">
      </div>
    </div>
    <div class="btn-group" style="margin-top:14px">
      <button class="btn" type="submit">{{ $user->pin_hash ? 'Change PIN' : 'Set PIN' }}</button>
    </div>
  </form>
  @if($user->pin_hash)
    <hr>
    <form method="POST" action="{{ route('portal.security.methods.remove', 'pin') }}" class="inline-form" data-confirm="{{ __('ui.user.security.remove_your_pin') }}">
      @csrf
      <input type="password" name="current_password" placeholder="{{ __('ui.user.security.confirm_password') }}" required autocomplete="current-password" aria-label="{{ __('ui.user.security.confirm_password') }}" style="max-width:220px">
      <button class="btn sm light" type="submit">{{ __('ui.common.shared.remove_pin') }}</button>
    </form>
  @endif
</div>

<div class="card flush">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('ui.user.security.devices_recent_sign_ins') }}</h2>
      <span class="small">{{ __('ui.common.status.active_sessions_database') }} {{ $sessionCount ?? '—' }}</span>
    </div>
    <form method="POST" action="{{ route('portal.security.sessions.revoke') }}" data-confirm="{{ __('ui.user.security.sign_out_all_other_sessions') }}">
      @csrf
      <button class="btn light sm" type="submit">{{ __('ui.common.actions.sign_out_all_other_sessions') }}</button>
    </form>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('ui.common.fields.when') }}</th>
          <th>{{ __('ui.common.fields.device') }}</th>
          <th>{{ __('ui.common.fields.browser') }}</th>
          <th>{{ __('ui.common.fields.platform') }}</th>
          <th>IP</th>
          <th>{{ __('ui.common.status.new_device') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($activities as $a)
        <tr>
          <td class="small">{{ $a->created_at->format('Y-m-d H:i') }}</td>
          <td>{{ $a->device ?? '—' }}</td>
          <td>{{ $a->browser ?? '—' }}</td>
          <td>{{ $a->platform ?? '—' }}</td>
          <td class="mono small">{{ $a->ip ?? '—' }}</td>
          <td>@if($a->is_new_device)<span class="badge blue">{{ __('ui.common.status.new_device') }}</span>@else<span class="muted">—</span>@endif</td>
        </tr>
      @empty
        <tr><td colspan="6"><div class="empty-state"><p>{{ __('ui.user.security.no_sign_in_activity_recorded_yet') }}</p></div></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<script src="/portal-assets/webauthn.js?v=20261214b"></script>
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
