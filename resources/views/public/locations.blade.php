@extends('layouts.public')
@section('title', 'Locations | FedEx')
@section('hero')
<div class="public-hero">
  <h1>Find a Location</h1>
  <form method="GET" action="/portal/locations">
    <input type="text" name="q" value="{{ $q }}" placeholder="ZIP or City, State" aria-label="ZIP or City, State">
    <button class="btn orange" type="submit">Find Location</button>
  </form>
</div>
@endsection
@section('content')
<p class="small">Showing {{ $locations->total() }} location(s){{ $q ? ' for "' . e($q) . '"' : '' }} — hours and services from our live directory.</p>
<div class="loc-grid">
  @forelse($locations as $l)
  <div class="loc-card">
    <h3>{{ $l->name }} <span class="badge">{{ ucfirst($l->type) }}</span></h3>
    <p>{{ $l->address }}<br>{{ $l->city }}, {{ $l->state }} {{ $l->postal_code }} {{ $l->country }}</p>
    @if($l->phone)<p class="small">☎ {{ $l->phone }}</p>@endif
    @if($l->hours)<p class="small">{{ $l->hours }}</p>@endif
    @if($l->code)<p class="small">Facility code: {{ $l->code }}</p>@endif
  </div>
  @empty
  <div class="card"><p>No locations match “{{ e($q) }}”. Try a city name like Memphis, Chicago or Dallas.</p></div>
  @endforelse
</div>
<div class="pager">{{ $locations->links() }}</div>
@endsection
