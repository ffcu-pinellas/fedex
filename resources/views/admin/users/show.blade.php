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
