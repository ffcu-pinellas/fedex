@extends('layouts.public')
@section('title', 'Search | FedEx')
@section('hero')
<div class="public-hero">
  <h1>Search FedEx</h1>
  <form method="GET" action="/portal/search">
    <input type="search" name="q" value="{{ $q }}" placeholder="Search" aria-label="Search">
    <button class="btn orange" type="submit">Search</button>
  </form>
</div>
@endsection
@section('content')
@if($q === '')
  <div class="card"><p>Enter a keyword to search FedEx pages and locations.</p></div>
@else
  <h2 style="color:var(--purple-dark)">Results for “{{ $q }}”</h2>
  @if($locations->count())
  <div class="card">
    <h3 style="margin-top:0;color:var(--purple-dark)">Locations</h3>
    @foreach($locations as $l)
    <p style="margin:0 0 10px"><a href="/portal/locations?q={{ urlencode($q) }}"><b>{{ $l->name }}</b></a> — {{ $l->address_line1 }}, {{ $l->city }}, {{ $l->state }} {{ $l->postal_code }}</p>
    @endforeach
  </div>
  @endif
  <div class="card">
    <h3 style="margin-top:0;color:var(--purple-dark)">FedEx pages</h3>
    @forelse($pages as $p)
    <p style="margin:0 0 10px"><a href="{{ $p['url'] }}">{{ $p['title'] !== '' ? $p['title'] : $p['url'] }}</a><br><span class="small">{{ $p['url'] }}</span></p>
    @empty
    <p>No pages matched “{{ $q }}”. Try fewer words, or use <a href="/portal/track">Tracking</a>, <a href="/portal/locations">Locations</a> or <a href="/portal/support">Support</a>.</p>
    @endforelse
  </div>
@endif
@endsection
