@extends('layouts.portal')
@section('title', 'Backups')
@section('content')
<h1 class="page">Database backups</h1>
<p class="subtitle">Full SQL snapshots (gzipped) of every table, stored on the server. Scheduled weekly via Admin → Scheduled Jobs (<code>weekly_backup</code>). Keep-count is controlled by the <code>backup_keep</code> setting.</p>

<form method="POST" action="{{ route('admin.backups.trigger') }}" class="card" style="display:flex;gap:14px;align-items:end;flex-wrap:wrap">
    @csrf
    <label><input type="checkbox" name="send_telegram" value="1"> Also send the file to the Telegram ops chat</label>
    <button class="btn orange">Create backup now</button>
</form>

<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
    <tr><th>File</th><th>Size</th><th>Created</th><th>Action</th></tr>
    @forelse($backups as $b)
    <tr>
        <td><code>{{ $b['name'] }}</code></td>
        <td>{{ number_format($b['size']) }} bytes</td>
        <td>{{ $b['modified'] }}</td>
        <td><a class="btn sm light" href="{{ route('admin.backups.download', $b['name']) }}">Download</a></td>
    </tr>
    @empty<tr><td colspan="4">No backups yet.</td></tr>@endforelse
</table>
</div>
@endsection
