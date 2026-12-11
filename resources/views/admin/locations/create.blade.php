@extends('layouts.portal')
@section('title', $location ? 'Edit Location' : 'Add Location')
@section('content')
<h1 class="page">{{ $location ? 'Edit Location' : 'Add Location' }}</h1>
<form method="POST" action="{{ $location ? route('admin.locations.update', $location) : route('admin.locations.store') }}">
  @csrf
  @if($location) @method('PUT') @endif
  @php $v = fn($f) => old($f, $location?->{$f} ?? ''); @endphp
  <div class="frow3">
    <div><label class="f">Code *</label><input type="text" name="code" value="{{ $v('code') }}" required placeholder="MEM"></div>
    <div><label class="f">Name *</label><input type="text" name="name" value="{{ $v('name') }}" required></div>
    <div><label class="f">Type</label><select name="type">@foreach(\App\Models\Location::TYPES as $t)<option value="{{ $t }}" {{ $v('type') === $t ? 'selected' : '' }}>{{ ucfirst($t) }}</option>@endforeach</select></div>
  </div>
  <label class="f">Address</label><input type="text" name="address" value="{{ $v('address') }}">
  <div class="frow3">
    <div><label class="f">City *</label><input type="text" name="city" value="{{ $v('city') }}" required></div>
    <div><label class="f">State</label><input type="text" name="state" value="{{ $v('state') }}"></div>
    <div><label class="f">Postal</label><input type="text" name="postal_code" value="{{ $v('postal_code') }}"></div>
  </div>
  <div class="frow3">
    <div><label class="f">Country</label><input type="text" name="country" value="{{ $v('country') ?: 'US' }}" maxlength="2"></div>
    <div><label class="f">Phone</label><input type="text" name="phone" value="{{ $v('phone') }}"></div>
    <div><label class="f">Email</label><input type="email" name="email" value="{{ $v('email') }}"></div>
  </div>
  <div class="frow">
    <div><label class="f">Latitude</label><input type="number" step="any" name="latitude" value="{{ $v('latitude') }}"></div>
    <div><label class="f">Longitude</label><input type="number" step="any" name="longitude" value="{{ $v('longitude') }}"></div>
  </div>
  <label class="f">Hours</label><textarea name="hours" rows="2">{{ $v('hours') }}</textarea>
  <label style="display:block;margin:14px 0"><input type="checkbox" name="is_active" value="1" {{ $location && !$location->is_active ? '' : 'checked' }}> Active</label>
  <button class="btn orange" type="submit">Save Location</button>
  <a class="btn light" href="{{ route('admin.locations.index') }}">Cancel</a>
</form>
@endsection
