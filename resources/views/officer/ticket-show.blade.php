@extends('layouts.portal')
@section('title', 'Ticket #' . $ticket->id)
@section('content')
<h1 class="page">{{ __('ui.common.shared.ticket') }}{{ $ticket->id }}</h1>
<p class="subtitle"><span class="badge">{{ ucwords(str_replace('_', ' ', $ticket->status)) }}</span> · {{ ucfirst($ticket->priority) }} {{ __('ui.staff.officer.priority_assignee') }} {{ $ticket->assignee?->name ?? 'unassigned' }}</p>
@include('partials.ticket-thread', ['replyAction' => route('officer.tickets.reply', $ticket)])
@endsection
