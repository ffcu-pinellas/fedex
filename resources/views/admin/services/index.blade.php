@extends('layouts.portal')
@section('title', __('ui.admin.services.services_rates'))
@section('content')
<h1 class="page">{{ __('ui.admin.services.services_rates') }}</h1>
<p class="subtitle">{{ __('ui.admin.services.service_catalogue_drives_rate_ship_quotes_and') }}</p>

<div class="card">
  <h2 style="margin-top:0">{{ __('ui.common.actions.add_service_2') }}</h2>
  <form method="POST" action="{{ route('admin.services.store') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">Code</label><input type="text" name="code" required placeholder="{{ __('ui.admin.services.po') }}"></div>
      <div><label class="f">Name</label><input type="text" name="name" required></div>
      <div><label class="f">{{ __('ui.common.fields.est_days') }}</label><input type="number" name="estimated_days" value="2" min="1" required></div>
    </div>
    <div class="frow3">
      <div><label class="f">Base rate ($)</label><input type="number" step="0.01" name="base_rate" value="0" required></div>
      <div><label class="f">Per kg ($)</label><input type="number" step="0.01" name="per_kg_rate" value="0" required></div>
      <div><label class="f">{{ __('ui.common.fields.tracking_format') }}</label><select name="tracking_format">@foreach(['12','15','20','22','34','DT'] as $f)<option>{{ $f }}</option>@endforeach</select></div>
    </div>
    <label class="f">{{ __('ui.common.fields.description') }}</label><textarea name="description" rows="2"></textarea>
    <label style="display:block;margin:12px 0"><input type="checkbox" name="is_active" value="1" checked> {{ __('ui.common.status.active') }}</label>
    <button class="btn orange" type="submit">{{ __('ui.common.actions.add_service') }}</button>
  </form>
</div>

@foreach($services as $s)
<details class="editbox">
  <summary>{{ $s->code }} — {{ $s->name }} · ${{ number_format($s->base_rate,2) }} + ${{ number_format($s->per_kg_rate,2) }}/kg · {{ $s->estimated_days }}d · {{ $s->tracking_format }}-digit {{ $s->is_active ? '' : '(inactive)' }}</summary>
  <form method="POST" action="{{ route('admin.services.update', $s) }}">
    @csrf @method('PUT')
    <div class="frow3">
      <div><label class="f">Code</label><input type="text" name="code" value="{{ $s->code }}" required></div>
      <div><label class="f">Name</label><input type="text" name="name" value="{{ $s->name }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.est_days') }}</label><input type="number" name="estimated_days" value="{{ $s->estimated_days }}" min="1" required></div>
    </div>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.base_rate') }}</label><input type="number" step="0.01" name="base_rate" value="{{ $s->base_rate }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.per_kg') }}</label><input type="number" step="0.01" name="per_kg_rate" value="{{ $s->per_kg_rate }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.tracking_format') }}</label><select name="tracking_format">@foreach(['12','15','20','22','34','DT'] as $f)<option {{ $s->tracking_format === $f ? 'selected' : '' }}>{{ $f }}</option>@endforeach</select></div>
    </div>
    <label class="f">{{ __('ui.common.fields.description') }}</label><textarea name="description" rows="2">{{ $s->description }}</textarea>
    <label style="display:block;margin:12px 0"><input type="checkbox" name="is_active" value="1" {{ $s->is_active ? 'checked' : '' }}> {{ __('ui.common.status.active') }}</label>
    <button class="btn sm" type="submit">{{ __('ui.common.actions.save') }}</button>
  </form>
  <form method="POST" action="{{ route('admin.services.destroy', $s) }}" style="margin-top:8px" onsubmit="return confirm('{{ __('ui.admin.services.deactivate_this_service') }}')">@csrf @method('DELETE')<button class="btn sm danger" type="submit">{{ __('ui.common.actions.deactivate') }}</button></form>
</details>
@endforeach
@endsection
