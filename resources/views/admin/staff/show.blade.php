@extends('layouts.portal')
@section('title', $user->name)
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ $user->name }}</h1>
    <p class="subtitle">
      {{ $user->email }} · {{ ucwords(str_replace('_', ' ', $user->role)) }}
      @if($detail?->position) · {{ $detail->position->name }}@endif
      @if($detail?->staff_id) · {{ __('staff.staff_id') }}: {{ $detail->staff_id }}@endif
      @if($detail) <span class="badge {{ $detail->is_active ? 'green' : 'grey' }}">{{ $detail->is_active ? __('staff.active') : __('staff.inactive') }}</span>@endif
    </p>
  </div>
  <div class="actions">
    <a class="btn" href="{{ route('admin.staff.edit', $user) }}">{{ __('staff.edit') }}</a>
    @if($detail)
      <form method="POST" action="{{ route('admin.staff.toggle', $user) }}">@csrf
        <button class="btn {{ $detail->is_active ? 'light' : 'orange' }}" type="submit">{{ $detail->is_active ? __('staff.deactivate') : __('staff.activate') }}</button>
      </form>
    @endif
    <a class="btn light" href="{{ route('admin.staff.index') }}">{{ __('staff.back') }}</a>
  </div>
</div>
@include('admin.staff._nav')

<div class="grid">
  <div class="kpi green">
    <span class="small" style="color:#e5f6e8">{{ __('staff.available_balance') }}</span>
    <b style="font-size:24px">{{ \App\Models\StaffLedgerEntry::formatCents($balance['available_cents']) }}</b>
  </div>
  <div class="kpi">
    <span class="small" style="color:#e8dcf5">{{ __('staff.earned') }}</span>
    <b style="font-size:24px">{{ \App\Models\StaffLedgerEntry::formatCents($balance['earned_cents']) }}</b>
  </div>
  <div class="kpi orange">
    <span class="small" style="color:#fff2e2">{{ __('staff.debts_holds') }}</span>
    <b style="font-size:24px">{{ \App\Models\StaffLedgerEntry::formatCents($balance['debts_cents'] + $balance['holds_cents']) }}</b>
  </div>
  <div class="kpi">
    <span class="small" style="color:#e8dcf5">{{ __('staff.hourly_rate') }}</span>
    <b style="font-size:24px">{{ $detail ? \App\Models\StaffLedgerEntry::formatCents($detail->hourlyRateCents()) . '/hr' : '—' }}</b>
  </div>
</div>

<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr))">
  <div class="card">
    <div class="card-title"><h2>{{ __('staff.employment') }}</h2></div>
    <div class="table-scroll">
<table class="tbl">
      <tbody>
        <tr><th style="width:170px">{{ __('staff.position') }}</th><td>{{ $detail?->position?->name ?? '—' }}</td></tr>
        <tr><th>{{ __('staff.department') }}</th><td>{{ $detail?->department ?? '—' }}</td></tr>
        <tr><th>{{ __('staff.hired_at') }}</th><td>{{ $detail?->hired_at?->format('M j, Y') ?? '—' }}</td></tr>
        <tr><th>{{ __('staff.pay_schedule') }}</th><td>{{ $detail ? ucfirst(str_replace('_', ' ', $detail->pay_schedule)) : '—' }}</td></tr>
        <tr><th>{{ __('staff.next_pay_date') }}</th><td>{{ $detail?->next_pay_date?->format('M j, Y') ?? '—' }}</td></tr>
        <tr><th>{{ __('staff.assigned_officer') }}</th><td>{{ $detail?->assignedOfficer?->name ?? '—' }}</td></tr>
      </tbody>
    </table>
</div>
  </div>
  <div class="card">
    <div class="card-title"><h2>{{ __('staff.payment_details') }}</h2></div>
    <div class="table-scroll">
<table class="tbl">
      <tbody>
        <tr><th style="width:170px">{{ __('staff.payment_method') }}</th><td>{{ $detail ? ucwords(str_replace('_', ' ', $detail->payment_method)) : '—' }}</td></tr>
        <tr><th>{{ __('staff.bank_name') }}</th><td>{{ $detail?->bank_name ?? '—' }}</td></tr>
        <tr><th>{{ __('staff.account_number') }}</th><td>{{ $detail?->maskedAccountNumber() ?? '—' }}</td></tr>
        <tr><th>{{ __('staff.routing_number') }}</th><td>{{ $detail?->bank_routing_number ? '••••' : '—' }}</td></tr>
        <tr><th>{{ __('staff.payment_verified') }}</th><td>{!! $detail?->payment_verified ? '<span class="badge green">' . __('staff.verified') . '</span>' : '<span class="badge amber">' . __('staff.not_verified') . '</span>' !!}</td></tr>
        <tr><th>{{ __('staff.notes') }}</th><td class="small">{{ $detail?->notes ?: '—' }}</td></tr>
      </tbody>
    </table>
