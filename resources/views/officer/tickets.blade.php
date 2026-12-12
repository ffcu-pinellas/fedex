@extends('layouts.portal')
@section('title', 'Support tickets')
@section('content')
<h1 class="page">Support tickets</h1>
<p class="subtitle">Assigned and unassigned conversations. Replies here notify the customer by email + in-app.</p>

<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
    <tr><th>#</th><th>Customer</th><th>Subject</th><th>Status</th><th>Priority</th><th>Assignee</th><th>Updated</th></tr>
    @forelse($tickets as $t)
    <tr>
        <td><a href="{{ route('officer.tickets.show', $t) }}">#{{ $t->id }}</a></td>
        <td>{{ $t->name }}<br><span class="small">{{ $t->email }}</span></td>
        <td><a href="{{ route('officer.tickets.show', $t) }}">{{ $t->subject }}</a></td>
        <td><span class="badge">{{ ucwords(str_replace('_', ' ', $t->status)) }}</span></td>
        <td>{{ ucfirst($t->priority) }}</td>
        <td>{{ $t->assignee?->name ?? '—' }}</td>
        <td>{{ $t->updated_at->format('M j, H:i') }}</td>
    </tr>
    @empty<tr><td colspan="7">No tickets.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $tickets->links() }}</div>
@endsection
