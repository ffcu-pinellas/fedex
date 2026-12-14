@extends('layouts.portal')
@section('title', __('staff.courier_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.courier_title') }}</h1>
    <p class="subtitle">{{ __('staff.courier_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.dashboard') }}">{{ __('staff.nav_dashboard') }}</a>
    <a class="btn light" href="{{ route('staff.tasks') }}">{{ __('staff.nav_tasks') }}</a>
  </div>
</div>

<div class="grid">
  <div class="kpi green">
    <span class="small" style="color:#e5f6e8">{{ __('staff.delivered_today') }}</span>
    <b style="font-size:30px">{{ $deliveredToday }}</b>
    <span class="small" style="color:#e5f6e8">{{ __('staff.keep_it_moving') }}</span>
  </div>
  <div class="kpi orange">
    <span class="small" style="color:#fff2e2">{{ __('staff.my_open_deliveries') }}</span>
    <b style="font-size:30px">{{ $mine->count() }}</b>
    <span class="small" style="color:#fff2e2">{{ __('staff.assigned_to_you') }}</span>
  </div>
  <div class="kpi {{ $open ? '' : 'grey' }}">
    <span class="small" style="color:#e8dcf5">{{ __('staff.clock_status') }}</span>
    <b style="font-size:20px">{{ $open ? __('staff.clocked_in') : __('staff.not_clocked_in') }}</b>
    <span class="small" style="color:#e8dcf5">
      @if($open){{ __('staff.clocked_in_since', ['time' => $open->clock_in->format('g:i A')]) }}@else{{ __('staff.clock_hint') }}@endif
    </span>
  </div>
</div>

@if($open)
<div class="card">
  <div class="card-title"><h2>{{ __('staff.clock_card_title') }}</h2><span class="badge green">{{ __('staff.clocked_in') }}</span></div>
  <div style="display:flex;gap:12px;flex-wrap:wrap">
    @if($open->status === 'clocked_in')
      <form method="POST" action="{{ route('staff.break.start') }}">@csrf<button class="btn light">{{ __('staff.start_break') }}</button></form>
    @else
      <form method="POST" action="{{ route('staff.break.end') }}">@csrf<button class="btn">{{ __('staff.end_break') }}</button></form>
    @endif
    <form method="POST" action="{{ route('staff.clock.out') }}">@csrf<button class="btn orange">{{ __('staff.clock_out') }}</button></form>
  </div>
</div>
@else
<div class="card">
  <div class="card-title"><h2>{{ __('staff.clock_card_title') }}</h2><span class="badge grey">{{ __('staff.not_clocked_in') }}</span></div>
  <form method="POST" action="{{ route('staff.clock.in') }}">@csrf<button class="btn orange" style="font-size:16px;padding:12px 26px">{{ __('staff.clock_in') }}</button></form>
</div>
@endif

<div class="card">
  <div class="card-title"><h2>{{ __('staff.my_open_deliveries') }}</h2><span class="badge">{{ $mine->count() }}</span></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.table_tracking') }}</th><th>{{ __('staff.table_service') }}</th><th>{{ __('staff.table_status') }}</th><th>{{ __('staff.table_recipient') }}</th><th></th></tr></thead>
      <tbody>
      @forelse($mine as $shipment)
        <tr>
          <td><b>{{ $shipment->tracking_number }}</b></td>
          <td>{{ $shipment->service?->name ?? '—' }}</td>
          <td><span class="badge">{{ ucwords(str_replace('_', ' ', $shipment->status)) }}</span></td>
          <td>{{ $shipment->recipient_name }}</td>
          <td><a class="btn sm" href="{{ route('officer.shipments.show', $shipment) }}">{{ __('staff.open') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="5">{{ __('staff.no_deliveries') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.dispatch_queue') }}</h2><span class="badge">{{ $queue->count() }}</span></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.table_tracking') }}</th><th>{{ __('staff.table_service') }}</th><th>{{ __('staff.table_status') }}</th><th>{{ __('staff.table_recipient') }}</th><th></th></tr></thead>
      <tbody>
      @forelse($queue as $shipment)
        <tr>
          <td><b>{{ $shipment->tracking_number }}</b></td>
          <td>{{ $shipment->service?->name ?? '—' }}</td>
          <td><span class="badge grey">{{ ucwords(str_replace('_', ' ', $shipment->status)) }}</span></td>
          <td>{{ $shipment->recipient_name }}</td>
          <td><a class="btn sm light" href="{{ route('officer.shipments.show', $shipment) }}">{{ __('staff.open') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="5">{{ __('staff.queue_empty') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
