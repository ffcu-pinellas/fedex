@extends('layouts.portal')
@section('title', 'System health')
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">System health</h1>
    <p class="subtitle" style="margin-bottom:0">Database, cron, mail, Telegram, backups and storage — is everything wired up?</p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="{{ route('admin.backups.index') }}">Backups &amp; restore</a>
    <a class="btn light sm" href="{{ route('admin.jobs.index') }}">Scheduled jobs</a>
  </div>
</div>

@php
  $fmtBytes = function ($b) { $b = (float) $b; if ($b >= 1048576) return number_format($b / 1048576, 1) . ' MB'; if ($b >= 1024) return number_format($b / 1024, 1) . ' KB'; return number_format($b) . ' B'; };
  $lastBackup = $backupStatus['last_backup'] ?? null;
  $backupMissed = $backupStatus['missed'] ?? true;
@endphp

<div class="card">
  <div class="card-title"><h2>Overview</h2></div>
  <dl class="kv">
    <div><dt>Database</dt><dd>{{ $dbOk ? 'Connected (' . $dbDriver . ') in ' . $dbMs . ' ms' : 'FAILED — ' . $dbError }}</dd></div>
    <div><dt>Cron secret</dt><dd>{{ $cronSecretSet ? 'Set' : 'NOT SET — scheduled jobs cannot be triggered externally' }}</dd></div>
    <div><dt>Jobs due now</dt><dd>{{ $dueCount }} of {{ $jobs->count() }} active job(s) due</dd></div>
    <div><dt>Last cron run</dt><dd>{{ $lastCron ? $lastCron->job_name . ' — ' . $lastCron->status . ' at ' . optional($lastCron->created_at)->format('M j, Y H:i') : 'No cron runs recorded yet' }}</dd></div>
    <div><dt>Last backup</dt><dd>{{ $lastBackup ? $lastBackup['name'] . ' (' . $fmtBytes($lastBackup['size']) . ', ' . number_format((float) ($backupStatus['age_hours'] ?? 0), 1) . ' h ago' . ($backupMissed ? ' — MISSED (older than ' . $backupStatus['warn_after_hours'] . ' h)' : '') . ')' : 'No backup yet — run one from Backups &amp; restore' }}</dd></div>
    <div><dt>Mail chain</dt><dd>{{ implode(' → ', $mailChain) }} · queue {{ $mailQueueEnabled ? 'on' : 'off' }} · Resend {{ $resendSet ? 'key set' : 'no key' }} · Brevo {{ $brevoSet ? 'key set' : 'no key' }}</dd></div>
    <div><dt>Telegram</dt><dd>{{ $telegramEnabled ? 'Enabled' : 'Disabled' }} · token {{ $telegramTokenSet ? 'set' : 'NOT SET' }} · chats: {{ $telegramChats ? implode(', ', $telegramChats) : 'none' }} · webhook secret {{ $telegramSecretSet ? 'set' : 'NOT SET' }}{{ $telegramMe ? ' · bot @' . ($telegramMe['username'] ?? '') : '' }}</dd></div>
    <div><dt>Storage (stored_files)</dt><dd>{{ number_format($storage['total_files']) }} file(s), {{ $fmtBytes($storage['total_bytes']) }} · {{ number_format($storage['orphans']) }} orphan(s) ({{ $fmtBytes($storage['orphan_bytes']) }})</dd></div>
    <div><dt>App</dt><dd>env {{ $appEnv }} · debug {{ $appDebug ? 'ON (turn off in production)' : 'off' }} · APP_KEY {{ $appKeySet ? 'set' : 'MISSING' }} · PHP {{ $phpVersion }}</dd></div>
  </dl>
  <div class="btn-group" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
    <form method="POST" action="{{ route('admin.system-health.mail-test') }}">@csrf<button class="btn light sm" type="submit">Send test email to me</button></form>
    <form method="POST" action="{{ route('admin.system-health.telegram-ping') }}">@csrf<button class="btn light sm" type="submit">Ping Telegram bot</button></form>
    <a class="btn light sm" href="{{ route('admin.backups.index') }}">Run / restore-test backup</a>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>Scheduled jobs</h2></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>Job</th><th>Every</th><th>Active</th><th>Due?</th><th>Last run</th><th>Last status</th></tr></thead>
      <tbody>
      @forelse($jobs as $job)
        <tr>
          <td>{{ $job->label ?: $job->name }}</td>
          <td class="small">{{ $job->interval_minutes }} min</td>
          <td>{{ $job->is_active ? 'Yes' : 'No' }}</td>
          <td>{{ $job->is_active && $job->isDue() ? 'Due now' : '—' }}</td>
          <td class="small">{{ optional($job->last_run_at)->format('M j, Y H:i') ?: 'never' }}</td>
          <td class="small">{{ $job->last_status ?: '—' }}</td>
        </tr>
      @empty
        <tr><td colspan="6" class="muted">No scheduled jobs seeded yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  @if($recentMail->isNotEmpty())
    <h3 style="margin:16px 0 6px">Recent mail</h3>
    <div class="table-scroll">
      <table class="tbl">
        <thead><tr><th>To</th><th>Subject</th><th>Status</th><th>When</th></tr></thead>
        <tbody>
        @foreach($recentMail as $m)
          <tr><td class="small">{{ $m->recipient }}</td><td class="small">{{ $m->subject }}</td><td class="small">{{ $m->status }}</td><td class="small">{{ $m->created_at }}</td></tr>
        @endforeach
        </tbody>
      </table>
    </div>
  @endif
