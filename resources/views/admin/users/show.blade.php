@extends('layouts.portal')
@section('title', 'User detail')
@section('content')
<h1 class="page">{{ $account->name }}</h1>
<p class="subtitle">{{ $account->email }} · <span class="badge">{{ ucwords(str_replace('_', ' ', $account->role)) }}</span>
{{ $account->is_active ? 'Active' : 'Suspended' }} · Shipments: {{ $account->shipments_count }} own / {{ $account->assigned_shipments_count ?? 0 }} assigned · Documents: {{ $account->documents_count }}</p>

<div class="card">
    <h2 style="margin-top:0">Account</h2>
    <table>
        <tr><th>Phone</th><td>{{ $account->phone ?: '—' }}</td></tr>
        <tr><th>Branch</th><td>{{ $account->branch ?: '—' }}</td></tr>
        <tr><th>Supervisor</th><td>{{ $account->supervisor?->name ?? '—' }}</td></tr>
        <tr><th>Last login</th><td>{{ $account->last_login_at?->format('Y-m-d H:i') ?? '—' }}</td></tr>
        <tr><th>MFA methods</th><td>{{ implode(', ', $account->mfaMethods()) ?: 'none' }}</td></tr>
        <tr><th>Passkeys</th><td>{{ $passkeys->count() }}</td></tr>
        <tr><th>Preferred locale</th><td>{{ $account->preferred_locale }}</td></tr>
    </table>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
        <form method="POST" action="{{ route('admin.users.toggle', $account) }}">@csrf<button class="btn light sm">{{ $account->is_active ? 'Suspend' : 'Activate' }}</button></form>
        <form method="POST" action="{{ route('admin.users.reset-password', $account) }}" onsubmit="return confirm('Reset password?')">@csrf<button class="btn light sm">Reset password</button></form>
        <form method="POST" action="{{ route('admin.users.force-logout', $account) }}" onsubmit="return confirm('Revoke all sessions?')">@csrf<button class="btn light sm">Force logout everywhere</button></form>
        @if($account->id !== auth()->id() && $account->is_active)
        <form method="POST" action="{{ route('admin.users.impersonate', $account) }}" onsubmit="return confirm('Impersonate this user?')">@csrf<button class="btn light sm">Impersonate</button></form>
        @endif
    </div>
</div>

