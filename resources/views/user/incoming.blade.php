@extends('layouts.portal')
@section('title', 'Incoming shipments')
@section('content')
<h1 class="page">Incoming shipments</h1>
<p class="subtitle">Packages addressed to you by other senders.</p>

<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
    <tr><th>Tracking</th><th>From</th><th>Service</th><th>Status</th><th>Created</th><th></th></tr>
    @forelse($shipments as $s)
    <tr>
        <td><a href="/portal/track?number={{ urlencode($s->tracking_number) }}">{{ $s->tracking_number }}</a></td>
        <td>{{ $s->sender_name }}<br><span class="small">{{ trim($s->sender_city . ', ' . $s->sender_state) }}</span></td>
        <td>{{ $s->service?->name ?? '—' }}</td>
        <td><span class="badge">{{ $s->statusLabel() }}</span></td>
        <td>{{ $s->created_at->format('M j, Y') }}</td>
        <td><a class="btn sm light" href="/portal/track?number={{ urlencode($s->tracking_number) }}">Track</a></td>
    </tr>
    @empty<tr><td colspan="6">Nothing incoming yet. Shipments addressed to {{ auth()->user()->email }} will appear here.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
