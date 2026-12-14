@extends('layouts.portal')
@section('title', __('ui.common.nav.support_tickets'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.support_tickets') }}</h1>
<p class="subtitle">{{ __('ui.admin.tickets.requests_from_the_support_page_and_chat_assist') }}</p>
<form class="filters" method="GET" action="{{ route('admin.tickets.index') }}">
  <select name="status"><option value="">{{ __('ui.common.shared.all_statuses') }}</option>
  @foreach(['open','in_progress','resolved','closed'] as $s)<option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$s)) }}</option>@endforeach
  </select><button class="btn sm" type="submit">{{ __('ui.common.actions.filter') }}</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
  <tr><th>#</th><th>From</th><th>Subject</th><th>{{ __('ui.common.fields.priority') }}</th><th>Status</th><th>{{ __('ui.common.status.assigned') }}</th><th>{{ __('ui.common.fields.when') }}</th></tr>
  @forelse($tickets as $t)
  <tr><td><a href="{{ route('admin.tickets.show', $t) }}">#{{ $t->id }}</a></td><td>{{ $t->name }}<br><span class="small">{{ $t->email }}</span></td>
  <td><a href="{{ route('admin.tickets.show', $t) }}">{{ $t->subject }}</a></td>
  <td><span class="badge {{ $t->priority === 'urgent' || $t->priority === 'high' ? 'red' : ($t->priority === 'low' ? 'grey' : 'amber') }}">{{ ucfirst($t->priority) }}</span></td>
  <td><span class="badge {{ $t->status === 'open' ? 'red' : ($t->status === 'resolved' ? 'green' : '') }}">{{ ucwords(str_replace('_',' ',$t->status)) }}</span></td>
  <td>{{ $t->assignee->name ?? __('ui.admin.shipments.unassigned') }}</td><td>{{ $t->created_at->format('M j, g:i A') }}</td></tr>
  @empty<tr><td colspan="7">{{ __('ui.common.shared.no_tickets_yet') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $tickets->links() }}</div>
@endsection
