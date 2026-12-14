@extends('layouts.portal')
@section('title', __('staff.team_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.team_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('staff.team_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.messages') }}">{{ __('staff.messages_title') }}</a>
  </div>
</div>
@include('staff._nav')

<div class="card flush">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('staff.directory') }}</h2>
      <span class="badge">{{ $staff->count() }}</span>
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_name') }}</th>
          <th>{{ __('staff.table_role') }}</th>
          <th>{{ __('staff.position') }}</th>
          <th>{{ __('staff.department') }}</th>
          <th>{{ __('staff.table_status') }}</th>
          <th class="actions">{{ __('staff.table_actions') }}</th>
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
          <td class="actions">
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

<div class="card flush">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('staff.positions_available') }}</h2>
      <span class="badge">{{ $positions->count() }}</span>
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.position') }}</th>
          <th>{{ __('staff.description') }}</th>
          <th>{{ __('staff.staff_on_position') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($positions as $position)
        <tr>
          <td><b>{{ $position->name }}</b></td>
          <td>{{ $position->description ?: '—' }}</td>
          <td>{{ $details->filter(fn ($detail) => (int) $detail->position_id === (int) $position->id)->count() }}</td>
        </tr>
      @empty
        <tr><td colspan="3">{{ __('staff.none') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
