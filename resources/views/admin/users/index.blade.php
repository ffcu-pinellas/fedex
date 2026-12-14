@extends('layouts.portal')
@section('title', __('ui.common.nav.users_staff'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('ui.common.nav.users_staff') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('ui.admin.users.customers_officers_and_admins_officers_only_se') }}</p>
  </div>
</div>

<details class="editbox">
  <summary>{{ __('ui.admin.users.create_account_customer_officer_admin') }}</summary>
  <form method="POST" action="{{ route('admin.users.store') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.name') }}</label><input type="text" name="name" required></div>
      <div><label class="f">{{ __('ui.common.fields.email') }}</label><input type="email" name="email" required></div>
      <div><label class="f">{{ __('ui.common.fields.phone') }}</label><input type="text" name="phone"></div>
    </div>
    <div class="frow3">
      <div><label class="f">Role</label><select name="role">@foreach(\App\Models\User::ROLES as $r)<option value="{{ $r }}" {{ $r === 'user' ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$r)) }}</option>@endforeach</select></div>
      <div><label class="f">{{ __('ui.common.fields.branch') }}</label><input type="text" name="branch" placeholder="{{ __('ui.admin.users.memphis_world_hub') }}"></div>
      <div><label class="f">{{ __('ui.common.fields.supervisor') }}</label><select name="supervisor_id"><option value="">— {{ __('ui.common.fields.none') }}</option>@foreach($supervisors as $sv)<option value="{{ $sv->id }}">{{ $sv->name }}</option>@endforeach</select></div>
    </div>
    <label class="f">Password (blank = auto-generated, tell the user)</label><input type="text" name="password">
    <button class="btn orange" style="margin-top:14px" type="submit">{{ __('ui.common.actions.create_account_2') }}</button>
  </form>
</details>

<form class="filters" method="GET" action="{{ route('admin.users.index') }}">
  <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ __('ui.admin.users.search_name_or_email') }}">
  <select name="role"><option value="">{{ __('ui.admin.users.all_roles') }}</option>@foreach(\App\Models\User::ROLES as $r)<option value="{{ $r }}" {{ request('role') === $r ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$r)) }}</option>@endforeach</select>
  <button class="btn sm" type="submit">{{ __('ui.common.actions.filter') }}</button>
</form>

<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
  <tr><th>Name</th><th>Email</th><th>Role</th><th>{{ __('ui.common.fields.branch') }}</th><th>{{ __('ui.common.nav.shipments') }}</th><th>Status</th><th>{{ __('ui.common.fields.actions') }}</th></tr>
  @forelse($users as $u)
  <tr>
    <td><b>{{ $u->name }}</b></td><td>{{ $u->email }}<br><span class="small">{{ $u->phone }}</span></td>
    <td><span class="badge">{{ ucwords(str_replace('_',' ',$u->role)) }}</span></td>
    <td>{{ $u->branch ?: '—' }}</td>
    <td>{{ $u->isOfficer() || $u->isAdmin() ? $u->assigned_shipments_count . ' assigned' : $u->shipments_count . ' own' }}</td>
    <td>@if($u->is_active)<span class="badge green">{{ __('ui.common.status.active') }}</span>@else<span class="badge red">{{ __('ui.common.status.suspended') }}</span>@endif</td>
    <td>
      <details class="editbox"><summary>Edit</summary>
        <form method="POST" action="{{ route('admin.users.update', $u) }}">
          @csrf @method('PUT')
          <label class="f">Name</label><input type="text" name="name" value="{{ $u->name }}" required>
          <label class="f">{{ __('ui.common.fields.phone') }}</label><input type="text" name="phone" value="{{ $u->phone }}">
          <label class="f">Role</label><select name="role">@foreach(\App\Models\User::ROLES as $r)<option value="{{ $r }}" {{ $u->role === $r ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$r)) }}</option>@endforeach</select>
          <label class="f">{{ __('ui.common.fields.branch') }}</label><input type="text" name="branch" value="{{ $u->branch }}">
          <label class="f">{{ __('ui.common.fields.supervisor') }}</label><select name="supervisor_id"><option value="">— {{ __('ui.common.fields.none') }}</option>@foreach($supervisors as $sv)<option value="{{ $sv->id }}" {{ $u->supervisor_id == $sv->id ? 'selected' : '' }}>{{ $sv->name }}</option>@endforeach</select>
          <button class="btn sm" style="margin-top:10px" type="submit">{{ __('ui.common.actions.save') }}</button>
        </form>
      </details>
      <div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap">
        <a class="btn sm light" href="{{ route('admin.users.show', $u) }}">{{ __('ui.common.actions.view') }}</a>
        <form method="POST" action="{{ route('admin.users.toggle', $u) }}">@csrf<button class="btn sm light" type="submit">{{ $u->is_active ? __('ui.common.actions.suspend') : __('ui.common.actions.activate') }}</button></form>
        <form method="POST" action="{{ route('admin.users.reset-password', $u) }}" data-confirm="Reset password for {{ $u->email }}?">@csrf<button class="btn sm light" type="submit">{{ __('ui.common.actions.reset_password_2') }}</button></form>
        <form method="POST" action="{{ route('admin.users.force-logout', $u) }}" data-confirm="Revoke all sessions for {{ $u->email }}?">@csrf<button class="btn sm light" type="submit">{{ __('ui.common.actions.force_logout') }}</button></form>
        @if($u->id !== auth()->id() && $u->is_active)
        <form method="POST" action="{{ route('admin.users.impersonate', $u) }}" data-confirm="View the portal as {{ $u->email }}?">@csrf<button class="btn sm light" type="submit">{{ __('ui.common.actions.impersonate') }}</button></form>
        @endif
      </div>
    </td>
  </tr>
  @empty<tr><td colspan="7">{{ __('ui.admin.users.no_users_found') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $users->links() }}</div>
@endsection
