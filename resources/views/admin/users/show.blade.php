@extends('layouts.portal')
@section('title', __('ui.admin.users.user_detail'))
@section('content')
<h1 class="page">{{ $account->name }}</h1>
<p class="subtitle">{{ $account->email }} · <span class="badge">{{ ucwords(str_replace('_', ' ', $account->role)) }}</span>
{{ $account->is_active ? __('ui.common.status.active') : __('ui.common.status.suspended') }} · Shipments: {{ $account->shipments_count }} own / {{ $account->assigned_shipments_count ?? 0 }} assigned · Documents: {{ $account->documents_count }}</p>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.users.account') }}</h2>
    <table>
        <tr><th>{{ __('ui.common.fields.phone') }}</th><td>{{ $account->phone ?: '—' }}</td></tr>
        <tr><th>{{ __('ui.common.fields.branch') }}</th><td>{{ $account->branch ?: '—' }}</td></tr>
        <tr><th>{{ __('ui.common.fields.supervisor') }}</th><td>{{ $account->supervisor?->name ?? '—' }}</td></tr>
        <tr><th>{{ __('ui.admin.users.last_login') }}</th><td>{{ $account->last_login_at?->format('Y-m-d H:i') ?? '—' }}</td></tr>
        <tr><th>{{ __('ui.admin.users.mfa_methods') }}</th><td>{{ implode(', ', $account->mfaMethods()) ?: 'none' }}</td></tr>
        <tr><th>{{ __('ui.admin.users.passkeys') }}</th><td>{{ $passkeys->count() }}</td></tr>
        <tr><th>{{ __('ui.admin.users.preferred_locale') }}</th><td>{{ $account->preferred_locale }}</td></tr>
    </table>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
        <form method="POST" action="{{ route('admin.users.toggle', $account) }}">@csrf<button class="btn light sm">{{ $account->is_active ? __('ui.common.actions.suspend') : __('ui.common.actions.activate') }}</button></form>
        <form method="POST" action="{{ route('admin.users.reset-password', $account) }}" onsubmit="return confirm('{{ __('ui.admin.users.reset_password') }}')">@csrf<button class="btn light sm">{{ __('ui.common.actions.reset_password_2') }}</button></form>
        <form method="POST" action="{{ route('admin.users.force-logout', $account) }}" onsubmit="return confirm('{{ __('ui.admin.users.revoke_all_sessions') }}')">@csrf<button class="btn light sm">{{ __('ui.admin.users.force_logout_everywhere') }}</button></form>
        @if($account->id !== auth()->id() && $account->is_active)
        <form method="POST" action="{{ route('admin.users.impersonate', $account) }}" onsubmit="return confirm('{{ __('ui.admin.users.impersonate_this_user') }}')">@csrf<button class="btn light sm">{{ __('ui.common.actions.impersonate') }}</button></form>
        @endif
    </div>
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.users.delivery_preferences_standing_instructions_vac') }}</h2>
    <form method="POST" action="{{ route('admin.users.controls.delivery', $account) }}">
        @csrf
        <label class="f">{{ __('ui.admin.users.standing_delivery_instructions') }}</label>
        <textarea name="delivery_instructions" rows="3" placeholder="{{ __('ui.admin.users.e_g_leave_at_front_door_sign_remotely') }}">{{ $account->delivery_instructions }}</textarea>
        <div class="frow3">
            <div><label class="f">{{ __('ui.admin.users.vacation_start') }}</label><input type="date" name="vacation_start" value="{{ $account->vacation_start?->format('Y-m-d') }}"></div>
            <div><label class="f">{{ __('ui.admin.users.vacation_end') }}</label><input type="date" name="vacation_end" value="{{ $account->vacation_end?->format('Y-m-d') }}"></div>
            <div><label class="f">{{ __('ui.admin.users.preferred_language') }}</label>
                <select name="preferred_locale">
                    <option value="en" {{ $account->preferred_locale === 'en' ? 'selected' : '' }}>{{ __('ui.admin.users.english_en') }}</option>
                    <option value="es" {{ $account->preferred_locale === 'es' ? 'selected' : '' }}>{{ __('ui.admin.users.espanol_es') }}</option>
                </select></div>
        </div>
        <label style="display:flex;gap:8px;align-items:center;margin-top:8px">
            <input type="checkbox" name="remote_sign_default" value="1" {{ $account->remote_sign_default ? 'checked' : '' }}> {{ __('ui.admin.users.remote_signature_by_default_for_this_customer') }}
        </label>
        <div style="margin-top:12px"><button class="btn orange">{{ __('ui.common.actions.save_delivery_preferences') }}</button></div>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.users.incoming_shipments_for_this_customer') }}</h2>
    <table>
        <tr><th>{{ __('ui.common.fields.tracking') }}</th><th>From</th><th>Status</th><th>{{ __('ui.common.fields.when') }}</th></tr>
        @forelse($incomingShipments as $s)
        <tr><td><a href="{{ route('admin.shipments.show', $s) }}">{{ $s->tracking_number }}</a></td><td>{{ $s->sender_name }}</td><td>{{ $s->statusLabel() }}</td><td>{{ $s->created_at->format('Y-m-d H:i') }}</td></tr>
        @empty<tr><td colspan="4">{{ __('ui.admin.users.no_incoming_shipments') }}</td></tr>@endforelse
    </table>
    <p class="small">{{ __('ui.admin.users.manage_a_shipment_s_status_delivery_instructio') }}</p>

    <h3 style="color:var(--purple-dark);margin-top:22px">{{ __('ui.common.nav.shipment_templates') }}</h3>
    <table>
        <tr><th>Name</th><th>{{ __('ui.common.fields.created') }}</th><th></th></tr>
        @forelse($templates as $t)
        <tr><td>{{ $t->name }}</td><td>{{ $t->created_at->format('Y-m-d') }}</td>
            <td><form method="POST" action="{{ route('admin.users.controls.template.delete', [$account, $t]) }}" onsubmit="return confirm('{{ __('ui.common.shared.delete_this_template') }}')">@csrf<button class="btn light sm">{{ __('ui.common.actions.delete') }}</button></form></td></tr>
        @empty<tr><td colspan="3">{{ __('ui.admin.users.no_templates') }}</td></tr>@endforelse
    </table>
    <form method="POST" action="{{ route('admin.users.controls.template.store', $account) }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-top:12px">
        @csrf
        <div><label class="f">{{ __('ui.admin.users.new_template_name') }}</label><input type="text" name="name" required placeholder="e.g. Weekly return"></div>
        <div><label class="f">{{ __('ui.admin.users.copy_from_tracking_number') }}</label><input type="text" name="tracking_number" required placeholder="281397569145"></div>
        <button class="btn">{{ __('ui.common.actions.add_template') }}</button>
    </form>

    <h3 style="color:var(--purple-dark);margin-top:22px">{{ __('ui.admin.users.claims_by_this_customer') }}</h3>
    @forelse($userClaims as $c)
      <div class="small" style="margin-top:6px"><a href="{{ route('admin.claims.show', $c) }}"><b>CL-{{ $c->id }}</b></a> {{ $c->subject }} <span class="badge">{{ $c->statusLabel() }}</span></div>
    @empty<p class="small">{{ __('ui.admin.users.no_claims') }}</p>@endforelse
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.users.staff_details_position_department_pay') }}</h2>
    <form method="POST" action="{{ route('admin.users.controls.staff', $account) }}">
        @csrf
        <div class="frow3">
            <div><label class="f">Position</label><input type="text" name="position" value="{{ $account->position }}" placeholder="{{ __('ui.admin.users.e_g_courier_dispatcher_supervisor') }}"></div>
            <div><label class="f">{{ __('ui.common.shared.department') }}</label><input type="text" name="department" value="{{ $account->department }}" placeholder="{{ __('ui.admin.users.e_g_operations') }}"></div>
            <div><label class="f">Hourly rate ($)</label><input type="number" step="0.01" min="0" name="hourly_rate" value="{{ $account->hourly_rate }}"></div>
        </div>
        <div style="margin-top:10px"><button class="btn">{{ __('ui.common.actions.save_staff_details') }}</button></div>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.users.sign_in_security_admin_managed') }}</h2>
    <table>
        <tr><th>{{ __('ui.admin.users.mfa_methods') }}</th><td>{{ implode(', ', $account->mfaMethods()) ?: 'none enrolled' }}</td></tr>
        <tr><th>{{ __('ui.common.status.mfa_lockout') }}</th><td>{{ $account->isMfaLocked() ? ('Locked until ' . $account->mfa_locked_until->format('Y-m-d H:i')) : __('ui.common.status.not_locked') }} (failed attempts: {{ $account->mfa_failed_attempts ?? 0 }})</td></tr>
        <tr><th>{{ __('ui.admin.users.passkeys') }}</th><td>{{ $passkeys->count() }} registered</td></tr>
        <tr><th>{{ __('ui.common.shared.authenticator_app') }}</th><td>{{ $account->two_factor_secret ? __('ui.common.status.enrolled') : __('ui.common.status.not_enrolled') }}</td></tr>
        <tr><th>{{ __('ui.common.shared.pin') }}</th><td>{{ $account->pin_hash ? 'Set' : __('ui.common.status.not_set') }}</td></tr>
    </table>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}">@csrf<input type="hidden" name="action" value="clear_lock"><button class="btn light sm">{{ __('ui.admin.users.clear_mfa_lockout') }}</button></form>
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}" data-confirm="Remove authenticator app for this user?">@csrf<input type="hidden" name="action" value="remove_totp"><button class="btn light sm">{{ __('ui.admin.users.remove_authenticator_app') }}</button></form>
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}" data-confirm="Remove all passkeys for this user?">@csrf<input type="hidden" name="action" value="remove_passkeys"><button class="btn light sm">{{ __('ui.admin.users.remove_all_passkeys') }}</button></form>
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}" onsubmit="return confirm('{{ __('ui.admin.users.remove_pin_for_this_user') }}')">@csrf<input type="hidden" name="action" value="remove_pin"><button class="btn light sm">{{ __('ui.common.shared.remove_pin') }}</button></form>
        @if(!in_array('email', $account->mfaMethods(), true))<form method="POST" action="{{ route('admin.users.controls.security', $account) }}">@csrf<input type="hidden" name="action" value="enable_email_otp"><button class="btn light sm">{{ __('ui.common.actions.enable_email_otp_method') }}</button></form>@endif
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}">@csrf<input type="hidden" name="action" value="remove_email_otp"><button class="btn light sm">{{ __('ui.common.actions.disable_email_otp_method') }}</button></form>
    </div>
    <p class="small" style="margin-top:10px">{{ __('ui.admin.users.password_resets_force_logout_suspension_and_im') }}</p>
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.dashboard.recent_shipments') }}</h2>
    <table>
        <tr><th>{{ __('ui.common.fields.tracking') }}</th><th>Route</th><th>Status</th><th>{{ __('ui.common.fields.when') }}</th></tr>
        @forelse($recentShipments as $s)
        <tr><td><a href="{{ route('admin.shipments.show', $s) }}">{{ $s->tracking_number }}</a></td><td>{{ $s->routeSummary() }}</td><td>{{ $s->statusLabel() }}</td><td>{{ $s->created_at->format('Y-m-d H:i') }}</td></tr>
        @empty<tr><td colspan="4">{{ __('ui.common.shared.no_shipments') }}</td></tr>@endforelse
    </table>
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.users.recent_sign_ins') }}</h2>
    <table>
        <tr><th>{{ __('ui.common.fields.when') }}</th><th>{{ __('ui.common.fields.device') }}</th><th>{{ __('ui.common.fields.browser') }}</th><th>{{ __('ui.common.fields.platform') }}</th><th>IP</th><th>{{ __('ui.common.status.new') }}</th></tr>
        @forelse($activities as $a)
        <tr><td>{{ $a->created_at->format('Y-m-d H:i') }}</td><td>{{ $a->device }}</td><td>{{ $a->browser }}</td><td>{{ $a->platform }}</td><td>{{ $a->ip }}</td><td>{{ $a->is_new_device ? 'Yes' : 'No' }}</td></tr>
        @empty<tr><td colspan="6">{{ __('ui.admin.users.no_sign_in_activity') }}</td></tr>@endforelse
    </table>