</div>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.time_logs') }}</h2><a class="btn sm light" href="{{ route('admin.staff.timelogs', ['user' => $user->id]) }}">{{ __('staff.view_all') }}</a></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.table_clock_in') }}</th><th>{{ __('staff.table_clock_out') }}</th><th>{{ __('staff.table_break') }}</th><th>{{ __('staff.table_worked') }}</th><th>{{ __('staff.table_earned') }}</th><th>{{ __('staff.table_status') }}</th><th>{{ __('staff.table_actions') }}</th></tr></thead>
      <tbody>
      @forelse($timeLogs as $log)
        <tr>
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
                <input type="datetime-local" name="clock_in" value="{{ $log->clock_in->format('Y-m-d\TH:i') }}" required>
                <input type="datetime-local" name="clock_out" value="{{ $log->clock_out?->format('Y-m-d\TH:i') }}">
                <input type="number" name="break_minutes" min="0" max="1440" value="{{ $log->break_minutes }}" style="max-width:90px" aria-label="{{ __('staff.break_minutes') }}">
                <button class="btn sm" type="submit">{{ __('staff.adjust') }}</button>
              </form>
            </div>
          </td>
        </tr>
      @empty
        <tr><td colspan="7">{{ __('staff.no_time_logs') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.ledger') }}</h2><a class="btn sm light" href="{{ route('admin.staff.ledger', ['user' => $user->id]) }}">{{ __('staff.manage_ledger') }}</a></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.table_date') }}</th><th>{{ __('staff.table_type') }}</th><th>{{ __('staff.table_amount') }}</th><th>{{ __('staff.table_paid') }}</th><th>{{ __('staff.table_status') }}</th><th>{{ __('staff.details') }}</th></tr></thead>
      <tbody>
      @forelse($ledger as $entry)
        <tr>
          <td>{{ $entry->entry_date?->format('M j, Y') ?? $entry->created_at->format('M j, Y') }}</td>
          <td>{{ ucwords(str_replace('_', ' ', $entry->type)) }}</td>
          <td>{{ \App\Models\StaffLedgerEntry::formatCents($entry->amount_cents) }}</td>
          <td>{{ \App\Models\StaffLedgerEntry::formatCents($entry->paid_cents) }}</td>
          <td>{{ ucwords(str_replace('_', ' ', $entry->status)) }}</td>
          <td class="small">{{ $entry->description ?: '—' }}</td>
        </tr>
      @empty
        <tr><td colspan="6">{{ __('staff.no_entries') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(360px,1fr))">
  <div class="card">
    <div class="card-title"><h2>{{ __('staff.my_requests') }}</h2><a class="btn sm light" href="{{ route('admin.staff.payouts') }}">{{ __('staff.payout_review_queue') }}</a></div>
    <div class="table-scroll">
      <table class="tbl">
        <thead><tr><th>{{ __('staff.amount') }}</th><th>{{ __('staff.table_status') }}</th><th>{{ __('staff.requested') }}</th></tr></thead>
        <tbody>
        @forelse($payouts as $payout)
          <tr>
            <td>{{ \App\Models\StaffLedgerEntry::formatCents($payout->amountCents()) }}</td>
            <td><span class="badge">{{ ucfirst($payout->status) }}</span></td>
            <td>{{ $payout->created_at->format('M j, Y') }}</td>
          </tr>
        @empty
          <tr><td colspan="3">{{ __('staff.no_requests') }}</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <div class="card-title"><h2>{{ __('staff.tasks_title') }}</h2></div>
    <div class="table-scroll">
      <table class="tbl">
        <thead><tr><th>{{ __('staff.table_task') }}</th><th>{{ __('staff.table_status') }}</th><th>{{ __('staff.due') }}</th></tr></thead>
        <tbody>
        @forelse($tasks as $task)
          <tr>
            <td><a href="{{ route('staff.tasks.show', $task) }}">{{ $task->title }}</a></td>
            <td><span class="badge">{{ ucwords(str_replace('_', ' ', $task->status)) }}</span></td>
            <td>{{ $task->due_at?->format('M j') ?? '—' }}</td>
          </tr>
        @empty
          <tr><td colspan="3">{{ __('staff.no_tasks') }}</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.login_logs') }}</h2><a class="btn sm light" href="{{ route('admin.staff.logins', ['user' => $user->id]) }}">{{ __('staff.view_all') }}</a></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.logged_in_at') }}</th><th>{{ __('staff.ip') }}</th><th>{{ __('staff.location') }}</th><th>{{ __('staff.user_agent') }}</th></tr></thead>
      <tbody>
      @forelse($loginLogs as $log)
        <tr>
          <td>{{ $log->logged_in_at?->format('M j, g:i A') ?? '—' }}</td>
          <td>{{ $log->ip ?? '—' }}</td>
          <td>{{ $log->location ?? '—' }}</td>
          <td class="small">{{ \Illuminate\Support\Str::limit((string) $log->user_agent, 80) }}</td>
        </tr>
      @empty
        <tr><td colspan="4">{{ __('staff.no_login_logs') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
