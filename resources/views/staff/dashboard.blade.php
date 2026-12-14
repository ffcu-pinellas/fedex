@extends('layouts.portal')
@section('title', __('staff.dashboard_title'))
@section('content')
@php
  $todayHours = intdiv($todaySeconds, 3600) . 'h ' . intdiv($todaySeconds % 3600, 60) . 'm';
  $weekHours = intdiv($weekSeconds, 3600) . 'h ' . intdiv($weekSeconds % 3600, 60) . 'm';
  $paySchedule = ucfirst(str_replace('_', ' ', $detail->pay_schedule ?? 'biweekly'));
@endphp
<div class="dash-hero dash-hero--staff">
  <div class="dash-hero__main">
    <span class="dash-eyebrow">{{ __('fedex.staff_portal') }} · {{ now()->format('l, F j') }}</span>
    <h1>Welcome back, {{ $user->name }}</h1>
    <p>
      @if($detail?->position){{ $detail->position->name }}@endif @if($detail?->department) · {{ $detail->department }}@endif
      @if($detail?->pay_schedule) · Paid {{ str_replace('_', ' ', $detail->pay_schedule) }}@endif
      @if($unread > 0) · <b>{{ $unread }} unread message{{ $unread === 1 ? '' : 's' }}</b>@endif
    </p>
    <div class="dash-hero__actions">
      <a class="btn orange" href="{{ route('staff.courier') }}">{{ __('staff.nav_courier') }}</a>
      <a class="btn light" href="{{ route('staff.chat') }}">Team chat{{ $unread > 0 ? ' (' . $unread . ')' : '' }}</a>
      <a class="btn light" href="{{ route('staff.timesheet') }}">{{ __('staff.view_timesheet') ?? 'Timesheet' }}</a>
    </div>
  </div>
  <div class="dash-hero__card">
    <b>{{ $open ? __('staff.clocked_in') : __('staff.not_clocked_in') }}</b>
    <p>{{ $open ? __('staff.clocked_in_since', ['time' => $open->clock_in->format('g:i A')]) : __('staff.clock_hint') }}</p>
    <a href="{{ route('staff.payouts') }}">View payouts &amp; balance →</a>
  </div>
</div>
<div class="dash-quicklinks" aria-label="Staff shortcuts">
  <a href="{{ route('staff.tasks') }}">My tasks</a>
  <a href="{{ route('staff.chat') }}">Team chat</a>
  <a href="{{ route('staff.ledger') }}">Ledger</a>
  <a href="{{ route('staff.payouts') }}">Payouts</a>
  <a href="{{ route('staff.timesheet') }}">Timesheet</a>
  <a href="{{ route('staff.team') }}">Team</a>
  <a href="{{ route('staff.profile') }}">Profile</a>
  <a href="{{ route('staff.courier') }}">Courier mode</a>
</div>
@include('staff._nav')

<div class="grid">
  <div class="kpi orange">
    <span class="lbl">{{ __('staff.kpi_today_hours') }}</span>
    <span class="num">{{ $todayHours }}</span>
    <span class="hint">{{ __('staff.kpi_today_earnings') }}: {{ \App\Models\StaffLedgerEntry::formatCents($todayCents) }}</span>
  </div>
  <div class="kpi">
    <span class="lbl">{{ __('staff.kpi_week_hours') }}</span>
    <span class="num">{{ $weekHours }}</span>
    <span class="hint">{{ __('staff.kpi_week_earnings') }}: {{ \App\Models\StaffLedgerEntry::formatCents($weekCents) }}</span>
  </div>
  <a class="kpi green" href="{{ route('staff.payouts') }}">
    <span class="lbl">{{ __('staff.kpi_available_balance') }}</span>
    <span class="num">{{ \App\Models\StaffLedgerEntry::formatCents($balance['available_cents']) }}</span>
    <span class="hint">{{ __('staff.kpi_balance_hint') }}</span>
  </a>
</div>

