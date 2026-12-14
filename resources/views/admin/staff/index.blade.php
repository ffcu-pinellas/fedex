@extends('layouts.portal')
@section('title', __('staff.admin_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.admin_title') }}</h1>
    <p class="subtitle">{{ __('staff.admin_subtitle') }}</p>
  </div>
</div>
@include('admin.staff._nav')

<div class="card">
  <div class="card-title"><h2>{{ __('staff.roster') }}</h2><span class="badge">{{ $users->total() }}</span></div>
  <form method="GET" action="{{ route('admin.staff.index') }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-bottom:16px">
    <div>
      <label class="f" for="filter-q">{{ __('staff.search') }}</label>
      <input id="filter-q" type="search" name="q" value="{{ $q }}" placeholder="{{ __('staff.search_placeholder') }}">
    </div>
    <div>
      <label class="f" for="filter-position">{{ __('staff.position') }}</label>
      <select id="filter-position" name="position">
        <option value="">{{ __('staff.all_positions') }}</option>
        @foreach($positions as $position)
          <option value="{{ $position->id }}" {{ (int) $positionId === (int) $position->id ? 'selected' : '' }}>{{ $position->name }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label class="f" for="filter-active">{{ __('staff.table_status') }}</label>
      <select id="filter-active" name="active">
        <option value="">{{ __('staff.all') }}</option>
        <option value="1" {{ $active === '1' ? 'selected' : '' }}>{{ __('staff.active') }}</option>
        <option value="0" {{ $active === '0' ? 'selected' : '' }}>{{ __('staff.inactive') }}</option>
      </select>
    </div>
    <button class="btn" type="submit">{{ __('staff.filter') }}</button>
    <a class="btn light" href="{{ route('admin.staff.index') }}">{{ __('staff.reset') }}</a>
  </form>

  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_name') }}</th>
          <th>{{ __('staff.staff_id') }}</th>
          <th>{{ __('staff.position') }}</th>
          <th>{{ __('staff.department') }}</th>
          <th>{{ __('staff.hourly_rate') }}</th>
          <th>{{ __('staff.pay_schedule') }}</th>
          <th>{{ __('staff.table_status') }}</th>
          <th>{{ __('staff.table_actions') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($users as $staffUser)
        @php($detail = $details->get($staffUser->id))
        <tr>
          <td>
            <a href="{{ route('admin.staff.show', $staffUser) }}"><b>{{ $staffUser->name }}</b></a>
            <br><span class="small">{{ $staffUser->email }} · {{ ucwords(str_replace('_', ' ', $staffUser->role)) }}</span>
          </td>
          <td>{{ $detail?->staff_id ?? '—' }}</td>
          <td>{{ $detail?->position?->name ?? $staffUser->position ?? '—' }}</td>
          <td>{{ $detail?->department ?? '—' }}</td>
          <td>{{ $detail && $detail->hourly_rate !== null ? \App\Models\StaffLedgerEntry::formatCents($detail->hourlyRateCents()) . '/hr' : '—' }}</td>
          <td>{{ $detail ? ucfirst(str_replace('_', ' ', $detail->pay_schedule)) : '—' }}</td>
          <td>
            @if($detail?->is_active)
              <span class="badge green">{{ __('staff.active') }}</span>
            @else
              <span class="badge grey">{{ __('staff.no_profile') }}</span>
            @endif
          </td>
          <td>
            <div style="display:flex;gap:6px;flex-wrap:wrap">
              <a class="btn sm light" href="{{ route('admin.staff.show', $staffUser) }}">{{ __('staff.view') }}</a>
              <a class="btn sm light" href="{{ route('admin.staff.edit', $staffUser) }}">{{ __('staff.edit') }}</a>
              @if($detail)
                <form method="POST" action="{{ route('admin.staff.toggle', $staffUser) }}">@csrf
                  <button class="btn sm {{ $detail->is_active ? 'light' : 'orange' }}" type="submit">{{ $detail->is_active ? __('staff.deactivate') : __('staff.activate') }}</button>
                </form>
              @endif
            </div>
          </td>
        </tr>
      @empty
        <tr><td colspan="8">{{ __('staff.no_results') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div style="margin-top:14px">{{ $users->links() }}</div>
</div>
@endsection
