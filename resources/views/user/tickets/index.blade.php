@extends('layouts.portal')
@section('title', 'Support tickets')
@section('content')
<h1 class="page">My support tickets</h1>
<p class="subtitle">Conversations with our support team. New issue? <a href="/portal/support">Open a request</a>.</p>

<div class="card" style="padding:0">
<table class="tbl">
    <tr><th>#</th><th>Subject</th><th>Status</th><th>Priority</th><th>Last activity</th></tr>
    @forelse($tickets as $t)
    <tr>
        <td><a href="{{ route('user.tickets.show', $t) }}">#{{ $t->id }}</a></td>
        <td><a href="{{ route('user.tickets.show', $t) }}">{{ $t->subject }}</a></td>
        <td><span class="badge">{{ ucwords(str_replace('_', ' ', $t->status)) }}</span></td>
        <td>{{ ucfirst($t->priority) }}</td>
        <td>{{ optional($t->latestMessage)->created_at?->format('M j, H:i') ?? $t->created_at->format('M j, H:i') }}</td>
    </tr>
    @empty<tr><td colspan="5">No tickets yet.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $tickets->links() }}</div>
@endsection
