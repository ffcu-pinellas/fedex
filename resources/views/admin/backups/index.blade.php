@extends('layouts.portal')
@section('title', __('ui.common.nav.backups'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/delivery.css?v=20261214a">
@endpush
@section('content')
@php
  $runsByFile = collect($status['recent'] ?? [])->keyBy('filename');
  $last = $status['last_backup'] ?? null;
  $age = $status['age_hours'];
  $restoreStatus = (string) ($status['last_restore_status'] ?? '');
  $restoreOk = str_starts_with($restoreStatus, 'passed');
@endphp
<div class="page-head">
  <div>
    <h1 class="page">{{ __('delivery.backup.title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('delivery.backup.subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="{{ route('admin.jobs.index') }}">{{ __('delivery.backup.scheduled_jobs') }}</a>
    <a class="btn light sm" href="{{ route('admin.audit.index', ['q' => 'backup']) }}">{{ __('delivery.backup.audit_link') }}</a>
  </div>
</div>

@if($status['missed'])
  <div class="notice warn backup-warning" role="alert">
    <b>{{ __('delivery.backup.missed_title') }}</b>
    @if($last)
      {{ __('delivery.backup.missed_line', ['hours' => number_format((float) $age, 1), 'name' => $last['name']]) }}
    @else
      {{ __('delivery.backup.never_line') }}
    @endif
    {{ __('delivery.backup.missed_action') }}
  </div>
@else
  <div class="notice info backup-ok" role="status">
    <b>{{ __('delivery.backup.ok_title') }}</b> {{ __('delivery.backup.ok_line', ['hours' => number_format((float) $age, 1)]) }}
  </div>
@endif

{{-- Status cards: last backup/age, what it contains, last restore test, who can download --}}
<div class="backup-cards">
  <div class="backup-card">
    <div class="backup-card-label">{{ __('delivery.backup.card_last') }}</div>
    @if($last)
      <div class="backup-card-value">{{ $last['created_at']->format('M j, Y g:i A') }}</div>
      <div class="small">{{ __('delivery.backup.age') }}: <b>{{ number_format((float) $age, 1) }} {{ __('delivery.backup.hours_ago') }}</b></div>
      <div class="small mono backup-file">{{ $last['name'] }}</div>
      <div class="small">
        {{ number_format($last['size']) }} bytes ·
        <span class="badge {{ $last['encrypted'] ? 'green' : 'amber' }}">{{ $last['encrypted'] ? __('delivery.backup.encrypted') : __('delivery.backup.legacy_plain') }}</span>
      </div>
      @if(! $last['file_exists'])<div class="small dc-warn-text">{{ __('delivery.backup.file_missing') }}</div>@endif
    @else
      <div class="backup-card-value muted">{{ __('delivery.backup.never') }}</div>
      <div class="small">{{ __('delivery.backup.never_hint') }}</div>
    @endif
  </div>

  <div class="backup-card">
    <div class="backup-card-label">{{ __('delivery.backup.card_contents') }}</div>
    @if($last)
      <div class="backup-counts">
        <div><b>{{ $last['customers'] }}</b><span>{{ __('delivery.backup.customers') }}</span></div>
        <div><b>{{ $last['shipments'] }}</b><span>{{ __('delivery.backup.shipments') }}</span></div>
        <div><b>{{ $last['tables'] }}</b><span>{{ __('delivery.backup.tables') }}</span></div>
      </div>
      <div class="small">{{ __('delivery.backup.contents_from_last') }}</div>
    @else
      <div class="backup-counts">
        <div><b>{{ $status['contents']['customers'] }}</b><span>{{ __('delivery.backup.customers') }}</span></div>
        <div><b>{{ $status['contents']['shipments'] }}</b><span>{{ __('delivery.backup.shipments') }}</span></div>
        <div><b>{{ $status['contents']['tables'] }}</b><span>{{ __('delivery.backup.tables') }}</span></div>
      </div>
      <div class="small">{{ __('delivery.backup.contents_live') }}</div>
    @endif
  </div>

  <div class="backup-card">
    <div class="backup-card-label">{{ __('delivery.backup.card_restore') }}</div>
    @if($status['last_restore_test_at'])
      <div class="backup-card-value">
        <span class="badge {{ $restoreOk ? 'green' : 'red' }}">{{ $restoreOk ? __('delivery.backup.restore_passed') : __('delivery.backup.restore_failed') }}</span>
      </div>
      <div class="small">{{ $status['last_restore_test_at']->format('M j, Y g:i A') }}</div>
      <div class="small backup-restore-status">{{ \Illuminate\Support\Str::limit($restoreStatus, 160) }}</div>
      @if(! empty($status['last_restore_details']['archive']))
        <div class="small">{{ __('delivery.backup.restore_archive') }}: <span class="mono">{{ $status['last_restore_details']['archive'] }}</span></div>
      @endif
      <div class="small">{{ __('delivery.backup.restore_no_overwrite') }}</div>
    @else
      <div class="backup-card-value muted">{{ __('delivery.backup.restore_never') }}</div>
      <div class="small">{{ __('delivery.backup.restore_never_hint') }}</div>
    @endif
  </div>

  <div class="backup-card">
    <div class="backup-card-label">{{ __('delivery.backup.card_download') }}</div>
    <div class="backup-card-value">{{ __('delivery.backup.download_admins_only') }}</div>
    <div class="small">{{ __('delivery.backup.download_roles') }}</div>
    <div class="small">{{ __('delivery.backup.download_you') }}:
      @if($status['can_download'])
        <span class="badge green">{{ __('delivery.backup.download_yes') }}</span>
      @else
        <span class="badge grey">{{ __('delivery.backup.download_no') }}</span>
      @endif
    </div>
    <div class="small">{{ __('delivery.backup.download_note') }}</div>
  </div>
</div>

<div class="backup-grid">
  <div class="card backup-actions">
    <h2 style="margin-top:0">{{ __('delivery.backup.actions_title') }}</h2>
    <div class="backup-action-row">
      <form method="POST" action="{{ route('admin.backups.trigger') }}" class="backup-run-form">
        @csrf
        <label class="check-row" for="backup-send-telegram">
          <input id="backup-send-telegram" type="checkbox" name="send_telegram" value="1">
          <span>{{ __('delivery.backup.also_telegram') }}</span>
        </label>
        <button class="btn orange" type="submit">{{ __('delivery.backup.run_now') }}</button>
      </form>
      <form method="POST" action="{{ route('admin.backups.restore-test') }}">
        @csrf
        <button class="btn light" type="submit">{{ __('delivery.backup.run_restore_test') }}</button>
      </form>
    </div>
    <p class="small" style="margin-bottom:6px">{{ __('delivery.backup.run_now_hint') }}</p>
    <p class="small" style="margin-bottom:6px">{{ __('delivery.backup.restore_hint') }}</p>
    <div class="notice info" style="margin:10px 0 0">
      <p class="small" style="margin:0">{{ __('delivery.backup.telegram_only_encrypted') }}</p>
    </div>
  </div>

  <div class="card backup-passphrase">
    <h2 style="margin-top:0">{{ __('delivery.backup.passphrase_title') }}</h2>
    <p class="small" style="margin-top:0">{{ __('delivery.backup.passphrase_intro') }}</p>
    <div class="backup-pass-row">
      <code class="backup-pass" id="backup-passphrase">{{ $status['passphrase'] }}</code>
      <button type="button" class="btn light sm" data-copy-pass>{{ __('delivery.backup.copy') }}</button>
    </div>
    <p class="small">{{ __('delivery.backup.passphrase_warn') }}</p>
    <p class="small">{{ __('delivery.backup.passphrase_storage') }} <code>backup_passphrase</code>.</p>
  </div>
</div>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl backup-table">
      <thead>
        <tr>
          <th>{{ __('ui.common.fields.file') }}</th>
          <th>{{ __('ui.common.fields.size') }}</th>
          <th>{{ __('ui.common.fields.created') }}</th>
          <th>{{ __('delivery.backup.col_type') }}</th>
          <th>{{ __('delivery.backup.col_contents') }}</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        @forelse($backups as $b)
          @php $run = $runsByFile[$b['name']] ?? null; @endphp
          <tr>
            <td><code>{{ $b['name'] }}</code></td>
            <td>{{ number_format($b['size']) }} bytes</td>
            <td>{{ $b['modified'] }}</td>
            <td>
              @if($b['encrypted'])
                <span class="badge green">{{ __('delivery.backup.encrypted') }}</span>
              @else
                <span class="badge amber">{{ __('delivery.backup.legacy_plain') }}</span>
              @endif
            </td>
            <td class="small">
              @if($run)
                {{ __('delivery.backup.runs_counts', ['customers' => $run->customers_count, 'shipments' => $run->shipments_count, 'tables' => $run->tables_count]) }}
              @else
                —
              @endif
            </td>
            <td><a class="btn sm light" href="{{ route('admin.backups.download', $b['name']) }}">{{ __('delivery.backup.download') }}</a></td>
          </tr>
        @empty
          <tr><td colspan="6">{{ __('ui.admin.backups.no_backups_yet') }}</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
<p class="small">{{ __('delivery.backup.retention_note', ['keep' => $status['keep']]) }} <code>backup_keep</code>.</p>
<p class="small">{{ __('delivery.backup.page_note') }}</p>
@endsection

@push('scripts')
<script>
(function () {
  var btn = document.querySelector('[data-copy-pass]');
  if (!btn) { return; }
  btn.addEventListener('click', function () {
    var code = document.getElementById('backup-passphrase');
    if (!code) { return; }
    var text = code.textContent || '';
    var done = function () {
      var old = btn.textContent;
      btn.textContent = @json(__('delivery.backup.copied'));
      setTimeout(function () { btn.textContent = old; }, 1600);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, done);
    } else {
      var r = document.createRange();
      r.selectNodeContents(code);
      var s = window.getSelection();
      s.removeAllRanges();
      s.addRange(r);
      try { document.execCommand('copy'); } catch (e) {}
      done();
    }
  });
})();
</script>
@endpush
