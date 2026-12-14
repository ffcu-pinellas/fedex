@extends('layouts.portal')
@section('title', __('ui.admin.tracking.tracking_numbers'))
@section('content')
<h1 class="page">{{ __('ui.admin.tracking.tracking_number_centre') }}</h1>
<p class="subtitle">{{ __('ui.admin.tracking.generate_validate_and_invalidate_tracking_numb') }}</p>

<div style="margin-bottom:16px;display:flex;gap:10px;flex-wrap:wrap">
  <a class="btn orange" href="{{ route('admin.tracking.create') }}">{{ __('ui.admin.tracking.generate_numbers') }}</a>
  <a class="btn" href="{{ route('admin.tracking.validate') }}">{{ __('ui.admin.tracking.validate_a_number') }}</a>
  <a class="btn light" href="{{ route('admin.tracking.export') }}">{{ __('ui.admin.tracking.export_available_csv') }}</a>
</div>

<div class="grid">
  @foreach(['available' => __('ui.common.status.available'), 'assigned' => __('ui.common.status.assigned'), 'used' => __('ui.common.status.used'), 'invalid' => __('ui.common.status.invalid'), 'void' => __('ui.common.status.void')] as $k => $lbl)
    <div class="kpi {{ in_array($k, ['invalid','void']) ? 'red' : ($k === 'available' ? 'green' : '') }}"><div class="num">{{ $stats[$k] ?? 0 }}</div><div class="lbl">{{ $lbl }}</div></div>
  @endforeach
</div>

<form class="filters" method="GET" action="{{ route('admin.tracking.index') }}">
  <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ __('ui.admin.tracking.search_number') }}">
  <select name="status">
    <option value="">{{ __('ui.common.shared.all_statuses') }}</option>
    @foreach(['available','assigned','used','invalid','void'] as $s)<option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>@endforeach
  </select>
  <select name="format">
    <option value="">{{ __('ui.admin.tracking.all_formats') }}</option>
    @foreach($formats as $code => $meta)<option value="{{ $code }}" {{ request('format') === $code ? 'selected' : '' }}>{{ $meta['label'] }}</option>@endforeach
  </select>
  <button class="btn sm" type="submit">{{ __('ui.common.actions.filter') }}</button>
</form>

<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
  <tr><th>{{ __('ui.common.fields.tracking_number') }}</th><th>{{ __('ui.admin.tracking.format') }}</th><th>Service</th><th>Status</th><th>{{ __('ui.common.shared.shipment') }}</th><th>{{ __('ui.admin.tracking.generated_by') }}</th><th>{{ __('ui.common.fields.actions') }}</th></tr>
  @forelse($records as $r)
  <tr>
    <td><b>{{ $r->number }}</b></td>
    <td>{{ $r->format }}</td>
    <td>{{ $r->service_code ?: '—' }}</td>
    <td>
      @if($r->status === 'invalid')<span class="badge red">{{ __('ui.common.status.invalid') }}</span>
      @elseif($r->status === 'void')<span class="badge grey">{{ __('ui.common.status.void') }}</span>
      @elseif($r->status === 'available')<span class="badge green">{{ __('ui.common.status.available') }}</span>
      @else<span class="badge">{{ ucfirst($r->status) }}</span>@endif
      @if($r->invalid_reason)<div class="small">{{ $r->invalid_reason }} — {{ $r->invalidator->name ?? '' }} {{ $r->invalidated_at?->format('M j, Y') }}</div>@endif
    </td>
    <td>@if($r->shipment)<a href="{{ route('admin.shipments.show', $r->shipment) }}">{{ $r->shipment->tracking_number }}</a> <span class="badge">{{ $r->shipment->statusLabel() }}</span>@if($r->shipment->invalidated_at) <span class="badge red">{{ __('ship_ops.invalidation.invalidated_badge') }}</span>@endif @else—@endif</td>
    <td>{{ $r->generator->name ?? '—' }}</td>
    <td>
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <a class="btn sm light" href="/portal/track?number={{ urlencode($r->number) }}">{{ __('ui.common.actions.track') }}</a>
        @if(!in_array($r->status, ['invalid','void']))
        <form method="POST" action="{{ route('admin.tracking.invalidate', $r) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('ship_ops.invalidation.list_invalidate_confirm')) }})">
          @csrf
          <input type="text" name="reason" placeholder="{{ __('ship_ops.invalidation.list_reason_placeholder') }}" required style="width:170px;display:inline-block">
          <select name="status" style="width:auto;display:inline-block"><option value="invalid">{{ __('ui.admin.tracking.invalidate') }}</option><option value="void">{{ __('ui.common.status.void') }}</option></select>
          <button class="btn sm danger" type="submit">{{ __('ui.admin.tracking.invalidate') }}</button>
        </form>
        @elseif(auth()->user()->isSuperAdmin())
        <form method="POST" action="{{ route('admin.tracking.reactivate', $r) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('ship_ops.invalidation.list_reactivate_confirm')) }})">
          @csrf<button class="btn sm" type="submit">{{ __('ui.common.actions.reactivate') }}</button>
        </form>
        @endif
      </div>
    </td>
  </tr>
  @empty
  <tr><td colspan="7">{{ __('ui.admin.tracking.no_tracking_numbers_match') }} <a href="{{ route('admin.tracking.create') }}">{{ __('ui.admin.tracking.generate_some') }}</a>.</td></tr>
  @endforelse
</table>
</div>
</div>
<div class="pager">{{ $records->links() }}</div>
@endsection
