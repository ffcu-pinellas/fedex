@extends('layouts.portal')
@section('title', __('staff.time_logs'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.time_logs') }}</h1>
    <p class="subtitle">{{ __('staff.timelogs_subtitle') }}</p>
  </div>
</div>
@include('admin.staff._nav')

<div class="card">
  <form method="GET" action="{{ route('admin.staff.timelogs') }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-bottom:16px">
    <div>
      <label class="f" for="tl-user">{{ __('staff.staff_user') }}</label>
      <select id="tl-user" name="user">
        <option value="">{{ __('staff.all') }}</option>
        @foreach($staff as $member)
          <option value="{{ $member->id }}" {{ (int) $userId === (int) $member->id ? 'selected' : '' }}>{{ $member->name }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label class="f" for="tl-status">{{ __('staff.table_status') }}</label>
      <select id="tl-status" name="status">
        <option value="">{{ __('staff.all') }}</option>
        @foreach(\App\Models\StaffTimeLog::STATUSES as $logStatus)
          <option value="{{ $logStatus }}" {{ $status === $logStatus ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $logStatus)) }}</option>
        @endforeach
      </select>
    </div>
    <button class="btn" type="submit">{{ __('staff.filter') }}</button>
    <a class="btn light" href="{{ route('admin.staff.timelogs') }}">{{ __('staff.reset') }}</a>
  </form>

  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_name') }}</th>
          <th>{{ __('staff.table_clock_in') }}</th>
          <th>{{ __('staff.table_clock_out') }}</th>
          <th>{{ __('staff.table_break') }}</th>
          <th>{{ __('staff.table_worked') }}</th>
          <th>{{ __('staff.table_earned') }}</th>
          <th>{{ __('staff.table_status') }}</th>
          <th>{{ __('staff.table_actions') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($logs as $log)
        <tr>
          <td><a href="{{ route('admin.staff.show', $log->user_id) }}">{{ $log->user?->name ?? '—' }}</a></td>
          <td>{{ $log->clock_in->format('M j, g:i A') }}</td>
          <td>{{ $log->clock_out?->format('M j, g:i A') ?? '—' }}</td>
          <td>{{ $log->break_minutes }}m</td>
          <td>{{ intdiv($log->workedSeconds(), 3600) }}h {{ intdiv($log->workedSeconds() % 3600, 60) }}m</td>
          <td>{{ \App\Models\StaffLedgerEntry::formatCents($log->computedEarnedCents()) }}</td>
          <td>
            <span class="badge {{ $log->status === 'clocked_out' ? 'grey' : 'green' }}">{{ ucwords(str_replace('_', ' ', $log->status)) }}</span>
            @if($log->approved_by)<span class="badge green">{{ __('staff.approved') }}</span>@endif
          </td>
          <td>
            <div style="display:flex;gap:6px;flex-wrap:wrap">
              @if(! $log->approved_by)
                <form method="POST" action="{{ route('admin.staff.timelogs.approve', $log) }}">@csrf<button class="btn sm light" type="submit">{{ __('staff.approve') }}</button></form>
              @endif
              <form method="POST" action="{{ route('admin.staff.timelogs.adjust', $log) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                @csrf
                <input type="datetime-local" name="clock_in" value="{{ $log->clock_in->format('Y-m-d\TH:i') }}" required aria-label="{{ __('staff.table_clock_in') }}">
                <input type="datetime-local" name="clock_out" value="{{ $log->clock_out?->format('Y-m-d\TH:i') }}" aria-label="{{ __('staff.table_clock_out') }}">
                <input type="number" name="break_minutes" min="0" max="1440" value="{{ $log->break_minutes }}" style="max-width:90px" aria-label="{{ __('staff.break_minutes') }}">
                <button class="btn sm" type="submit">{{ __('staff.adjust') }}</button>
              </form>
            </div>
          </td>
        </tr>
      @empty
        <tr><td colspan="8">{{ __('staff.no_time_logs') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div style="margin-top:14px">{{ $logs->links() }}</div>
</div>
@endsection
