@extends('layouts.public')
@section('title', __('ui.public.locations.find_a_fedex_location_fedex'))
@section('description', 'Find FedEx drop-off points, staffed locations, and shipping hubs near you. Search by ZIP, city or state.')
@section('hero')
<div class="public-hero">
  <h1>{{ __('ui.public.locations.find_a_fedex_location') }}</h1>
  <p>{{ __('ui.public.locations.drop_off_packages_print_documents_and_get_expe') }}</p>
  <form method="GET" action="/portal/locations" role="search">
    <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('ui.public.locations.zip_city_or_state') }}" aria-label="{{ __('ui.public.locations.zip_city_or_state') }}">
    <button class="btn orange" type="submit">{{ __('ui.public.dropoff.find_locations') }}</button>
  </form>
</div>
@endsection
@section('content')
<div class="page-head" style="margin-top:0">
  <div>
    <h2 style="margin:0 0 4px">{{ __('ui.public.locations.locations_near_you') }}</h2>
    <p class="small" style="margin:0">{{ $totalActive }} active location(s)@if($q !== '') matching “{{ $q }}”@endif · hours and services from our live directory.</p>
  </div>
  @auth
    @if(auth()->user()->isAdmin())
      <div class="actions"><a class="btn light sm" href="{{ route('admin.locations.index') }}">{{ __('ui.public.locations.manage_locations') }}</a></div>
    @endif
  @endauth
</div>

@if($types->count())
<div class="filters" role="group" aria-label="{{ __('ui.public.locations.filter_by_location_type') }}">
  <a class="btn sm {{ $q === '' ? '' : 'light' }}" href="/portal/locations">{{ __('ui.public.locations.all_types') }}</a>
  @foreach($types as $type)
    <a class="btn sm light" href="/portal/locations?q={{ $type }}">{{ ucfirst($type) }}</a>
  @endforeach
</div>
@endif

<div class="loc-grid">
  @forelse($locations as $l)
  <article class="loc-card">
    <div class="card-title" style="margin-bottom:8px">
      <h3>{{ $l->name }}</h3>
      <span class="badge">{{ ucfirst($l->type) }}</span>
    </div>
    <p style="margin:0 0 8px">{{ $l->address }}<br>{{ $l->city }}, {{ $l->state }} {{ $l->postal_code }} {{ $l->country }}</p>
    @if($l->hours)<p class="small" style="margin:0 0 4px"><b>{{ __('ui.public.locations.hours') }}</b> {{ $l->hours }}</p>@endif
    @if($l->phone)<p class="small" style="margin:0 0 4px"><b>{{ __('ui.public.locations.phone') }}</b> {{ $l->phone }}</p>@endif
    @if($l->code)<p class="small" style="margin:0 0 10px">{{ __('ui.public.locations.facility_code') }} {{ $l->code }}</p>@endif
    <div class="btn-group">
      <a class="btn sm" target="_blank" rel="noopener"
         href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode(trim($l->address.' '.$l->city.' '.$l->state.' '.$l->postal_code)) }}">{{ __('ui.public.locations.get_directions') }}</a>
      @auth
        @if(auth()->user()->isAdmin())
          <a class="btn sm light" href="{{ route('admin.locations.edit', $l) }}">Edit</a>
        @endif
      @endauth
    </div>
  </article>
  @empty
  <div class="card empty-state" style="grid-column:1/-1">
    <h3>No locations match “{{ $q }}”</h3>
    <p>{{ __('ui.public.locations.try_a_zip_code_city_or_state_for_example_memph') }}</p>
    <a class="btn" href="/portal/locations">{{ __('ui.public.locations.show_all_locations') }}</a>
  </div>
  @endforelse
</div>

<div class="pager">{{ $locations->links() }}</div>
@endsection
