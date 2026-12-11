@extends('layouts.portal')
@section('title', 'Audit Log')
@section('content')
<h1 class="page">Audit Log</h1>
<p class="subtitle">Every sensitive action: logins, generation, invalidation, shipment and scan changes.</p>
<div style="margin-bottom:16px"><a class="btn light" href="{{ route('admin.audit.export') }}">Export CSV</a></div>
<form class="filters" method="GET" action="{{ route('admin.audit.index') }}">
  <input type="text" name="action" value="{{ request('action') }}" placeholder="Action contains… e.g. tracking">
  <button class="btn sm" type="submit">Filter</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
  <tr><th>When</th><th>Actor</th><th>Action</th><th>Subject</th><th>IP</th></tr>
  @forelse($logs as $l)
  <tr><td>{{ $l->created_at->format('M j, Y g:i A') }}</td><td>{{ $l->user->name ?? 'System' }} <span class="badge">{{ $l->actor_role }}</span></td><td>{{ $l->action }}</td><td class="small">{{ class_basename($l->subject_type ?? '') }} #{{ $l->subject_id }}</td><td>{{ $l->ip }}</td></tr>
  @empty<tr><td colspan="5">No audit entries yet.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $logs->links() }}</div>
@endsection
