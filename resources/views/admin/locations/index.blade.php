@extends('layouts.portal')
@section('title', 'Locations')
@section('content')
<h1 class="page">Locations</h1>
<p class="subtitle">Hubs, stations and drop-off points used for scans and the public locator.</p>
<div style="margin-bottom:16px"><a class="btn orange" href="{{ route('admin.locations.create') }}">Add Location</a></div>
<form class="filters" method="GET" action="{{ route('admin.locations.index') }}">
  <input type="text" name="q" value="{{ request('q') }}" placeholder="Search name, city, code…">
  <button class="btn sm" type="submit">Search</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
  <tr><th>Code</th><th>Name</th><th>Type</th><th>Address</th><th>Phone</th><th>Status</th><th></th></tr>
  @forelse($locations as $l)
  <tr><td><b>{{ $l->code }}</b></td><td>{{ $l->name }}</td><td><span class="badge">{{ ucfirst($l->type) }}</span></td>
  <td>{{ $l->address }}<br><span class="small">{{ $l->city }}, {{ $l->state }} {{ $l->postal_code }} {{ $l->country }}</span></td>
  <td>{{ $l->phone }}</td><td>{{ $l->is_active ? 'Active' : 'Inactive' }}</td>
  <td style="white-space:nowrap"><a class="btn sm light" href="{{ route('admin.locations.edit', $l) }}">Edit</a>
  <form method="POST" action="{{ route('admin.locations.destroy', $l) }}" style="display:inline" onsubmit="return confirm('Deactivate this location?')">@csrf @method('DELETE')<button class="btn sm danger" type="submit">Deactivate</button></form></td></tr>
  @empty<tr><td colspan="7">No locations yet.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $locations->links() }}</div>
@endsection
