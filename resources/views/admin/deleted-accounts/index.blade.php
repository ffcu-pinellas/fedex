@extends('layouts.portal')
@section('title', __('ui.admin.deleted-accounts.deleted_accounts'))
@section('content')
<h1 class="page">{{ __('ui.admin.deleted-accounts.deleted_accounts') }}</h1>
<p class="subtitle">{{ __('ui.admin.deleted-accounts.tombstone_records_created_when_an_account_is_p') }} <code>tombstone_purge</code> {{ __('ui.admin.deleted-accounts.cron_job') }}</p>

<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
    <tr><th>Email</th><th>Name</th><th>Reason</th><th>{{ __('ui.admin.deleted-accounts.deleted') }}</th><th>{{ __('ui.admin.deleted-accounts.by') }}</th><th>{{ __('ui.common.fields.actions') }}</th></tr>
    @forelse($accounts as $a)
    <tr>
        <td>{{ $a->email }}</td><td>{{ $a->name ?: '—' }}</td><td>{{ $a->reason ?: '—' }}</td>
        <td>{{ $a->deleted_at?->format('Y-m-d H:i') }}</td><td>{{ $a->deleter?->name ?? 'system' }}</td>
        <td>
            <form method="POST" action="{{ route('admin.deleted-accounts.restore', $a) }}" style="display:flex;gap:6px" onsubmit="return confirm('Restore account for {{ $a->email }} with this temporary password?')">
                @csrf
                <input type="text" name="temporary_password" required placeholder="{{ __('ui.admin.deleted-accounts.temporary_password_12') }}">
                <button class="btn sm light">{{ __('ui.common.actions.restore') }}</button>
            </form>
            <form method="POST" action="{{ route('admin.deleted-accounts.purge', $a) }}" style="display:inline" onsubmit="return confirm('Purge tombstone for {{ $a->email }}? They can register again.')">@csrf @method('DELETE')<button class="btn sm light">{{ __('ui.common.actions.purge') }}</button></form>
        </td>
    </tr>
    @empty<tr><td colspan="6">{{ __('ui.admin.deleted-accounts.no_deleted_accounts') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $accounts->links() }}</div>
@endsection
