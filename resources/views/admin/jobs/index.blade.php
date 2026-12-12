@extends('layouts.portal')
@section('title', 'Scheduled jobs & cron')
@section('content')
<h1 class="page">Scheduled jobs &amp; cron</h1>
<p class="subtitle">Due jobs run when the external scheduler hits <code>GET /cron/trigger?secret=…</code> (Render cron / GitHub Action / server cron). Mail-queue draining also runs on every trigger. Manage intervals, activate/deactivate, or run now.</p>

<details class="editbox">
    <summary>+ Add scheduled job</summary>
    <form method="POST" action="{{ route('admin.jobs.store') }}">
        @csrf
        <div class="frow3">
            <div><label class="f">Job name (key)</label><input type="text" name="name" required placeholder="mail_drain"></div>
            <div><label class="f">Label</label><input type="text" name="label" required></div>
            <div><label class="f">Handler</label>
                <select name="job_key">@foreach($handlers as $k => $label)<option value="{{ $k }}">{{ $k }} — {{ $label }}</option>@endforeach</select></div>
        </div>
        <div class="frow">
            <div><label class="f">Every (minutes)</label><input type="number" name="interval_minutes" value="60" min="1" max="10080" required></div>
            <div><label class="f"><input type="checkbox" name="is_active" value="1" checked> Active</label></div>
        </div>
        <button class="btn orange sm" style="margin-top:12px">Create job</button>
    </form>
</details>

<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
    <tr><th>Job</th><th>Handler</th><th>Every</th><th>Last run</th><th>Status</th><th>Actions</th></tr>
    @forelse($jobs as $job)
    <tr>
        <td><b>{{ $job->name }}</b><br><span class="small">{{ $job->label }}</span></td>
        <td><code>{{ $job->job_key }}</code></td>
        <td>{{ $job->interval_minutes }} min</td>
        <td>{{ $job->last_run_at?->format('Y-m-d H:i') ?? 'never' }}<br><span class="small">{{ Str::limit((string) $job->last_output, 90) }}</span></td>
        <td>{{ $job->is_active ? ($job->last_status ?? 'active') : 'paused' }}</td>
        <td>
            <form method="POST" action="{{ route('admin.jobs.run-now', $job) }}" style="display:inline">@csrf<button class="btn sm light">Run now</button></form>
            <details class="editbox"><summary>Edit</summary>
                <form method="POST" action="{{ route('admin.jobs.update', $job) }}">
                    @csrf @method('PUT')
                    <label class="f">Label</label><input type="text" name="label" value="{{ $job->label }}" required>
                    <label class="f">Handler</label>
                    <select name="job_key">@foreach($handlers as $k => $label)<option value="{{ $k }}" {{ $job->job_key === $k ? 'selected' : '' }}>{{ $k }} — {{ $label }}</option>@endforeach</select>
                    <label class="f">Every (minutes)</label><input type="number" name="interval_minutes" value="{{ $job->interval_minutes }}" min="1" max="10080" required>
                    <label class="f"><input type="checkbox" name="is_active" value="1" {{ $job->is_active ? 'checked' : '' }}> Active</label>
                    <button class="btn sm" style="margin-top:8px">Save</button>
                </form>
            </details>
            <form method="POST" action="{{ route('admin.jobs.destroy', $job) }}" style="display:inline" onsubmit="return confirm('Delete job {{ $job->name }}?')">@csrf @method('DELETE')<button class="btn sm light">Delete</button></form>
        </td>
    </tr>
    @empty<tr><td colspan="6">No jobs.</td></tr>@endforelse
</table>
</div>

<div class="card">
    <h2 style="margin-top:0">Recent cron log</h2>
    <table>
        <tr><th>When</th><th>Job</th><th>Status</th><th>Output</th><th>ms</th></tr>
        @forelse($logs as $log)
        <tr><td>{{ $log->created_at->format('Y-m-d H:i') }}</td><td>{{ $log->job_name }}</td><td>{{ $log->status }}</td><td>{{ Str::limit((string) $log->output, 140) }}</td><td>{{ $log->duration_ms }}</td></tr>
        @empty<tr><td colspan="5">No runs yet.</td></tr>@endforelse
    </table>
</div>
@endsection
