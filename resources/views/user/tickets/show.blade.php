@extends('layouts.portal')
@section('title', 'Ticket #' . $ticket->id)
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
@php
  $newRequestParams = array_filter([
      'tracking' => $ticket->tracking_number,
      'subject' => $ticket->tracking_number
          ? __('claims.help.subject_tracking', ['tracking' => $ticket->tracking_number])
          : __('claims.help.subject_support'),
  ], fn ($v) => $v !== null && $v !== '');
  $newRequestUrl = route('user.tickets.create', $newRequestParams);
@endphp
<div class="claim-wrap claim-wrap-portal">
  <div class="page-head">
    <div>
      <a class="small" href="{{ route('user.tickets.index') }}">← {{ __('claims.tickets.my_title') }}</a>
      <h1 class="page" style="margin-top:6px">{{ __('claims.tickets.ticket_heading', ['id' => $ticket->id]) }}: {{ $ticket->subject }}</h1>
      <p class="subtitle" style="margin-bottom:0">
        <span class="badge {{ $ticket->statusColor() }}">{{ __('claims.ticket_statuses.' . $ticket->status) }}</span> ·
        {{ __('claims.tickets.priorities.' . $ticket->priority) }} ·
        {{ __('claims.tickets.opened', ['date' => $ticket->created_at->format('M j, Y g:i A')]) }}
      </p>
    </div>
    <div class="actions">
      @if($ticket->tracking_number)
        <a class="btn light" href="/portal/track?number={{ rawurlencode($ticket->tracking_number) }}">{{ __('claims.tickets.track_shipment') }}</a>
      @endif
      <a class="btn light" href="{{ $newRequestUrl }}">{{ __('claims.tickets.new_request') }}</a>
    </div>
  </div>

  <div class="claim-promise" role="note">
    <span class="claim-promise-dot" aria-hidden="true"></span>
    <div>
      <b>{{ __('claims.promise', ['hours' => $responseHours]) }}</b>
      <span>{{ __('claims.tickets.promise_note') }}</span>
    </div>
  </div>

  <div class="claim-grid">
    <div class="claim-main">
      @include('partials.progress-timeline', [
          'steps' => $ticket->timeline(),
          'title' => __('claims.ticket_timeline.title'),
          'legend' => __('claims.ticket_timeline.legend'),
      ])
      @include('partials.ticket-thread', ['ticket' => $ticket, 'replyAction' => route('user.tickets.reply', $ticket)])
    </div>

    <aside class="claim-aside">
      <div class="card claim-small-card claim-contact-card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.tickets.contact_heading') }}</h2>
        @if($ticket->tracking_number)
          <p class="small" style="margin-top:0">{{ __('claims.tickets.contact_shipment_hint', ['tracking' => $ticket->tracking_number]) }}</p>
          <a class="btn orange block" href="{{ $newRequestUrl }}">{{ __('claims.tickets.contact_shipment') }}</a>
        @else
          <p class="small" style="margin-top:0">{{ __('claims.tickets.contact_generic_hint') }}</p>
          <a class="btn orange block" href="{{ $newRequestUrl }}">{{ __('claims.tickets.new_request') }}</a>
        @endif
      </div>
      @include('partials.support-help', ['context' => 'tracking', 'tracking' => $ticket->tracking_number, 'ticket' => $ticket])
    </aside>
  </div>
</div>
@endsection
