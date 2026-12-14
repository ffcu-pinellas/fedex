@extends('layouts.portal')
@section('title', __('ui.admin.tracking.generate_tracking_numbers'))
@section('content')
<h1 class="page">{{ __('ui.admin.tracking.generate_tracking_numbers') }}</h1>
<p class="subtitle">{{ __('ui.admin.tracking.generate_numbers_in_bulk_or_add_a_single_custo') }}</p>

<div class="card">
  <h2 style="margin-top:0">{{ __('ui.admin.tracking.bulk_generation') }}</h2>
  <form method="POST" action="{{ route('admin.tracking.store') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">{{ __('ui.admin.tracking.format') }}</label>
        <select name="format" required>
          @foreach($formats as $code => $meta)<option value="{{ $code }}">{{ $meta['label'] }}</option>@endforeach
        </select></div>
      <div><label class="f">{{ __('ui.admin.tracking.count_1_500') }}</label><input type="number" name="count" value="10" min="1" max="500" required></div>
      <div><label class="f">{{ __('ui.common.fields.service_optional') }}</label>
        <select name="service_code"><option value="">— {{ __('ui.common.fields.none') }}</option>
        @foreach($services as $s)<option value="{{ $s->code }}">{{ $s->code }} — {{ $s->name }}</option>@endforeach
        </select></div>
      <div><label class="f">{{ __('ui.common.fields.initial_status') }}</label>
        <select name="status">
          <option value="available" selected>available</option>
          <option value="assigned">assigned</option>
          <option value="used">used</option>
        </select></div>
    </div>
    <button class="btn orange" style="margin-top:18px" type="submit">{{ __('ui.common.actions.generate') }}</button>
  </form>
</div>

<div class="card">
  <h2 style="margin-top:0">{{ __('ui.admin.tracking.add_a_single_custom_tracking_number') }}</h2>
  <form method="POST" action="{{ route('admin.tracking.manual') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.tracking_number_3') }}</label><input type="text" name="number" required placeholder="{{ __('ui.admin.tracking.e_g_123456789012') }}"></div>
      <div><label class="f">{{ __('ui.admin.tracking.service_code_optional') }}</label><input type="text" name="service_code" placeholder="{{ __('ui.admin.tracking.po_gd') }}"></div>
      <div><label class="f">{{ __('ui.common.fields.status') }}</label>
        <select name="status" required>
          @foreach($statuses as $st)<option value="{{ $st }}" {{ $st === 'available' ? 'selected' : '' }}>{{ $st }}</option>@endforeach
        </select></div>
    </div>
    <p class="small">{{ __('ui.admin.tracking.enter_any_custom_number_in_a_valid_fedex_forma') }}</p>
    <button class="btn" type="submit">{{ __('ui.admin.tracking.add_number') }}</button>
  </form>
</div>
@endsection
