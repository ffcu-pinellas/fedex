@extends('layouts.portal')
@section('title', 'Support Tickets')
@section('content')
<h1 class="page">Support Tickets</h1>
<p class="subtitle">Requests from the support page and chat assistant.</p>
<form class="filters" method="GET" action="{{ route('admin.tickets.index') }}">
  <select name="status"><option value="">All statuses</option>
  @foreach(['open','in_progress','resolved','closed'] as $s)<option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$s)) }}</option>@endforeach
  </select><button class="btn sm" type="submit">Filter</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
  <tr><th>#</th><th>From</th><th>Subject</th><th>Priority</th><th>Status</th><th>Assigned</th><th>When</th></tr>
  @forelse($tickets as $t)
  <tr><td><a href="{{ route('admin.tickets.show', $t) }}">#{{ $t->id }}</a></td><td>{{ $t->name }}<br><span class="small">{{ $t->email }}</span></td>
  <td><a href="{{ route('admin.tickets.show', $t) }}">{{ $t->subject }}</a></td>
  <td><span class="badge {{ $t->priority === 'urgent' || $t->priority === 'high' ? 'red' : ($t->priority === 'low' ? 'grey' : 'amber') }}">{{ ucfirst($t->priority) }}</span></td>
  <td><span class="badge {{ $t->status === 'open' ? 'red' : ($t->status === 'resolved' ? 'green' : '') }}">{{ ucwords(str_replace('_',' ',$t->status)) }}</span></td>
  <td>{{ $t->assignee->name ?? 'Unassigned' }}</td><td>{{ $t->created_at->format('M j, g:i A') }}</td></tr>
  @empty<tr><td colspan="7">No tickets yet.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $tickets->links() }}</div>
@endsection
