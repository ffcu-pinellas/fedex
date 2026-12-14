@extends('layouts.portal')
@section('title', __('staff.nav_positions'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.nav_positions') }}</h1>
    <p class="subtitle">{{ __('staff.positions_subtitle') }}</p>
  </div>
</div>
@include('admin.staff._nav')

<div class="card">
  <div class="card-title"><h2>{{ __('staff.add_position') }}</h2></div>
  <form method="POST" action="{{ route('admin.staff.positions.store') }}">
    @csrf
    <div class="frow3">
      <div>
        <label class="f" for="position-name">{{ __('staff.position_name') }} *</label>
        <input id="position-name" type="text" name="name" required maxlength="120">
      </div>
      <div style="grid-column:span 2">
        <label class="f" for="position-description">{{ __('staff.description') }}</label>
        <input id="position-description" type="text" name="description" maxlength="1000">
      </div>
    </div>
    <label class="f">{{ __('staff.permissions') }}</label>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:6px 18px">
      @foreach($catalogue as $permission => $meta)
        <label><input type="checkbox" name="permissions[]" value="{{ $permission }}"> {{ $meta[0] }} <span class="small">({{ $permission }})</span></label>
      @endforeach
    </div>
    <div style="margin-top:12px"><button class="btn orange" type="submit">{{ __('staff.add_position') }}</button></div>
  </form>
</div>

@foreach($positions as $position)
<div class="card">
  <form method="POST" action="{{ route('admin.staff.positions.update', $position) }}">
    @csrf
    @method('PUT')
    <div class="card-title">
      <h2>{{ $position->name }}</h2>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <span class="badge {{ $position->is_active ? 'green' : 'grey' }}">{{ $position->is_active ? __('staff.active') : __('staff.inactive') }}</span>
        <span class="badge">{{ __('staff.staff_on_position') }}: {{ $position->staff_details_count }}</span>
        <span class="small">{{ $position->slug }}</span>
      </div>
    </div>
    <div class="frow3">
      <div>
        <label class="f" for="pos-{{ $position->id }}-name">{{ __('staff.position_name') }}</label>
        <input id="pos-{{ $position->id }}-name" type="text" name="name" value="{{ $position->name }}" required maxlength="120">
      </div>
      <div style="grid-column:span 2">
        <label class="f" for="pos-{{ $position->id }}-description">{{ __('staff.description') }}</label>
        <input id="pos-{{ $position->id }}-description" type="text" name="description" value="{{ $position->description }}" maxlength="1000">
      </div>
    </div>
    <label class="f">{{ __('staff.permission_matrix') }}</label>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:6px 18px">
      @foreach($catalogue as $permission => $meta)
        <label><input type="checkbox" name="permissions[]" value="{{ $permission }}" {{ in_array($permission, $position->permissionKeys(), true) ? 'checked' : '' }}> {{ $meta[0] }} <span class="small">({{ $permission }})</span></label>
      @endforeach
    </div>
    <div style="margin-top:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
      <label><input type="checkbox" name="is_active" value="1" {{ $position->is_active ? 'checked' : '' }}> {{ __('staff.active') }}</label>
      <button class="btn orange" type="submit">{{ __('staff.save_changes') }}</button>
    </div>
  </form>
  <div style="margin-top:10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
    <form method="POST" action="{{ route('admin.staff.positions.toggle', $position) }}">
      @csrf
      <button class="btn light" type="submit">{{ $position->is_active ? __('staff.deactivate_position') : __('staff.activate_position') }}</button>
    </form>
    @if($position->staff_details_count === 0)
      <form method="POST" action="{{ route('admin.staff.positions.destroy', $position) }}" onsubmit="return confirm('{{ __('staff.confirm_delete_position') }}')">
        @csrf
        @method('DELETE')
        <button class="btn light" type="submit">{{ __('staff.delete') }}</button>
      </form>
    @else
      <span class="small">{{ __('staff.position_in_use') }}</span>
    @endif
  </div>
</div>
@endforeach
@endsection
