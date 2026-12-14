@extends('layouts.public')
@section('title', __('ui.public.search.search_fedex_2'))
@section('hero')
<div class="public-hero">
  <h1>{{ __('ui.public.search.search_fedex') }}</h1>
  <form method="GET" action="/portal/search">
    <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('ui.common.actions.search') }}" aria-label="{{ __('ui.common.actions.search') }}">
    <button class="btn orange" type="submit">{{ __('ui.common.actions.search') }}</button>
  </form>
</div>
@endsection
@section('content')
@if($q === '')
  <div class="card"><p>{{ __('ui.public.search.enter_a_keyword_to_search_fedex_pages_and_loca') }}</p></div>
@else
  <h2 style="color:var(--purple-dark)">Results for “{{ $q }}”</h2>
  @if($locations->count())
  <div class="card">
    <h3 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.common.nav.locations') }}</h3>
    @foreach($locations as $l)
    <p style="margin:0 0 10px"><a href="/portal/locations?q={{ urlencode($q) }}"><b>{{ $l->name }}</b></a> — {{ $l->address_line1 }}, {{ $l->city }}, {{ $l->state }} {{ $l->postal_code }}</p>
    @endforeach
  </div>
  @endif
  <div class="card">
    <h3 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.public.search.fedex_pages') }}</h3>
    @forelse($pages as $p)
    <p style="margin:0 0 10px"><a href="{{ $p['url'] }}">{{ $p['title'] !== '' ? $p['title'] : $p['url'] }}</a><br><span class="small">{{ $p['url'] }}</span></p>
    @empty
    <p>No pages matched “{{ $q }}”. Try fewer words, or use <a href="/portal/track">{{ __('ui.common.fields.tracking') }}</a>, <a href="/portal/locations">{{ __('ui.common.nav.locations') }}</a> or <a href="/portal/support">{{ __('ui.common.nav.support') }}</a>.</p>
    @endforelse
  </div>
@endif
@endsection
