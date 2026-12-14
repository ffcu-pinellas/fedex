@extends('layouts.portal')
@section('title', 'Ticket #' . $ticket->id)
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
@php
  $statusColor = match ($ticket->status) {
      'open' => 'blue',
      'in_progress' => 'amber',
      'resolved' => 'green',
      'closed' => 'grey',
      default => 'blue',
  };
  $priorityColor = match ($ticket->priority) {
      'urgent' => 'red',
      'high' => 'amber',
      'low' => 'grey',
      default => 'blue',
  };
  $attUrl = fn ($att) => route('tickets.attachments.show', ['ticket' => $ticket, 'attachment' => $att]);
@endphp
<div class="claim-wrap claim-wrap-portal">
  <div class="page-head">
    <div>
      <a class="small" href="{{ route('admin.tickets.index') }}">← {{ __('fedex.support_tickets') }}</a>
      <h1 class="page" style="margin-top:6px">Ticket #{{ $ticket->id }}: {{ $ticket->subject }}</h1>
      <p class="subtitle" style="margin-bottom:0">
        <span class="badge {{ $statusColor }}">{{ ucwords(str_replace('_',' ', $ticket->status)) }}</span>
        <span class="badge {{ $priorityColor }}">{{ ucfirst($ticket->priority) }}</span>
        · {{ $ticket->created_at->format('M j, Y g:i A') }}
        @if($ticket->assignee) · {{ __('fedex.assigned_to') }} {{ $ticket->assignee->name }}@endif
      </p>
    </div>
    <div class="actions">
      @if($ticket->tracking_number)
        <a class="btn light" target="_blank" rel="noopener" href="/portal/track?number={{ rawurlencode($ticket->tracking_number) }}">{{ __('claims.tickets.track_shipment') }}</a>
      @endif
      @if($linkedClaim)
        <a class="btn light" href="{{ route('admin.claims.show', $linkedClaim) }}">View claim {{ $ticket->claim_reference }}</a>
      @endif
      <a class="btn light" href="{{ route('admin.tickets.index') }}#ticket-settings">Support settings</a>
    </div>
  </div>

  <div class="claim-promise claim-promise-inline" role="note">
    <span class="claim-promise-dot" aria-hidden="true"></span>
    <div>
      <b>Customer promise: We reply within {{ $responseHours }} hours.</b>
      <span>Shown on the support page, the help panel and every ticket page. <a href="{{ route('admin.tickets.index') }}#ticket-settings">Change the promise</a>.</span>
    </div>
  </div>

  @include('partials.progress-timeline', [
      'steps' => $ticket->timeline(),
      'title' => __('claims.ticket_timeline.title') . ' (customer view)',
      'legend' => __('claims.ticket_timeline.legend'),
  ])

  <div class="claim-grid">
    <div class="claim-main">
      <div class="card">
        <div class="card-title">
          <h2 style="margin:0">{{ __('fedex.conversation') }}</h2>
          <span class="badge grey">{{ $ticket->messages->count() }} {{ __('fedex.messages') }}</span>
        </div>
        <div class="chat-list">
          <div class="chat-msg">
            <div class="chat-body">{!! nl2br(e($ticket->message)) !!}</div>
            <div class="meta">{{ $ticket->name }} &lt;{{ $ticket->email }}&gt; · {{ $ticket->created_at->format('M j, g:i A') }}</div>
          </div>
          @if($ticket->admin_reply && $ticket->messages->isEmpty())
            <div class="chat-msg mine">
              <div class="chat-body">{!! nl2br(e($ticket->admin_reply)) !!}</div>
              <div class="meta">{{ __('fedex.our_reply') }}</div>
            </div>
          @endif
          @foreach($ticket->messages as $m)
            <div class="chat-msg {{ $m->isStaff() ? 'mine' : '' }}">
              <div class="chat-body">{!! nl2br(e($m->body)) !!}</div>
              @if($m->attachments->isNotEmpty())
                <div class="msg-attachments" aria-label="{{ __('claims.evidence.heading') }}">
                  @foreach($m->attachments as $att)
                    <a class="msg-attachment" href="{{ $attUrl($att) }}" target="_blank" rel="noopener" title="{{ $att->original_name }}">
                      @if($att->isImage())
                        <img src="{{ $attUrl($att) }}" alt="{{ $att->original_name }}" loading="lazy">
                      @else
                        <span class="evidence-pdf" aria-hidden="true">PDF</span>
                      @endif
                      <span class="msg-attachment-name">{{ \Illuminate\Support\Str::limit($att->original_name, 22) }}</span>
                    </a>
                  @endforeach
                </div>
              @endif
              <div class="meta">{{ $m->sender?->name ?? ($m->isStaff() ? __('claims.tickets.support_name') : 'Customer') }} · {{ $m->isStaff() ? 'Staff' : 'Customer' }} · {{ $m->created_at->format('M j, g:i A') }}</div>
            </div>
          @endforeach
        </div>
        <div class="ticket-reply-block">
          <h3 class="section-title">{{ __('fedex.reply_to_customer') }}</h3>
          <form method="POST" action="{{ route('admin.tickets.update', $ticket) }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            <div class="frow">
              <div>
                <label class="f" for="ticket-status">{{ __('fedex.status') }}</label>
                <select id="ticket-status" name="status">
                  @foreach(['open','in_progress','resolved','closed'] as $s)
                    <option value="{{ $s }}" {{ $ticket->status === $s ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ', $s)) }}</option>
                  @endforeach
                </select>
              </div>
              <div>
                <label class="f" for="ticket-priority">{{ __('fedex.priority') }}</label>
                <select id="ticket-priority" name="priority">
                  @foreach(['low','normal','high','urgent'] as $p)
                    <option value="{{ $p }}" {{ $ticket->priority === $p ? 'selected' : '' }}>{{ ucfirst($p) }}</option>
                  @endforeach
                </select>
              </div>
              <div>
                <label class="f" for="ticket-assignee">{{ __('fedex.assign_to') }}</label>
                <select id="ticket-assignee" name="assigned_to">
                  <option value="">{{ __('fedex.unassigned') }}</option>
                  @foreach($staff as $u)
                    <option value="{{ $u->id }}" {{ $ticket->assigned_to == $u->id ? 'selected' : '' }}>{{ $u->name }} ({{ ucwords(str_replace('_',' ', $u->role)) }})</option>
                  @endforeach
                </select>
              </div>
            </div>
            <label class="f" for="ticket-reply">{{ __('fedex.reply_to_customer') }}</label>
            <textarea id="ticket-reply" name="admin_reply" rows="4" placeholder="{{ __('fedex.reply_placeholder_ticket') }}"></textarea>
            @if($ticket->admin_reply)
              <p class="small" style="margin-top:6px">{{ __('fedex.last_reply') }}: {{ \Illuminate\Support\Str::limit($ticket->admin_reply, 90) }}</p>
            @endif
            <p class="small upload-hint">Optional: attach photos, a receipt or a PDF to your reply. The customer can view and download them from their ticket.</p>
            @include('partials.evidence-fields', ['idPrefix' => 'admin-ticket-reply', 'withKind' => false])
            <div class="btn-group" style="margin-top:14px">
              <button class="btn orange" type="submit">{{ __('fedex.save_reply_status') }}</button>
              <a class="btn light" href="{{ route('admin.tickets.index') }}">{{ __('fedex.back_to_tickets') }}</a>
            </div>
          </form>
        </div>
      </div>
    </div>

    <aside class="claim-aside">
      <div class="card claim-small-card">
        <h2 class="section-title" style="margin-top:0">Customer</h2>
        <p style="margin:0 0 6px"><b>{{ $ticket->name }}</b></p>
        <p class="small" style="margin:0 0 6px">{{ $ticket->email }}</p>
        @if($ticket->user)
          <p class="small" style="margin:0 0 10px">Account customer · <a href="{{ route('admin.users.show', $ticket->user) }}">Open customer 360</a></p>
        @else
          <p class="small" style="margin:0 0 10px">Guest request from the support page</p>
        @endif
        @if($ticket->tracking_number)
          <p class="small" style="margin:0 0 6px">Tracking: <a class="mono" href="/portal/track?number={{ rawurlencode($ticket->tracking_number) }}" target="_blank" rel="noopener">{{ $ticket->tracking_number }}</a></p>
        @endif
        @if($ticket->claim_reference)
          <p class="small" style="margin:0">Claim: <b>{{ $ticket->claim_reference }}</b></p>
        @endif
      </div>
      <div class="card claim-small-card">
        <h2 class="section-title" style="margin-top:0">Timeline at a glance</h2>
        <p class="small" style="margin:0 0 6px">First staff reply: <b>{{ $ticket->first_response_at?->format('M j, Y g:i A') ?? 'Not yet' }}</b></p>
        <p class="small" style="margin:0 0 6px">Resolved: <b>{{ $ticket->resolved_at?->format('M j, Y g:i A') ?? 'Not yet' }}</b></p>
        <p class="small" style="margin:0">Reply promise: <b>{{ $responseHours }} hours</b></p>
      </div>
    </aside>
  </div>
</div>
@endsection
