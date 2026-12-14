@extends('layouts.portal')
@section('title', __('ui.common.nav.support_tickets_2'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.my_support_tickets') }}</h1>
<p class="subtitle">{{ __('ui.user.tickets.conversations_with_our_support_team') }} <a href="{{ route('user.tickets.create') }}">{{ __('ui.user.tickets.new_support_ticket') }}</a></p>
<div style="margin:0 0 16px"><a class="btn orange" href="{{ route('user.tickets.create') }}">{{ __('ui.user.tickets.new_support_ticket') }}</a></div>

<div class="card" style="padding:0">
<div class="table-scroll">
<table class="tbl">
    <tr><th>#</th><th>Subject</th><th>Status</th><th>{{ __('ui.common.fields.priority') }}</th><th>{{ __('ui.user.tickets.last_activity') }}</th></tr>
    @forelse($tickets as $t)
    <tr>
        <td><a href="{{ route('user.tickets.show', $t) }}">#{{ $t->id }}</a></td>
        <td><a href="{{ route('user.tickets.show', $t) }}">{{ $t->subject }}</a></td>
        <td><span class="badge">{{ ucwords(str_replace('_', ' ', $t->status)) }}</span></td>
        <td>{{ ucfirst($t->priority) }}</td>
        <td>{{ optional($t->latestMessage)->created_at?->format('M j, H:i') ?? $t->created_at->format('M j, H:i') }}</td>
    </tr>
    @empty<tr><td colspan="5">{{ __('ui.common.shared.no_tickets_yet') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $tickets->links() }}</div>
@endsection
