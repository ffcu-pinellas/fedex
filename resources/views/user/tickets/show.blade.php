@extends('layouts.portal')
@section('title', 'Ticket #' . $ticket->id)
@section('content')
<h1 class="page">{{ __('ui.common.shared.ticket') }}{{ $ticket->id }}</h1>
<p class="subtitle"><span class="badge">{{ ucwords(str_replace('_', ' ', $ticket->status)) }}</span> · {{ ucfirst($ticket->priority) }} {{ __('ui.user.tickets.priority_opened') }} {{ $ticket->created_at->format('M j, Y g:i A') }}</p>
@include('partials.ticket-thread', ['replyAction' => route('user.tickets.reply', $ticket)])
@endsection
