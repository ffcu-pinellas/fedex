@extends('layouts.portal')
@section('title', __('ui.admin.tracking.validate_tracking_number'))
@section('content')
<h1 class="page">{{ __('ui.admin.tracking.validate_tracking_number') }}</h1>
<p class="subtitle">{{ __('ui.admin.tracking.checks_format_check_digit_then_looks_the_numbe') }}</p>

<div class="card">
  <form method="POST" action="{{ route('admin.tracking.validate.check') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
    @csrf
    <div style="flex:1;min-width:260px"><label class="f">{{ __('ui.common.fields.tracking_number_2') }}</label><input type="text" name="number" value="{{ $result['number'] ?? old('number') }}" required placeholder="12 / 15 / 20 / 22 / 34 digits or DT…"></div>
    <button class="btn orange" type="submit">{{ __('ui.common.actions.validate') }}</button>
  </form>

  @if(isset($result))
  <div style="margin-top:20px">
    <p><b>{{ $result['number'] }}</b>
      @if($result['valid'])<span class="badge green">{{ __('ui.admin.tracking.valid_check_digit') }}</span>@else<span class="badge red">{{ __('ui.common.status.invalid') }}</span>@endif
      @if($result['format'])<span class="badge">{{ $result['format'] }} format</span>@endif
    </p>
    <p class="small">{{ $result['reason'] }}</p>
    @if($result['valid'])
      @if($result['record'])
        @php $r = $result['record']; @endphp
        <div class="table-scroll">
<table class="tbl">
          <tr><th>{{ __('ui.admin.tracking.system_status') }}</th><td><b>{{ ucfirst($r->status) }}</b>@if($r->invalid_reason) — {{ $r->invalid_reason }} ({{ $r->invalidated_at?->format('M j, Y g:i A') }})@endif</td></tr>
          <tr><th>{{ __('ui.common.shared.shipment') }}</th><td>@if($r->shipment)<a href="{{ route('admin.shipments.show', $r->shipment) }}">{{ $r->shipment->tracking_number }}</a> — {{ $r->shipment->statusLabel() }} ({{ $r->shipment->routeSummary() }})@else Not assigned to a shipment yet.@endif</td></tr>
          <tr><th>{{ __('ui.admin.tracking.generated_by') }}</th><td>{{ $r->generator->name ?? '—' }} · {{ $r->created_at->format('M j, Y') }}</td></tr>
          <tr><th>{{ __('ui.admin.tracking.public_tracking') }}</th><td><a href="/portal/track?number={{ urlencode($r->number) }}">{{ __('ui.admin.tracking.open_customer_tracking_page') }}</a></td></tr>
        </table>
</div>
      @else
        <div class="flash-err">{{ __('ui.admin.tracking.check_digit_is_genuine_but_this_number_was') }} <b>{{ __('ui.admin.tracking.not_generated_by_our_system') }}</b> {{ __('ui.admin.tracking.not_in_database') }}</div>
      @endif
    @endif
  </div>
  @endif
</div>
@endsection
