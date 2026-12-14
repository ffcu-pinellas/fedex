@extends('layouts.portal')
@section('title', __('ui.common.nav.assigned_shipments'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.assigned_shipments') }}</h1>
<form class="filters" method="GET" action="{{ route('officer.shipments.index') }}">
  <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ __('ui.staff.officer.tracking_or_recipient') }}">
  <select name="status"><option value="">{{ __('ui.common.shared.all_statuses') }}</option>@foreach($statuses as $k => $lbl)<option value="{{ $k }}" {{ request('status') === $k ? 'selected' : '' }}>{{ $lbl }}</option>@endforeach</select>
  <button class="btn sm" type="submit">{{ __('ui.common.actions.filter') }}</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
  <tr><th>{{ __('ui.common.fields.tracking') }}</th><th>Customer</th><th>Route</th><th>Status</th><th>{{ __('ui.common.fields.created') }}</th><th></th></tr>
  @forelse($shipments as $s)
  <tr><td><b>{{ $s->tracking_number }}</b></td><td>{{ $s->user?->name ?? 'Guest' }}</td><td>{{ $s->routeSummary() }}</td><td><span class="badge">{{ $s->statusLabel() }}</span></td><td>{{ $s->created_at->format('M j, g:i A') }}</td><td><a class="btn sm light" href="{{ route('officer.shipments.show', $s) }}">{{ __('ui.common.status.open') }}</a></td></tr>
  @empty<tr><td colspan="6">{{ __('ui.staff.officer.no_assigned_shipments_match') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
