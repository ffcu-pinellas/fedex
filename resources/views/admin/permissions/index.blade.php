@extends('layouts.portal')
@section('title', __('ui.common.nav.permissions'))
@section('content')
<h1 class="page">{{ __('ui.admin.permissions.role_permissions_rbac') }}</h1>
<p class="subtitle">Super Administrators always have full access. Grant/revoke capability groups per role below — changes apply immediately. Area access is still gated by role (customer / officer / admin portals); permissions refine actions inside.</p>

@foreach($matrices as $role => $groups)
<div class="card">
    <h2 style="margin-top:0;text-transform:capitalize">{{ $role }}</h2>
    <form method="POST" action="{{ route('admin.permissions.update') }}">
        @csrf
        <input type="hidden" name="role" value="{{ $role }}">
        @foreach($groups as $group => $perms)
        <h3 style="color:var(--purple-dark)">{{ $group }}</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:6px 18px">
            @foreach($perms as $name => $info)
            <label><input type="checkbox" name="permissions[]" value="{{ $name }}" {{ $info['granted'] ? 'checked' : '' }}> {{ $info['label'] }} <span class="small">({{ $name }})</span></label>
            @endforeach
        </div>
        @endforeach
        <button class="btn orange sm" style="margin-top:14px">Save {{ $role }} permissions</button>
    </form>
</div>
@endforeach
@endsection
