@extends('layouts.portal')
@section('title', 'Users & Staff')
@section('content')
<h1 class="page">Users &amp; Staff</h1>
<p class="subtitle">Customers, officers and admins. Officers only see their assigned shipments.</p>

<details class="editbox">
  <summary>+ Create account (customer / officer / admin)</summary>
  <form method="POST" action="{{ route('admin.users.store') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">Name *</label><input type="text" name="name" required></div>
      <div><label class="f">Email *</label><input type="email" name="email" required></div>
      <div><label class="f">Phone</label><input type="text" name="phone"></div>
    </div>
    <div class="frow3">
      <div><label class="f">Role</label><select name="role">@foreach(\App\Models\User::ROLES as $r)<option value="{{ $r }}" {{ $r === 'user' ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$r)) }}</option>@endforeach</select></div>
      <div><label class="f">Branch</label><input type="text" name="branch" placeholder="Memphis World Hub"></div>
      <div><label class="f">Supervisor</label><select name="supervisor_id"><option value="">— None —</option>@foreach($supervisors as $sv)<option value="{{ $sv->id }}">{{ $sv->name }}</option>@endforeach</select></div>
    </div>
    <label class="f">Password (blank = auto-generated, tell the user)</label><input type="text" name="password">
    <button class="btn orange" style="margin-top:14px" type="submit">Create Account</button>
  </form>
</details>

<form class="filters" method="GET" action="{{ route('admin.users.index') }}">
  <input type="text" name="q" value="{{ request('q') }}" placeholder="Search name or email…">
  <select name="role"><option value="">All roles</option>@foreach(\App\Models\User::ROLES as $r)<option value="{{ $r }}" {{ request('role') === $r ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$r)) }}</option>@endforeach</select>
  <button class="btn sm" type="submit">Filter</button>
</form>

<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
  <tr><th>Name</th><th>Email</th><th>Role</th><th>Branch</th><th>Shipments</th><th>Status</th><th>Actions</th></tr>
  @forelse($users as $u)
  <tr>
    <td><b>{{ $u->name }}</b></td><td>{{ $u->email }}<br><span class="small">{{ $u->phone }}</span></td>
    <td><span class="badge">{{ ucwords(str_replace('_',' ',$u->role)) }}</span></td>
    <td>{{ $u->branch ?: '—' }}</td>
    <td>{{ $u->isOfficer() || $u->isAdmin() ? $u->assigned_shipments_count . ' assigned' : $u->shipments_count . ' own' }}</td>
    <td>{{ $u->is_active ? '<span class="badge green">Active</span>' : '<span class="badge red">Suspended</span>' }}</td>
    <td>
      <details class="editbox"><summary>Edit</summary>
        <form method="POST" action="{{ route('admin.users.update', $u) }}">
          @csrf @method('PUT')
          <label class="f">Name</label><input type="text" name="name" value="{{ $u->name }}" required>
          <label class="f">Phone</label><input type="text" name="phone" value="{{ $u->phone }}">
          <label class="f">Role</label><select name="role">@foreach(\App\Models\User::ROLES as $r)<option value="{{ $r }}" {{ $u->role === $r ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$r)) }}</option>@endforeach</select>
          <label class="f">Branch</label><input type="text" name="branch" value="{{ $u->branch }}">
          <label class="f">Supervisor</label><select name="supervisor_id"><option value="">— None —</option>@foreach($supervisors as $sv)<option value="{{ $sv->id }}" {{ $u->supervisor_id == $sv->id ? 'selected' : '' }}>{{ $sv->name }}</option>@endforeach</select>
          <button class="btn sm" style="margin-top:10px" type="submit">Save</button>
        </form>
      </details>
      <div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap">
        <a class="btn sm light" href="{{ route('admin.users.show', $u) }}">View</a>
        <form method="POST" action="{{ route('admin.users.toggle', $u) }}">@csrf<button class="btn sm light" type="submit">{{ $u->is_active ? 'Suspend' : 'Activate' }}</button></form>
        <form method="POST" action="{{ route('admin.users.reset-password', $u) }}" onsubmit="return confirm('Reset password for {{ $u->email }}?')">@csrf<button class="btn sm light" type="submit">Reset password</button></form>
        <form method="POST" action="{{ route('admin.users.force-logout', $u) }}" onsubmit="return confirm('Revoke all sessions for {{ $u->email }}?')">@csrf<button class="btn sm light" type="submit">Force logout</button></form>
        @if($u->id !== auth()->id() && $u->is_active)
        <form method="POST" action="{{ route('admin.users.impersonate', $u) }}" onsubmit="return confirm('View the portal as {{ $u->email }}?')">@csrf<button class="btn sm light" type="submit">Impersonate</button></form>
        @endif
      </div>
    </td>
  </tr>
  @empty<tr><td colspan="7">No users found.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $users->links() }}</div>
@endsection
