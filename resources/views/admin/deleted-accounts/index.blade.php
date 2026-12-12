@extends('layouts.portal')
@section('title', 'Deleted accounts')
@section('content')
<h1 class="page">Deleted accounts</h1>
<p class="subtitle">Tombstone records created when an account is permanently deleted. These emails receive a proper deleted-account error at sign-in/registration. Restore an account (with a new temporary password) or purge the tombstone to allow fresh registration. Tombstones older than 90 days are auto-purged by the <code>tombstone_purge</code> cron job.</p>

<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
    <tr><th>Email</th><th>Name</th><th>Reason</th><th>Deleted</th><th>By</th><th>Actions</th></tr>
    @forelse($accounts as $a)
    <tr>
        <td>{{ $a->email }}</td><td>{{ $a->name ?: '—' }}</td><td>{{ $a->reason ?: '—' }}</td>
        <td>{{ $a->deleted_at?->format('Y-m-d H:i') }}</td><td>{{ $a->deleter?->name ?? 'system' }}</td>
        <td>
            <form method="POST" action="{{ route('admin.deleted-accounts.restore', $a) }}" style="display:flex;gap:6px" onsubmit="return confirm('Restore account for {{ $a->email }} with this temporary password?')">
                @csrf
                <input type="text" name="temporary_password" required placeholder="Temporary password (12+)">
                <button class="btn sm light">Restore</button>
            </form>
            <form method="POST" action="{{ route('admin.deleted-accounts.purge', $a) }}" style="display:inline" onsubmit="return confirm('Purge tombstone for {{ $a->email }}? They can register again.')">@csrf @method('DELETE')<button class="btn sm light">Purge</button></form>
        </td>
    </tr>
    @empty<tr><td colspan="6">No deleted accounts.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $accounts->links() }}</div>
@endsection
