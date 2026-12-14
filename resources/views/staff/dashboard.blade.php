@extends('layouts.portal')
@section('title', __('staff.dashboard_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.dashboard_title') }}</h1>
    <p class="subtitle">
      {{ $user->name }}
      @if($detail?->position) · {{ $detail->position->name }}@endif
      @if($detail?->department) · {{ $detail->department }}@endif
      · {{ ucfirst(str_replace('_', ' ', $user->role)) }}
    </p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.messages') }}">{{ __('staff.nav_messages') }}@if($unread) <span class="badge">{{ $unread }}</span>@endif</a>
    <a class="btn light" href="{{ route('staff.tasks') }}">{{ __('staff.nav_tasks') }}</a>
    <a class="btn light" href="{{ route('staff.payouts') }}">{{ __('staff.nav_pay') }}</a>
    <a class="btn orange" href="{{ route('staff.courier') }}">{{ __('staff.nav_courier') }}</a>
  </div>
</div>

<div class="grid">
  <div class="kpi">
    <span class="small" style="color:#e8dcf5">{{ __('staff.kpi_today_hours') }}</span>
    <b style="font-size:26px">{{ intdiv($todaySeconds, 3600) }}h {{ intdiv($todaySeconds % 3600, 60) }}m</b>
    <span class="small" style="color:#e8dcf5">{{ __('staff.kpi_today_earnings') }}: {{ \App\Models\StaffLedgerEntry::formatCents($todayCents) }}</span>
  </div>
  <div class="kpi">
    <span class="small" style="color:#e8dcf5">{{ __('staff.kpi_week_hours') }}</span>
    <b style="font-size:26px">{{ intdiv($weekSeconds, 3600) }}h {{ intdiv($weekSeconds % 3600, 60) }}m</b>
    <span class="small" style="color:#e8dcf5">{{ __('staff.kpi_week_earnings') }}: {{ \App\Models\StaffLedgerEntry::formatCents($weekCents) }}</span>
  </div>
  <div class="kpi green">
    <span class="small" style="color:#e5f6e8">{{ __('staff.kpi_available_balance') }}</span>
    <b style="font-size:26px">{{ \App\Models\StaffLedgerEntry::formatCents($balance['available_cents']) }}</b>
    <span class="small" style="color:#e5f6e8">{{ __('staff.kpi_balance_hint') }}</span>
  </div>
  <a class="kpi orange" href="{{ route('staff.messages') }}">
    <span class="small" style="color:#fff2e2">{{ __('staff.kpi_unread_messages') }}</span>
    <b style="font-size:26px">{{ $unread }}</b>
    <span class="small" style="color:#fff2e2">{{ __('staff.kpi_open_messages') }}</span>
  </a>
</div>

