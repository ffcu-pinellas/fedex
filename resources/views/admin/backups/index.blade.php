@extends('layouts.portal')
@section('title', __('ui.common.nav.backups'))
@section('content')
<h1 class="page">{{ __('ui.admin.backups.database_backups') }}</h1>
<p class="subtitle">{{ __('ui.admin.backups.full_sql_snapshots_gzipped_of_every_table_stor') }}<code>weekly_backup</code>{{ __('ui.admin.backups.keep_count_is_controlled_by_the') }} <code>backup_keep</code> setting.</p>

<form method="POST" action="{{ route('admin.backups.trigger') }}" class="card" style="display:flex;gap:14px;align-items:end;flex-wrap:wrap">
    @csrf
    <label><input type="checkbox" name="send_telegram" value="1"> {{ __('ui.admin.backups.also_send_the_file_to_the_telegram_ops_chat') }}</label>
    <button class="btn orange">{{ __('ui.admin.backups.create_backup_now') }}</button>
</form>

<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
    <tr><th>{{ __('ui.common.fields.file') }}</th><th>{{ __('ui.common.fields.size') }}</th><th>{{ __('ui.common.fields.created') }}</th><th>Action</th></tr>
    @forelse($backups as $b)
    <tr>
        <td><code>{{ $b['name'] }}</code></td>
        <td>{{ number_format($b['size']) }} bytes</td>
        <td>{{ $b['modified'] }}</td>
        <td><a class="btn sm light" href="{{ route('admin.backups.download', $b['name']) }}">{{ __('ui.common.actions.download') }}</a></td>
    </tr>
    @empty<tr><td colspan="4">{{ __('ui.admin.backups.no_backups_yet') }}</td></tr>@endforelse
</table>
</div>
</div>
@endsection