</div>

<div class="card" style="border:2px solid #b9002b">
    <h2 style="margin-top:0;color:#b9002b">{{ __('ui.admin.users.danger_zone_permanently_delete_account') }}</h2>
    <p>{{ __('ui.admin.users.this_hard_deletes_the_account_revokes_sessions') }}<a href="{{ route('admin.deleted-accounts.index') }}">{{ __('ui.admin.deleted-accounts.deleted_accounts') }}</a>).</p>
    <form method="POST" action="{{ route('admin.users.destroy', $account) }}" onsubmit="return confirm('Permanently delete {{ $account->email }}? This cannot be undone.');">
        @csrf @method('DELETE')
        <label class="f">{{ __('ui.admin.users.type_the_account_email_to_confirm') }}</label>
        <input type="email" name="confirm_email" required placeholder="{{ $account->email }}">
        <label class="f">{{ __('ui.admin.users.reason_stored_on_the_tombstone') }}</label>
        <input type="text" name="reason" placeholder="{{ __('ui.admin.users.e_g_customer_request_2026_12_12') }}">
        <button class="btn" style="margin-top:12px;background:#b9002b" type="submit">{{ __('ui.admin.users.permanently_delete_account') }}</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.users.recent_audit_activity') }}</h2>
    <table>
        <tr><th>{{ __('ui.common.fields.when') }}</th><th>Action</th><th>{{ __('ui.common.fields.details_2') }}</th><th>IP</th></tr>
        @forelse($audit as $log)
        <tr><td>{{ $log->created_at->format('Y-m-d H:i') }}</td><td>{{ $log->action }}</td><td>{{ Str::limit((string) $log->details, 120) }}</td><td>{{ $log->ip ?? '—' }}</td></tr>
        @empty<tr><td colspan="4">{{ __('ui.admin.users.no_audit_entries') }}</td></tr>@endforelse
    </table>
</div>
@endsection
