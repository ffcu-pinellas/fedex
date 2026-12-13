@extends('layouts.portal')
@section('title', 'Staff Portal')
@section('content')
<div class="card">
  <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:center">
    <div>
      <h2 style="margin:0">Staff Portal</h2>
      <p class="small" style="margin:6px 0 0">{{ $user->name }}{{ $user->position ? ' · ' . $user->position : '' }}{{ $user->department ? ' · ' . $user->department : '' }} · {{ ucfirst($user->role) }}</p>
    </div>
    <span style="flex:1"></span>
    <div style="text-align:right">
      <div class="small">Today: <b>{{ intdiv($todayMinutes,60) }}h {{ $todayMinutes % 60 }}m</b> · This week: <b>{{ intdiv($weekMinutes,60) }}h {{ $weekMinutes % 60 }}m</b></div>
      <div class="small">Unread messages: <b>{{ $unread }}</b></div>
    </div>
  </div>

  <div style="border:1px solid #dfe0e8;border-radius:4px;padding:18px;margin-top:18px;background:#f7f7fa">
    @if($open)
      <div style="font-size:18px"><b>Clocked in</b> since {{ $open->clock_in->format('g:i A') }}@if($open->status === 'on_break') <span class="badge">On break</span>@endif</div>
      <div style="display:flex;gap:10px;margin-top:14px;flex-wrap:wrap">
        @if($open->status === 'clocked_in')
        <form method="POST" action="{{ route('staff.break.start') }}">@csrf<button class="btn light">Start break</button></form>
        @else
        <form method="POST" action="{{ route('staff.break.end') }}">@csrf<button class="btn">End break</button></form>
        @endif
        <form method="POST" action="{{ route('staff.clock.out') }}">@csrf<button class="btn orange">Clock out</button></form>
      </div>
    @else
      <div style="font-size:18px"><b>Not clocked in</b></div>
      <form method="POST" action="{{ route('staff.clock.in') }}" style="margin-top:14px">@csrf<button class="btn orange" style="font-size:16px;padding:12px 26px">Clock in</button></form>
    @endif
  </div>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-top:18px">
    <div style="border:1px solid #dfe0e8;border-radius:4px;padding:16px">
      <b>On duty now ({{ $clockedIn->count() }})</b>
      @forelse($clockedIn as $log)<div class="small" style="margin-top:6px">{{ $log->user->name }} — since {{ $log->clock_in->format('g:i A') }}@if($log->status==='on_break') (break)@endif</div>@empty<div class="small" style="margin-top:6px">Nobody clocked in.</div>@endforelse
    </div>
    <div style="border:1px solid #dfe0e8;border-radius:4px;padding:16px">
      <b>My open tasks ({{ $myTasks->count() }})</b>
      @forelse($myTasks->take(5) as $t)<div class="small" style="margin-top:6px">{{ $t->title }}@if($t->due_at) · due {{ $t->due_at->format('M j') }}@endif</div>@empty<div class="small" style="margin-top:6px">No open tasks. <a href="{{ route('staff.tasks') }}">Open tasks</a></div>@endforelse
    </div>
    <div style="border:1px solid #dfe0e8;border-radius:4px;padding:16px">
      <b>Quick links</b>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
        <a class="btn" href="{{ route('staff.chat') }}">Team chat</a>
        <a class="btn light" href="{{ route('staff.tasks') }}">Tasks</a>
        <a class="btn light" href="{{ route('staff.team') }}">Team</a>
        <a class="btn light" href="{{ route('staff.payouts') }}">Pay</a>
        <a class="btn orange" href="{{ route('staff.courier') }}">Courier view</a>
      </div>
    </div>
  </div>

  <h3 style="color:var(--purple-dark);margin-top:24px">My recent shifts</h3>
  <table>
    <thead><tr><th>Clock in</th><th>Clock out</th><th>Break</th><th>Worked</th><th>Status</th></tr></thead>
    <tbody>
    @forelse($recentLogs as $l)
      <tr><td>{{ $l->clock_in->format('M j, g:i A') }}</td><td>{{ $l->clock_out?->format('M j, g:i A') ?? '—' }}</td><td>{{ $l->break_minutes }}m</td><td>{{ intdiv($l->workedMinutes(),60) }}h {{ $l->workedMinutes() % 60 }}m</td><td>{{ ucwords(str_replace('_',' ',$l->status)) }}</td></tr>
    @empty<tr><td colspan="5">No shifts yet.</td></tr>@endforelse
    </tbody>
  </table>
</div>
@endsection