</div>

<div class="card">
  <div class="card-title"><h2>Device smoke tests (passkey / TOTP)</h2></div>
  <p class="small" style="margin-top:0">Walk through each item on a real phone/browser, then mark it passed here. Results are recorded with who marked them and when. Passkeys and TOTP cannot be verified from this server alone.</p>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>Test</th><th>Status</th><th>Marked by / at</th><th></th></tr></thead>
      <tbody>
      @foreach($smokeTests as $t)
        <tr>
          <td>{{ $t['label'] }}</td>
          <td>{{ $t['status'] === 'passed' ? '✅ Passed' : 'Pending' }}</td>
          <td class="small">{{ $t['by'] ?: '—' }}{{ $t['at'] ? ' · ' . $t['at'] : '' }}</td>
          <td class="actions">
            <form method="POST" action="{{ route('admin.system-health.smoke-mark') }}">@csrf<input type="hidden" name="key" value="{{ $t['key'] }}"><button class="btn sm light" type="submit">Mark passed</button></form>
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>Stored files</h2></div>
  <p class="small" style="margin-top:0">Files live in the <span class="mono">stored_files</span> table (database disk), so POD photos and uploads survive redeploys. Usage by top-level folder:</p>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>Folder</th><th>Files</th><th>Size</th></tr></thead>
      <tbody>
      @forelse($storage['by_prefix'] as $prefix => $agg)
        <tr><td class="mono">{{ $prefix }}/</td><td>{{ number_format($agg['files']) }}</td><td>{{ $fmtBytes($agg['bytes']) }}</td></tr>
      @empty
        <tr><td colspan="3" class="muted">No stored files yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <p class="small">Orphans (no record points at them): <strong>{{ number_format($storage['orphans']) }}</strong> · {{ $fmtBytes($storage['orphan_bytes']) }}. The daily <span class="mono">stored_files_purge</span> job deletes orphans older than {{ $orphanGraceDays }} day(s) (backups are never purged here).</p>
  <div class="btn-group" style="display:flex;gap:8px;flex-wrap:wrap">
    <form method="POST" action="{{ route('admin.storage.thumbnails') }}">@csrf<button class="btn light sm" type="submit">Backfill photo thumbnails (~800px WebP)</button></form>
    <form method="POST" action="{{ route('admin.storage.purge-orphans') }}">@csrf<button class="btn light sm" type="submit">Purge orphans now</button></form>
  </div>
  @if($storage['oldest'])
    <h3 style="margin:16px 0 6px">Oldest files</h3>
    <div class="table-scroll">
      <table class="tbl">
        <thead><tr><th>Path</th><th>Size</th><th>Created</th></tr></thead>
        <tbody>
        @foreach($storage['oldest'] as $f)
          <tr><td class="small mono">{{ $f['path'] }}</td><td class="small">{{ $f['bytes'] !== null ? $fmtBytes($f['bytes']) : '—' }}</td><td class="small">{{ $f['created_at'] }}</td></tr>
        @endforeach
        </tbody>
      </table>
    </div>
  @endif
</div>
@endsection