<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr))">
  <div class="card">
    <div class="card-title">
      <h2>{{ __('staff.clock_card_title') }}</h2>
      @if($open)<span class="badge green">{{ __('staff.clocked_in') }}</span>@else<span class="badge grey">{{ __('staff.not_clocked_in') }}</span>@endif
    </div>

    @if($open)
      <p class="small">
        {{ __('staff.clocked_in_since', ['time' => $open->clock_in->format('g:i A')]) }}
        @if($open->status === 'on_break') · <span class="badge amber">{{ __('staff.on_break') }}</span>@endif
        · {{ __('staff.rate_snapshot') }}: {{ \App\Models\StaffLedgerEntry::formatCents((int) $open->hourly_rate_cents_snapshot) }}{{ __('staff.per_hour') }}
      </p>
      <div style="font-size:34px;font-weight:700;color:var(--purple)" id="staff-timer" data-seconds="{{ $elapsedSeconds }}">00:00:00</div>
      <div class="actions" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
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
      <p class="small">{{ __('staff.clock_hint') }}</p>
      <form method="POST" action="{{ route('staff.clock.in') }}" class="js-geo-form">
        @csrf
        <input type="hidden" name="lat" value=""><input type="hidden" name="lng" value="">
        <button class="btn orange" style="margin-top:12px">{{ __('staff.clock_in') }}</button>
      </form>
    @endif

    <div class="small" style="margin-top:16px;display:flex;gap:16px;flex-wrap:wrap">
      <span>{{ __('staff.next_pay_date') }}: <b>{{ $nextPayDate ? $nextPayDate->format('M j, Y') : '—' }}</b></span>
      <span>{{ __('staff.pay_schedule') }}: <b>{{ ucfirst(str_replace('_', ' ', $detail->pay_schedule ?? 'biweekly')) }}</b></span>
      <a href="{{ route('staff.timesheet') }}">{{ __('staff.view_timesheet') }}</a>
    </div>
  </div>

  <div class="card">
    <div class="card-title"><h2>{{ __('staff.on_duty_now') }}</h2><span class="badge">{{ $clockedIn->count() }}</span></div>
    @forelse($clockedIn as $log)
      <div class="small" style="display:flex;justify-content:space-between;gap:10px;padding:5px 0;border-bottom:1px solid var(--line)">
        <span>{{ $log->user?->name ?? '—' }}@if($log->status === 'on_break') <span class="badge amber">{{ __('staff.break') }}</span>@endif</span>
        <span>{{ $log->clock_in->format('g:i A') }}</span>
      </div>
    @empty
      <p class="small">{{ __('staff.nobody_clocked_in') }}</p>
    @endforelse
    @if($pendingPayouts->isNotEmpty())
      <div class="section-title">{{ __('staff.pending_payouts') }}</div>
      @foreach($pendingPayouts as $p)
        <div class="small" style="display:flex;justify-content:space-between;padding:4px 0">
          <span>{{ \App\Models\StaffLedgerEntry::formatCents($p->amountCents()) }}</span>
          <span class="badge amber">{{ ucfirst($p->status) }}</span>
        </div>
      @endforeach
    @endif
  </div>
</div>

<div class="card">
  <div class="card-title">
    <h2>{{ __('staff.my_open_tasks') }}</h2>
    <a href="{{ route('staff.tasks') }}" class="btn light sm">{{ __('staff.view_all') }}</a>
  </div>
  @forelse($myTasks as $task)
    <div class="small" style="display:flex;justify-content:space-between;gap:12px;align-items:center;padding:8px 0;border-bottom:1px solid var(--line)">
      <span>
        <b>{{ $task->title }}</b>
        @if($task->due_at) · {{ __('staff.due') }} {{ $task->due_at->format('M j') }}@endif
        @if($task->priority !== 'normal') · <span class="badge {{ $task->priority === 'urgent' ? 'red' : 'amber' }}">{{ ucfirst($task->priority) }}</span>@endif
      </span>
      <span class="badge {{ $task->status === 'returned' ? 'red' : '' }}">{{ ucwords(str_replace('_', ' ', $task->status)) }}</span>
    </div>
  @empty
    <p class="small">{{ __('staff.no_open_tasks') }}</p>
  @endforelse
</div>

@if($reviewQueue->isNotEmpty())
<div class="card">
  <div class="card-title"><h2>{{ __('staff.review_queue') }}</h2><span class="badge amber">{{ $reviewQueue->count() }}</span></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.table_assignee') }}</th><th>{{ __('staff.table_task') }}</th><th>{{ __('staff.table_submitted') }}</th><th></th></tr></thead>
      <tbody>
      @foreach($reviewQueue as $task)
        <tr>
          <td>{{ $task->user?->name }}</td>
          <td>{{ $task->title }}</td>
          <td>{{ $task->submitted_at?->format('M j, g:i A') ?? '—' }}</td>
          <td><a class="btn sm" href="{{ route('staff.tasks.show', $task) }}">{{ __('staff.review') }}</a></td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>
@endif

<div class="card">
  <div class="card-title"><h2>{{ __('staff.recent_shifts') }}</h2><a class="btn light sm" href="{{ route('staff.timesheet') }}">{{ __('staff.view_timesheet') }}</a></div>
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