<div class="card">
    <h2 style="margin-top:0">Delivery preferences, standing instructions &amp; vacation (admin-managed)</h2>
    <form method="POST" action="{{ route('admin.users.controls.delivery', $account) }}">
        @csrf
        <label class="f">Standing delivery instructions</label>
        <textarea name="delivery_instructions" rows="3" placeholder="e.g. Leave at front door, sign remotely…">{{ $account->delivery_instructions }}</textarea>
        <div class="frow3">
            <div><label class="f">Vacation start</label><input type="date" name="vacation_start" value="{{ $account->vacation_start?->format('Y-m-d') }}"></div>
            <div><label class="f">Vacation end</label><input type="date" name="vacation_end" value="{{ $account->vacation_end?->format('Y-m-d') }}"></div>
            <div><label class="f">Preferred language</label>
                <select name="preferred_locale">
                    <option value="en" {{ $account->preferred_locale === 'en' ? 'selected' : '' }}>English (EN)</option>
                    <option value="es" {{ $account->preferred_locale === 'es' ? 'selected' : '' }}>Español (ES)</option>
                </select></div>
        </div>
        <label style="display:flex;gap:8px;align-items:center;margin-top:8px">
            <input type="checkbox" name="remote_sign_default" value="1" {{ $account->remote_sign_default ? 'checked' : '' }}> Remote signature by default for this customer
        </label>
        <div style="margin-top:12px"><button class="btn orange">Save delivery preferences</button></div>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">Incoming shipments for this customer</h2>
    <table>
        <tr><th>Tracking</th><th>From</th><th>Status</th><th>When</th></tr>
        @forelse($incomingShipments as $s)
        <tr><td><a href="{{ route('admin.shipments.show', $s) }}">{{ $s->tracking_number }}</a></td><td>{{ $s->sender_name }}</td><td>{{ $s->statusLabel() }}</td><td>{{ $s->created_at->format('Y-m-d H:i') }}</td></tr>
        @empty<tr><td colspan="4">No incoming shipments.</td></tr>@endforelse
    </table>
    <p class="small">Manage a shipment&rsquo;s status, delivery instructions, hold location and COD from its page above.</p>

    <h3 style="color:var(--purple-dark);margin-top:22px">Shipment templates</h3>
    <table>
        <tr><th>Name</th><th>Created</th><th></th></tr>
        @forelse($templates as $t)
        <tr><td>{{ $t->name }}</td><td>{{ $t->created_at->format('Y-m-d') }}</td>
            <td><form method="POST" action="{{ route('admin.users.controls.template.delete', [$account, $t]) }}" onsubmit="return confirm('Delete this template?')">@csrf<button class="btn light sm">Delete</button></form></td></tr>
        @empty<tr><td colspan="3">No templates.</td></tr>@endforelse
    </table>
    <form method="POST" action="{{ route('admin.users.controls.template.store', $account) }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-top:12px">
        @csrf
        <div><label class="f">New template name</label><input type="text" name="name" required placeholder="e.g. Weekly return"></div>
        <div><label class="f">Copy from tracking number</label><input type="text" name="tracking_number" required placeholder="281397569145"></div>
        <button class="btn">Add template</button>
    </form>

    <h3 style="color:var(--purple-dark);margin-top:22px">Claims by this customer</h3>
    @forelse($userClaims as $c)
      <div class="small" style="margin-top:6px"><a href="{{ route('admin.claims.show', $c) }}"><b>CL-{{ $c->id }}</b></a> {{ $c->subject }} <span class="badge">{{ $c->statusLabel() }}</span></div>
    @empty<p class="small">No claims.</p>@endforelse
</div>

<div class="card">
    <h2 style="margin-top:0">Staff details (position / department / pay)</h2>
    <form method="POST" action="{{ route('admin.users.controls.staff', $account) }}">
        @csrf
        <div class="frow3">
            <div><label class="f">Position</label><input type="text" name="position" value="{{ $account->position }}" placeholder="e.g. Courier, Dispatcher, Supervisor"></div>
            <div><label class="f">Department</label><input type="text" name="department" value="{{ $account->department }}" placeholder="e.g. Operations"></div>
            <div><label class="f">Hourly rate ($)</label><input type="number" step="0.01" min="0" name="hourly_rate" value="{{ $account->hourly_rate }}"></div>
        </div>
        <div style="margin-top:10px"><button class="btn">Save staff details</button></div>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">Sign-in Security (admin-managed)</h2>
    <table>
        <tr><th>MFA methods</th><td>{{ implode(', ', $account->mfaMethods()) ?: 'none enrolled' }}</td></tr>
        <tr><th>MFA lockout</th><td>{{ $account->isMfaLocked() ? ('Locked until ' . $account->mfa_locked_until->format('Y-m-d H:i')) : 'Not locked' }} (failed attempts: {{ $account->mfa_failed_attempts ?? 0 }})</td></tr>
        <tr><th>Passkeys</th><td>{{ $passkeys->count() }} registered</td></tr>
        <tr><th>Authenticator app</th><td>{{ $account->two_factor_secret ? 'Enrolled' : 'Not enrolled' }}</td></tr>
        <tr><th>PIN</th><td>{{ $account->pin_hash ? 'Set' : 'Not set' }}</td></tr>
    </table>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}">@csrf<input type="hidden" name="action" value="clear_lock"><button class="btn light sm">Clear MFA lockout</button></form>
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}" onsubmit="return confirm('Remove authenticator app for this user?')">@csrf<input type="hidden" name="action" value="remove_totp"><button class="btn light sm">Remove authenticator app</button></form>
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}" onsubmit="return confirm('Remove all passkeys for this user?')">@csrf<input type="hidden" name="action" value="remove_passkeys"><button class="btn light sm">Remove all passkeys</button></form>
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}" onsubmit="return confirm('Remove PIN for this user?')">@csrf<input type="hidden" name="action" value="remove_pin"><button class="btn light sm">Remove PIN</button></form>
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}">@csrf<input type="hidden" name="action" value="remove_email_otp"><button class="btn light sm">Disable email OTP method</button></form>
    </div>
    <p class="small" style="margin-top:10px">Password resets, force logout, suspension and impersonation are in the Account card above. Global MFA rules (off/optional/staff/required/strict) live in Admin → Settings.</p>
