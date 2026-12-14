@extends('layouts.portal')
@section('title', __('staff.team_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.team_title') }}</h1>
    <p class="subtitle">{{ __('staff.team_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.dashboard') }}">{{ __('staff.nav_dashboard') }}</a>
    <a class="btn light" href="{{ route('staff.messages') }}">{{ __('staff.nav_messages') }}</a>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.directory') }}</h2><span class="badge">{{ $staff->count() }}</span></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_name') }}</th>
          <th>{{ __('staff.table_role') }}</th>
          <th>{{ __('staff.position') }}</th>
          <th>{{ __('staff.department') }}</th>
          <th>{{ __('staff.table_status') }}</th>
          <th>{{ __('staff.table_actions') }}</th>
        </tr>
      </thead>
      <tbody>
      @foreach($staff as $member)
        @php($memberDetail = $details->get($member->id))
        <tr>
          <td><b>{{ $member->name }}</b><br><span class="small">{{ $member->email }}</span></td>
          <td>{{ ucwords(str_replace('_', ' ', $member->role)) }}</td>
          <td>{{ $memberDetail?->position?->name ?? $member->position ?? '—' }}</td>
          <td>{{ $memberDetail?->department ?? $member->department ?? '—' }}</td>
          <td>
            @if(in_array($member->id, $onDuty, true))
              <span class="badge green">{{ __('staff.on_duty') }}</span>
            @else
              <span class="badge grey">{{ __('staff.off_duty') }}</span>
            @endif
            @if($memberDetail && ! $memberDetail->is_active)<span class="badge red">{{ __('staff.inactive') }}</span>@endif
          </td>
          <td>
            @if((int) $member->id !== (int) $user->id && $member->is_active)
              <a class="btn sm light" href="{{ route('staff.messages', ['with' => $member->id]) }}">{{ __('staff.message') }}</a>
            @endif
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.positions_available') }}</h2></div>
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
    @foreach($positions as $position)
      <div class="card" style="margin:0;box-shadow:none">
        <b>{{ $position->name }}</b>
        <div class="small">{{ $position->description ?: '—' }}</div>
        <div class="small" style="margin-top:8px">
          {{ __('staff.staff_on_position') }}: {{ $details->filter(fn ($detail) => (int) $detail->position_id === (int) $position->id)->count() }}
        </div>
      </div>
    @endforeach
  </div>
</div>
@endsection
