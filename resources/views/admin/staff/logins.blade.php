@extends('layouts.portal')
@section('title', __('staff.login_logs'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.login_logs') }}</h1>
    <p class="subtitle">{{ __('staff.login_logs_subtitle') }}</p>
  </div>
</div>
@include('admin.staff._nav')

<div class="card">
  <form method="GET" action="{{ route('admin.staff.logins') }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-bottom:16px">
    <div>
      <label class="f" for="ll-user">{{ __('staff.staff_user') }}</label>
      <select id="ll-user" name="user">
        <option value="">{{ __('staff.all') }}</option>
        @foreach($staff as $member)
          <option value="{{ $member->id }}" {{ (int) $userId === (int) $member->id ? 'selected' : '' }}>{{ $member->name }}</option>
        @endforeach
      </select>
    </div>
    <button class="btn" type="submit">{{ __('staff.filter') }}</button>
    <a class="btn light" href="{{ route('admin.staff.logins') }}">{{ __('staff.reset') }}</a>
  </form>

  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_name') }}</th>
          <th>{{ __('staff.logged_in_at') }}</th>
          <th>{{ __('staff.ip') }}</th>
          <th>{{ __('staff.location') }}</th>
          <th>{{ __('staff.user_agent') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($logs as $log)
        <tr>
          <td><a href="{{ route('admin.staff.show', $log->user_id) }}">{{ $log->user?->name ?? '—' }}</a></td>
          <td>{{ $log->logged_in_at?->format('M j, Y g:i A') ?? '—' }}</td>
          <td>{{ $log->ip ?? '—' }}</td>
          <td>{{ $log->location ?? '—' }}</td>
          <td class="small">{{ \Illuminate\Support\Str::limit((string) $log->user_agent, 100) }}</td>
        </tr>
      @empty
        <tr><td colspan="5">{{ __('staff.no_login_logs') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div style="margin-top:14px">{{ $logs->links() }}</div>
</div>
@endsection
