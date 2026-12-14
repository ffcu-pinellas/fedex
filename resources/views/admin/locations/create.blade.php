@extends('layouts.portal')
@section('title', $location ? 'Edit Location' : 'Add Location')
@section('content')
<h1 class="page">{{ $location ? __('ui.admin.locations.edit_location') : __('ui.common.actions.add_location') }}</h1>
<form method="POST" action="{{ $location ? route('admin.locations.update', $location) : route('admin.locations.store') }}">
  @csrf
  @if($location) @method('PUT') @endif
  @php $v = fn($f) => old($f, $location?->{$f} ?? ''); @endphp
  <div class="frow3">
    <div><label class="f">{{ __('ui.common.fields.code') }}</label><input type="text" name="code" value="{{ $v('code') }}" required placeholder="{{ __('ui.admin.locations.mem') }}"></div>
    <div><label class="f">{{ __('ui.common.fields.name') }}</label><input type="text" name="name" value="{{ $v('name') }}" required></div>
    <div><label class="f">Type</label><select name="type">@foreach(\App\Models\Location::TYPES as $t)<option value="{{ $t }}" {{ $v('type') === $t ? 'selected' : '' }}>{{ ucfirst($t) }}</option>@endforeach</select></div>
  </div>
  <label class="f">{{ __('ui.common.fields.address') }}</label><input type="text" name="address" value="{{ $v('address') }}">
  <div class="frow3">
    <div><label class="f">{{ __('ui.common.fields.city') }}</label><input type="text" name="city" value="{{ $v('city') }}" required></div>
    <div><label class="f">{{ __('ui.common.fields.state') }}</label><input type="text" name="state" value="{{ $v('state') }}"></div>
    <div><label class="f">{{ __('ui.common.fields.postal') }}</label><input type="text" name="postal_code" value="{{ $v('postal_code') }}"></div>
  </div>
  <div class="frow3">
    <div><label class="f">{{ __('ui.common.fields.country') }}</label><input type="text" name="country" value="{{ $v('country') ?: 'US' }}" maxlength="2"></div>
    <div><label class="f">{{ __('ui.common.fields.phone') }}</label><input type="text" name="phone" value="{{ $v('phone') }}"></div>
    <div><label class="f">Email</label><input type="email" name="email" value="{{ $v('email') }}"></div>
  </div>
  <div class="frow">
    <div><label class="f">{{ __('ui.admin.locations.latitude') }}</label><input type="number" step="any" name="latitude" value="{{ $v('latitude') }}"></div>
    <div><label class="f">{{ __('ui.admin.locations.longitude') }}</label><input type="number" step="any" name="longitude" value="{{ $v('longitude') }}"></div>
  </div>
  <label class="f">{{ __('ui.admin.locations.hours') }}</label><textarea name="hours" rows="2">{{ $v('hours') }}</textarea>
  <label style="display:block;margin:14px 0"><input type="checkbox" name="is_active" value="1" {{ $location && !$location->is_active ? '' : 'checked' }}> {{ __('ui.common.status.active') }}</label>
  <button class="btn orange" type="submit">{{ __('ui.admin.locations.save_location') }}</button>
  <a class="btn light" href="{{ route('admin.locations.index') }}">{{ __('ui.common.actions.cancel') }}</a>
</form>
@endsection
