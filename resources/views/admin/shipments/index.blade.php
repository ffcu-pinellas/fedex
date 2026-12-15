@extends('layouts.portal')
@section('title', __('ui.common.nav.shipments'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.shipments') }}</h1>
<p class="subtitle">{{ __('ui.admin.shipments.all_shipments_status_updates_automatically_fro') }}</p>
<div style="margin-bottom:16px"><a class="btn orange" href="{{ route('admin.shipments.create') }}">{{ __('ui.common.actions.create_shipment') }}</a></div>

<form class="filters" method="GET" action="{{ route('admin.shipments.index') }}">
  <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ __('ui.admin.shipments.tracking_sender_or_recipient') }}">
  <select name="status"><option value="">{{ __('ui.common.shared.all_statuses') }}</option>
    @foreach($statuses as $k => $lbl)<option value="{{ $k }}" {{ request('status') === $k ? 'selected' : '' }}>{{ $lbl }}</option>@endforeach
  </select>
  <select name="officer_id"><option value="">{{ __('ui.admin.shipments.all_officers') }}</option>
    @foreach($officers as $o)<option value="{{ $o->id }}" {{ request('officer_id') == $o->id ? 'selected' : '' }}>{{ $o->name }}</option>@endforeach
  </select>
  <button class="btn sm" type="submit">{{ __('ui.common.actions.filter') }}</button>
</form>

<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
  <tr><th>{{ __('ui.common.fields.tracking') }}</th><th>Customer</th><th>Service</th><th>Route</th><th>{{ __('ui.common.fields.weight') }}</th><th>{{ __('ui.common.fields.rate') }}</th><th>Status</th><th>{{ __('ui.admin.shipments.officer') }}</th><th></th></tr>
  @forelse($shipments as $s)
  <tr>
    <td><a href="{{ route('admin.shipments.show', $s) }}"><b>{{ $s->tracking_number }}</b></a></td>
    <td>{{ $s->user?->name ?? ($s->guest_name ?: 'Guest') }}@if(! $s->user)<br><span class="small">{{ $s->guest_email ?? $s->sender_email }}</span>@endif</td>
    <td>{{ $s->service->name ?? '—' }}</td>
    <td>{{ $s->routeSummary() }}</td>
    <td>{{ $s->weight_kg }} kg × {{ $s->packages }}</td>
    <td>{{ $s->rate_amount ? '$' . number_format($s->rate_amount, 2) : '—' }}</td>
    <td><span class="badge {{ $s->status === 'delivered' ? 'green' : ($s->status === 'exception' ? 'red' : ($s->status === 'cancelled' ? 'grey' : '')) }}">{{ $s->statusLabel() }}</span></td>
    <td>{{ $s->officer->name ?? __('ui.admin.shipments.unassigned') }}</td>
    <td><a class="btn sm light" href="{{ route('admin.shipments.show', $s) }}">{{ __('ui.admin.shipments.manage') }}</a></td>
  </tr>
  @empty
  <tr><td colspan="9">{{ __('ui.admin.shipments.no_shipments_found') }}</td></tr>
  @endforelse
</table>
</div>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
