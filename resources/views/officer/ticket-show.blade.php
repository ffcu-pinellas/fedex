@extends('layouts.portal')
@section('title', 'Ticket #' . $ticket->id)
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
<div class="claim-wrap claim-wrap-portal">
  <div class="page-head">
    <div>
      <a class="small" href="{{ route('officer.tickets.index') }}">← {{ __('ui.common.nav.support_tickets_2') }}</a>
      <h1 class="page" style="margin-top:6px">{{ __('ui.common.shared.ticket') }}{{ $ticket->id }}: {{ $ticket->subject }}</h1>
      <p class="subtitle" style="margin-bottom:0">
        <span class="badge {{ $ticket->statusColor() }}">{{ $ticket->statusLabel() }}</span> ·
        {{ ucfirst($ticket->priority) }} ·
        {{ __('ui.staff.officer.priority_assignee') }} {{ $ticket->assignee?->name ?? 'unassigned' }}
      </p>
    </div>
    <div class="actions">
      @if($ticket->tracking_number)
        <a class="btn light" target="_blank" rel="noopener" href="/portal/track?number={{ rawurlencode($ticket->tracking_number) }}">{{ __('claims.tickets.track_shipment') }}</a>
      @endif
    </div>
  </div>

  <div class="claim-promise claim-promise-inline" role="note">
    <span class="claim-promise-dot" aria-hidden="true"></span>
    <div>
      <b>{{ __('claims.promise', ['hours' => $responseHours ?? \App\Models\SupportTicket::responseHours()]) }}</b>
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
      @include('partials.ticket-thread', ['ticket' => $ticket, 'replyAction' => route('officer.tickets.reply', $ticket), 'responseHours' => $responseHours ?? null])
    </div>
    <aside class="claim-aside">
      <div class="card claim-small-card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.tickets.customer_card') }}</h2>
        <p style="margin:0 0 6px"><b>{{ $ticket->name }}</b></p>
        <p class="small" style="margin:0 0 6px">{{ $ticket->email }}</p>
        @if($ticket->user_id)
          <p class="small" style="margin:0">{{ __('claims.tickets.account_customer') }}</p>
        @else
          <p class="small" style="margin:0">{{ __('claims.tickets.guest_customer') }}</p>
        @endif
      </div>
      <div class="card claim-small-card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.ticket_timeline.title') }}</h2>
        <p class="small" style="margin:0 0 6px">{{ __('claims.tickets.officer_reply_hint') }}</p>
        <a class="btn light sm" href="{{ route('officer.tickets.index') }}">{{ __('ui.common.nav.support_tickets_2') }}</a>
      </div>
    </aside>
  </div>
</div>
@endsection