</div>

<div class="card">
    <h2 style="margin-top:0">Recent shipments</h2>
    <table>
        <tr><th>Tracking</th><th>Route</th><th>Status</th><th>When</th></tr>
        @forelse($recentShipments as $s)
        <tr><td><a href="{{ route('admin.shipments.show', $s) }}">{{ $s->tracking_number }}</a></td><td>{{ $s->routeSummary() }}</td><td>{{ $s->statusLabel() }}</td><td>{{ $s->created_at->format('Y-m-d H:i') }}</td></tr>
        @empty<tr><td colspan="4">No shipments.</td></tr>@endforelse
    </table>
</div>

<div class="card">
    <h2 style="margin-top:0">Recent sign-ins</h2>
    <table>
        <tr><th>When</th><th>Device</th><th>Browser</th><th>Platform</th><th>IP</th><th>New</th></tr>
        @forelse($activities as $a)
        <tr><td>{{ $a->created_at->format('Y-m-d H:i') }}</td><td>{{ $a->device }}</td><td>{{ $a->browser }}</td><td>{{ $a->platform }}</td><td>{{ $a->ip }}</td><td>{{ $a->is_new_device ? 'Yes' : 'No' }}</td></tr>
        @empty<tr><td colspan="6">No sign-in activity.</td></tr>@endforelse
    </table>
</div>

<div class="card" style="border:2px solid #b9002b">
    <h2 style="margin-top:0;color:#b9002b">Danger zone — permanently delete account</h2>
    <p>This hard-deletes the account, revokes sessions, removes passkeys/addresses/templates/notifications/documents, detaches shipments, and records a deleted-account tombstone. Afterwards the email receives a proper deleted-account error at sign-in and cannot re-register until an admin restores or purges the tombstone (<a href="{{ route('admin.deleted-accounts.index') }}">Deleted accounts</a>).</p>
    <form method="POST" action="{{ route('admin.users.destroy', $account) }}" onsubmit="return confirm('Permanently delete {{ $account->email }}? This cannot be undone.');">
        @csrf @method('DELETE')
        <label class="f">Type the account email to confirm *</label>
        <input type="email" name="confirm_email" required placeholder="{{ $account->email }}">
        <label class="f">Reason (stored on the tombstone)</label>
        <input type="text" name="reason" placeholder="e.g. customer request 2026-12-12">
        <button class="btn" style="margin-top:12px;background:#b9002b" type="submit">Permanently delete account</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">Recent audit activity</h2>
    <table>
        <tr><th>When</th><th>Action</th><th>Details</th><th>IP</th></tr>
        @forelse($audit as $log)
        <tr><td>{{ $log->created_at->format('Y-m-d H:i') }}</td><td>{{ $log->action }}</td><td>{{ Str::limit((string) $log->details, 120) }}</td><td>{{ $log->ip ?? '—' }}</td></tr>
        @empty<tr><td colspan="4">No audit entries.</td></tr>@endforelse
    </table>
</div>
@endsection
