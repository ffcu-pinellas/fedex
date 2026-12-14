@extends('layouts.portal')
@section('title', __('staff.timesheet_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.timesheet_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('staff.timesheet_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="{{ route('staff.timesheet', ['week' => $prevWeek]) }}">← {{ __('staff.previous_week') }}</a>
    <a class="btn light sm" href="{{ route('staff.timesheet', ['week' => $nextWeek]) }}">{{ __('staff.next_week') }} →</a>
  </div>
</div>
@include('staff._nav')

<div class="grid">
  <div class="kpi">
    <span class="lbl">{{ __('staff.week') }}</span>
    <span class="num num-compact">{{ $weekStart->format('M j') }} – {{ $weekEnd->format('M j, Y') }}</span>
    <span class="hint">{{ __('staff.pay_schedule') }}: {{ ucfirst(str_replace('_', ' ', $detail->pay_schedule ?? 'biweekly')) }}</span>
  </div>
  <div class="kpi green">
    <span class="lbl">{{ __('staff.total_hours') }}</span>
    <span class="num">{{ intdiv($totalSeconds, 3600) }}h {{ intdiv($totalSeconds % 3600, 60) }}m</span>
    <span class="hint">{{ __('staff.rate_label') }}: {{ $detail ? \App\Models\StaffLedgerEntry::formatCents($detail->hourlyRateCents()) . __('staff.per_hour') : '—' }}</span>
  </div>
  <div class="kpi orange">
    <span class="lbl">{{ __('staff.total_earnings') }}</span>
    <span class="num">{{ \App\Models\StaffLedgerEntry::formatCents($totalCents) }}</span>
    <span class="hint">{{ __('staff.snapshot_note') }}</span>
  </div>
</div>

<div class="card flush">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('staff.shifts') }}</h2>
      <span class="badge">{{ $logs->count() }}</span>
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_date') }}</th>
          <th>{{ __('staff.table_clock_in') }}</th>
          <th>{{ __('staff.table_clock_out') }}</th>
          <th>{{ __('staff.table_break') }}</th>
          <th>{{ __('staff.table_worked') }}</th>
          <th>{{ __('staff.table_earned') }}</th>
          <th>{{ __('staff.table_status') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($logs as $log)
        <tr>
          <td>{{ $log->clock_in->format('D, M j') }}</td>
          <td>{{ $log->clock_in->format('g:i A') }}</td>
          <td>{{ $log->clock_out?->format('g:i A') ?? '—' }}</td>
          <td>{{ $log->break_minutes }}m</td>
          <td>{{ intdiv($log->workedSeconds(), 3600) }}h {{ intdiv($log->workedSeconds() % 3600, 60) }}m</td>
          <td>{{ \App\Models\StaffLedgerEntry::formatCents($log->computedEarnedCents()) }}</td>
          <td>
            <span class="badge {{ $log->status === 'clocked_out' ? 'grey' : 'green' }}">{{ ucwords(str_replace('_', ' ', $log->status)) }}</span>
            @if($log->approved_by)<span class="badge green">{{ __('staff.approved') }}</span>@endif
          </td>
        </tr>
      @empty
        <tr><td colspan="7">{{ __('staff.no_time_logs') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
