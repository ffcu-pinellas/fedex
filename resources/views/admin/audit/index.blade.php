@extends('layouts.portal')
@section('title', __('ui.admin.audit.audit_log'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('ui.admin.audit.audit_log') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('ui.admin.audit.every_sensitive_action_logins_generation_inval') }}</p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="{{ route('admin.audit.export') }}">{{ __('ui.admin.audit.export_csv') }}</a>
  </div>
</div>
<form class="filters" method="GET" action="{{ route('admin.audit.index') }}">
  <input type="text" name="action" value="{{ request('action') }}" placeholder="{{ __('ui.admin.audit.action_contains_e_g_tracking') }}">
  <button class="btn sm" type="submit">{{ __('ui.common.actions.filter') }}</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
  <tr><th>{{ __('ui.common.fields.when') }}</th><th>{{ __('ui.admin.audit.actor') }}</th><th>Action</th><th>Subject</th><th>IP</th></tr>
  @forelse($logs as $l)
  <tr><td>{{ $l->created_at->format('M j, Y g:i A') }}</td><td>{{ $l->user->name ?? __('ui.common.status.system') }} <span class="badge">{{ $l->actor_role }}</span></td><td>{{ $l->action }}</td><td class="small">{{ class_basename($l->subject_type ?? '') }} #{{ $l->subject_id }}</td><td>{{ $l->ip }}</td></tr>
  @empty<tr><td colspan="5">{{ __('ui.admin.audit.no_audit_entries_yet') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $logs->links() }}</div>
@endsection
