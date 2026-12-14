@extends('layouts.portal')
@section('title', __('ui.common.nav.locations'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.locations') }}</h1>
<p class="subtitle">{{ __('ui.admin.locations.hubs_stations_and_drop_off_points_used_for_sca') }}</p>
<div style="margin-bottom:16px"><a class="btn orange" href="{{ route('admin.locations.create') }}">{{ __('ui.common.actions.add_location') }}</a></div>
<form class="filters" method="GET" action="{{ route('admin.locations.index') }}">
  <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ __('ui.admin.locations.search_name_city_code') }}">
  <button class="btn sm" type="submit">{{ __('ui.common.actions.search') }}</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
  <tr><th>Code</th><th>Name</th><th>Type</th><th>{{ __('ui.common.fields.address') }}</th><th>{{ __('ui.common.fields.phone') }}</th><th>Status</th><th></th></tr>
  @forelse($locations as $l)
  <tr><td><b>{{ $l->code }}</b></td><td>{{ $l->name }}</td><td><span class="badge">{{ ucfirst($l->type) }}</span></td>
  <td>{{ $l->address }}<br><span class="small">{{ $l->city }}, {{ $l->state }} {{ $l->postal_code }} {{ $l->country }}</span></td>
  <td>{{ $l->phone }}</td><td>{{ $l->is_active ? __('ui.common.status.active') : __('ui.common.status.inactive') }}</td>
  <td style="white-space:nowrap"><a class="btn sm light" href="{{ route('admin.locations.edit', $l) }}">Edit</a>
  <form method="POST" action="{{ route('admin.locations.destroy', $l) }}" style="display:inline" onsubmit="return confirm('{{ __('ui.admin.locations.deactivate_this_location') }}')">@csrf @method('DELETE')<button class="btn sm danger" type="submit">{{ __('ui.common.actions.deactivate') }}</button></form></td></tr>
  @empty<tr><td colspan="7">{{ __('ui.admin.locations.no_locations_yet') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $locations->links() }}</div>
@endsection
