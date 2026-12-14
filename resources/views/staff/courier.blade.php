@extends('layouts.portal')
@section('title', __('staff.courier_title'))
@section('content')
<div class="page-head">
  <div>
    <span class="eyebrow">{{ __('fedex.staff_portal') }}</span>
    <h1 class="page">{{ __('staff.courier_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('staff.courier_subtitle') }}</p>
  </div>
  <div class="actions">
    @if($open)
      @if($open->status === 'clocked_in')
        <form method="POST" action="{{ route('staff.break.start') }}">@csrf<button class="btn light">{{ __('staff.start_break') }}</button></form>
      @else
        <form method="POST" action="{{ route('staff.break.end') }}">@csrf<button class="btn light">{{ __('staff.end_break') }}</button></form>
      @endif
      <form method="POST" action="{{ route('staff.clock.out') }}">@csrf<button class="btn orange">{{ __('staff.clock_out') }}</button></form>
    @else
      <form method="POST" action="{{ route('staff.clock.in') }}">@csrf<button class="btn orange">{{ __('staff.clock_in') }}</button></form>
    @endif
  </div>
</div>
@include('staff._nav')

<div class="grid">
  <div class="kpi green">
    <span class="lbl">{{ __('staff.delivered_today') }}</span>
    <span class="num">{{ $deliveredToday }}</span>
    <span class="hint">{{ __('staff.keep_it_moving') }}</span>
  </div>
  <div class="kpi orange">
    <span class="lbl">{{ __('staff.my_open_deliveries') }}</span>
    <span class="num">{{ $mine->count() }}</span>
    <span class="hint">{{ __('staff.assigned_to_you') }}</span>
  </div>
  <div class="kpi">
    <span class="lbl">{{ __('staff.clock_status') }}</span>
    <span class="num num-compact">{{ $open ? __('staff.clocked_in') : __('staff.not_clocked_in') }}</span>
    <span class="hint">
      @if($open){{ __('staff.clocked_in_since', ['time' => $open->clock_in->format('g:i A')]) }} · {{ intdiv($open->workedSeconds(), 3600) }}h {{ intdiv($open->workedSeconds() % 3600, 60) }}m
      @else{{ __('staff.clock_hint') }}@endif
    </span>
  </div>
</div>

<div class="card flush">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('staff.my_open_deliveries') }}</h2>
      <span class="badge">{{ $mine->count() }}</span>
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.table_tracking') }}</th><th>{{ __('staff.table_service') }}</th><th>{{ __('staff.table_status') }}</th><th>{{ __('staff.table_recipient') }}</th><th class="actions"><span class="sr-only">{{ __('staff.table_actions') }}</span></th></tr></thead>
      <tbody>
      @forelse($mine as $shipment)
        <tr>
          <td><b class="mono">{{ $shipment->tracking_number }}</b></td>
          <td>{{ $shipment->service?->name ?? '—' }}</td>
          <td><span class="badge {{ $shipment->statusColor() }}">{{ $shipment->statusLabel() }}</span></td>
          <td>{{ $shipment->recipient_name }}</td>
          <td class="actions"><a class="btn sm light" href="{{ route('officer.shipments.show', $shipment) }}">{{ __('staff.open') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="5">{{ __('staff.no_deliveries') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="card flush">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('staff.dispatch_queue') }}</h2>
      <span class="badge">{{ $queue->count() }}</span>
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.table_tracking') }}</th><th>{{ __('staff.table_service') }}</th><th>{{ __('staff.table_status') }}</th><th>{{ __('staff.table_recipient') }}</th><th class="actions"><span class="sr-only">{{ __('staff.table_actions') }}</span></th></tr></thead>
      <tbody>
      @forelse($queue as $shipment)
        <tr>
          <td><b class="mono">{{ $shipment->tracking_number }}</b></td>
          <td>{{ $shipment->service?->name ?? '—' }}</td>
          <td><span class="badge {{ $shipment->statusColor() }}">{{ $shipment->statusLabel() }}</span></td>
          <td>{{ $shipment->recipient_name }}</td>
          <td class="actions"><a class="btn sm light" href="{{ route('officer.shipments.show', $shipment) }}">{{ __('staff.open') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="5">{{ __('staff.queue_empty') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