<div class="frow" style="align-items:start">
  <div class="card">
    <div class="card-title">
      <h2>{{ __('staff.clock_card_title') }}</h2>
      @if($open)<span class="badge green">{{ __('staff.clocked_in') }}</span>@else<span class="badge grey">{{ __('staff.not_clocked_in') }}</span>@endif
    </div>

    @if($open)
      <p class="small" style="margin-top:0">
        {{ __('staff.clocked_in_since', ['time' => $open->clock_in->format('g:i A')]) }}@if($open->status === 'on_break') · <span class="badge amber">{{ __('staff.on_break') }}</span>@endif
        · {{ __('staff.rate_snapshot') }}: {{ \App\Models\StaffLedgerEntry::formatCents((int) $open->hourly_rate_cents_snapshot) }}{{ __('staff.per_hour') }}
      </p>
      <div class="clock-timer" id="staff-timer" data-seconds="{{ $elapsedSeconds }}">00:00:00</div>
      <div class="btn-group" style="margin-top:14px">
        @if($open->status === 'clocked_in')
          <form method="POST" action="{{ route('staff.break.start') }}">@csrf<button class="btn light">{{ __('staff.start_break') }}</button></form>
        @else
          <form method="POST" action="{{ route('staff.break.end') }}">@csrf<button class="btn">{{ __('staff.end_break') }}</button></form>
        @endif
        <form method="POST" action="{{ route('staff.clock.out') }}" class="js-geo-form">
          @csrf
          <input type="hidden" name="lat" value=""><input type="hidden" name="lng" value="">
          <button class="btn orange">{{ __('staff.clock_out') }}</button>
        </form>
      </div>
    @else
      <p class="small" style="margin-top:0">{{ __('staff.clock_hint') }}</p>
      <form method="POST" action="{{ route('staff.clock.in') }}" class="js-geo-form">
        @csrf
        <input type="hidden" name="lat" value=""><input type="hidden" name="lng" value="">
        <button class="btn orange">{{ __('staff.clock_in') }}</button>
      </form>
    @endif

    <dl class="kv" style="margin-top:18px">
      <div><dt>{{ __('staff.next_pay_date') }}</dt><dd>{{ $nextPayDate ? $nextPayDate->format('M j, Y') : '—' }}</dd></div>
      <div><dt>{{ __('staff.pay_schedule') }}</dt><dd>{{ $paySchedule }}</dd></div>
    </dl>
    <div class="btn-group" style="margin-top:14px">
      <a class="btn sm light" href="{{ route('staff.timesheet') }}">{{ __('staff.view_timesheet') }}</a>
    </div>
  </div>

  <div class="card">
    <div class="card-title">
      <h2>{{ __('staff.my_open_tasks') }}</h2>
      <a href="{{ route('staff.tasks') }}" class="btn sm light">{{ __('staff.view_all') }}</a>
    </div>
    @forelse($myTasks as $task)
      <div class="list-row">
        <div class="li-main">
          <a class="li-title" href="{{ route('staff.tasks.show', $task) }}">{{ $task->title }}</a>
          <span class="meta">
            @if($task->due_at){{ __('staff.due') }} {{ $task->due_at->format('M j') }}@endif
            @if($task->due_at && $task->priority !== 'normal') · @endif
            @if($task->priority !== 'normal'){{ ucfirst($task->priority) }}@endif
          </span>
        </div>
        <span class="badge {{ $task->status === 'returned' ? 'red' : ($task->status === 'approved' ? 'green' : '') }}">{{ ucwords(str_replace('_', ' ', $task->status)) }}</span>
      </div>
    @empty
      <p class="small" style="margin:0">{{ __('staff.no_open_tasks') }}</p>
    @endforelse
  </div>
</div>

@if($reviewQueue->isNotEmpty())
<div class="card flush" id="review-queue">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('staff.review_queue') }}</h2>
      <span class="badge amber">{{ $reviewQueue->count() }}</span>
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.table_assignee') }}</th><th>{{ __('staff.table_task') }}</th><th>{{ __('staff.table_submitted') }}</th><th class="actions">{{ __('staff.table_action') }}</th></tr></thead>
      <tbody>
      @foreach($reviewQueue as $task)
        <tr>
          <td>{{ $task->user?->name ?? '—' }}</td>
          <td><b>{{ $task->title }}</b></td>
          <td class="small">{{ $task->submitted_at?->format('M j, g:i A') ?? '—' }}</td>
          <td class="actions"><a class="btn sm light" href="{{ route('staff.tasks.show', $task) }}">{{ __('staff.review') }}</a></td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>
@endif

<div class="card flush">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('staff.recent_shifts') }}</h2>
      <a class="btn sm light" href="{{ route('staff.timesheet') }}">{{ __('staff.view_timesheet') }}</a>
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_clock_in') }}</th>
          <th>{{ __('staff.table_clock_out') }}</th>
          <th>{{ __('staff.table_break') }}</th>
          <th>{{ __('staff.table_worked') }}</th>
          <th>{{ __('staff.table_earned') }}</th>
          <th>{{ __('staff.table_status') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($recentLogs as $log)
        <tr>
          <td>{{ $log->clock_in->format('M j, g:i A') }}</td>
          <td>{{ $log->clock_out?->format('M j, g:i A') ?? '—' }}</td>
          <td>{{ $log->break_minutes }}m</td>
          <td>{{ intdiv($log->workedSeconds(), 3600) }}h {{ intdiv($log->workedSeconds() % 3600, 60) }}m</td>
          <td>{{ \App\Models\StaffLedgerEntry::formatCents($log->computedEarnedCents()) }}</td>
          <td><span class="badge {{ $log->status === 'clocked_out' ? 'grey' : 'green' }}">{{ ucwords(str_replace('_', ' ', $log->status)) }}</span></td>
        </tr>
      @empty
        <tr><td colspan="6">{{ __('staff.no_shifts') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
  var timer = document.getElementById('staff-timer');
  if (timer) {
    var seconds = parseInt(timer.getAttribute('data-seconds') || '0', 10);
    var pad = function (n) { return n < 10 ? '0' + n : '' + n; };
    var tick = function () {
      var h = Math.floor(seconds / 3600), m = Math.floor((seconds % 3600) / 60), s = seconds % 60;
      timer.textContent = pad(h) + ':' + pad(m) + ':' + pad(s);
      seconds++;
    };
    tick();
    setInterval(tick, 1000);
  }

  // Best-effort geolocation for clock actions (optional; never blocks submit).
  if (navigator.geolocation) {
    var forms = document.querySelectorAll('.js-geo-form');
    navigator.geolocation.getCurrentPosition(function (pos) {
      forms.forEach(function (form) {
        var lat = form.querySelector('input[name="lat"]');
        var lng = form.querySelector('input[name="lng"]');
        if (lat) { lat.value = pos.coords.latitude.toFixed(7); }
        if (lng) { lng.value = pos.coords.longitude.toFixed(7); }
      });
    }, function () {}, { enableHighAccuracy: false, timeout: 4000, maximumAge: 300000 });
  }
})();
</script>
@endpush
