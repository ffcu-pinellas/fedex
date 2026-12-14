@extends('layouts.portal')
@section('title', __('ui.common.nav.support_tickets_2'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.support_tickets_2') }}</h1>
<p class="subtitle">{{ __('ui.staff.officer.assigned_and_unassigned_conversations_replies') }}</p>

<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
    <tr><th>#</th><th>Customer</th><th>Subject</th><th>Status</th><th>{{ __('ui.common.fields.priority') }}</th><th>{{ __('ui.common.fields.assignee') }}</th><th>{{ __('ui.common.fields.updated') }}</th></tr>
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
    @empty<tr><td colspan="7">{{ __('ui.staff.officer.no_tickets') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $tickets->links() }}</div>
@endsection
