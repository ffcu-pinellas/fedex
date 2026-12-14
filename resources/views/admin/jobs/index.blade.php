@extends('layouts.portal')
@section('title', __('ui.common.nav.scheduled_jobs_cron'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('ui.common.nav.scheduled_jobs_cron') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('ui.admin.jobs.due_jobs_run_when_the_external_scheduler_hits') }} <code>GET /cron/trigger?secret=…</code> {{ __('ui.admin.jobs.render_cron_github_action_server_cron_mail_que') }}</p>
  </div>
</div>

<details class="editbox">
    <summary>{{ __('ui.admin.jobs.add_scheduled_job') }}</summary>
    <form method="POST" action="{{ route('admin.jobs.store') }}">
        @csrf
        <div class="frow3">
            <div><label class="f">{{ __('ui.admin.jobs.job_name_key') }}</label><input type="text" name="name" required placeholder="mail_drain"></div>
            <div><label class="f">Label</label><input type="text" name="label" required></div>
            <div><label class="f">{{ __('ui.common.fields.handler') }}</label>
                <select name="job_key">@foreach($handlers as $k => $label)<option value="{{ $k }}">{{ $k }} — {{ $label }}</option>@endforeach</select></div>
        </div>
        <div class="frow">
            <div><label class="f">{{ __('ui.admin.jobs.every_minutes') }}</label><input type="number" name="interval_minutes" value="60" min="1" max="10080" required></div>
            <div><label class="f"><input type="checkbox" name="is_active" value="1" checked> {{ __('ui.common.status.active') }}</label></div>
        </div>
        <button class="btn orange sm" style="margin-top:12px">{{ __('ui.common.actions.create_job') }}</button>
    </form>
</details>

<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
    <tr><th>{{ __('ui.admin.jobs.job') }}</th><th>{{ __('ui.common.fields.handler') }}</th><th>{{ __('ui.admin.jobs.every') }}</th><th>{{ __('ui.admin.jobs.last_run') }}</th><th>Status</th><th>{{ __('ui.common.fields.actions') }}</th></tr>
    @forelse($jobs as $job)
    <tr>
        <td><b>{{ $job->name }}</b><br><span class="small">{{ $job->label }}</span></td>
        <td><code>{{ $job->job_key }}</code></td>
        <td>{{ $job->interval_minutes }} min</td>
        <td>{{ $job->last_run_at?->format('Y-m-d H:i') ?? 'never' }}<br><span class="small">{{ Str::limit((string) $job->last_output, 90) }}</span></td>
        <td>{{ $job->is_active ? ($job->last_status ?? 'active') : 'paused' }}</td>
        <td>
            <form method="POST" action="{{ route('admin.jobs.run-now', $job) }}" style="display:inline">@csrf<button class="btn sm light">{{ __('ui.admin.jobs.run_now') }}</button></form>
            <details class="editbox"><summary>Edit</summary>
                <form method="POST" action="{{ route('admin.jobs.update', $job) }}">
                    @csrf @method('PUT')
                    <label class="f">Label</label><input type="text" name="label" value="{{ $job->label }}" required>
                    <label class="f">{{ __('ui.common.fields.handler') }}</label>
                    <select name="job_key">@foreach($handlers as $k => $label)<option value="{{ $k }}" {{ $job->job_key === $k ? 'selected' : '' }}>{{ $k }} — {{ $label }}</option>@endforeach</select>
                    <label class="f">{{ __('ui.admin.jobs.every_minutes') }}</label><input type="number" name="interval_minutes" value="{{ $job->interval_minutes }}" min="1" max="10080" required>
                    <label class="f"><input type="checkbox" name="is_active" value="1" {{ $job->is_active ? 'checked' : '' }}> {{ __('ui.common.status.active') }}</label>
                    <button class="btn sm" style="margin-top:8px">{{ __('ui.common.actions.save') }}</button>
                </form>
            </details>
            <form method="POST" action="{{ route('admin.jobs.destroy', $job) }}" style="display:inline" onsubmit="return confirm('Delete job {{ $job->name }}?')">@csrf @method('DELETE')<button class="btn sm light">{{ __('ui.common.actions.delete') }}</button></form>
        </td>
    </tr>
    @empty<tr><td colspan="6">{{ __('ui.admin.jobs.no_jobs') }}</td></tr>@endforelse
</table>
</div>
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.jobs.recent_cron_log') }}</h2>
    <div class="table-scroll">
<table class="tbl">
        <tr><th>{{ __('ui.common.fields.when') }}</th><th>{{ __('ui.admin.jobs.job') }}</th><th>Status</th><th>{{ __('ui.common.fields.output') }}</th><th>ms</th></tr>
        @forelse($logs as $log)
        <tr><td>{{ $log->created_at->format('Y-m-d H:i') }}</td><td>{{ $log->job_name }}</td><td>{{ $log->status }}</td><td>{{ Str::limit((string) $log->output, 140) }}</td><td>{{ $log->duration_ms }}</td></tr>
        @empty<tr><td colspan="5">{{ __('ui.admin.jobs.no_runs_yet') }}</td></tr>@endforelse
    </table>
</div>
</div>
@endsection
