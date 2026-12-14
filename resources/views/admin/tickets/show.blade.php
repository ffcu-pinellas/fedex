@extends('layouts.portal')
@section('title', 'Ticket #' . $ticket->id)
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
@endphp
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
</div>

<div class="frow" style="align-items:start">
  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.conversation') }}</h2>
    <div class="chat-list">
      <div class="chat-msg">
        <div style="white-space:pre-wrap">{{ $ticket->message }}</div>
        <div class="meta">{{ $ticket->name }} &lt;{{ $ticket->email }}&gt; · {{ $ticket->created_at->format('M j, g:i A') }}</div>
      </div>
      @if($ticket->admin_reply && $ticket->messages->isEmpty())
        <div class="chat-msg mine">
          <div style="white-space:pre-wrap">{{ $ticket->admin_reply }}</div>
          <div class="meta">{{ __('fedex.our_reply') }}</div>
        </div>
      @endif
      @foreach($ticket->messages as $m)
        <div class="chat-msg {{ $m->isStaff() ? 'mine' : '' }}">
          <div style="white-space:pre-wrap">{{ $m->body }}</div>
          <div class="meta">{{ $m->sender?->name ?? 'Customer' }} · {{ $m->created_at->format('M j, g:i A') }}</div>
        </div>
      @endforeach
    </div>
    @if($ticket->tracking_number)
      <p class="small" style="margin:14px 0 0">{{ __('fedex.tracking') }}:
        <a href="/portal/track?number={{ rawurlencode($ticket->tracking_number) }}" target="_blank" rel="noopener">{{ $ticket->tracking_number }}</a>
      </p>
    @endif
  </div>

  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.ticket_actions') }}</h2>
    <form method="POST" action="{{ route('admin.tickets.update', $ticket) }}">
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
      </div>
      <label class="f" for="ticket-assignee">{{ __('fedex.assign_to') }}</label>
      <select id="ticket-assignee" name="assigned_to">
        <option value="">{{ __('fedex.unassigned') }}</option>
        @foreach($staff as $u)
          <option value="{{ $u->id }}" {{ $ticket->assigned_to == $u->id ? 'selected' : '' }}>{{ $u->name }} ({{ ucwords(str_replace('_',' ', $u->role)) }})</option>
        @endforeach
      </select>
      <label class="f" for="ticket-reply">{{ __('fedex.reply_to_customer') }}</label>
      <textarea id="ticket-reply" name="admin_reply" rows="4" placeholder="{{ __('fedex.reply_placeholder_ticket') }}"></textarea>
      @if($ticket->admin_reply)
        <p class="small" style="margin-top:6px">{{ __('fedex.last_reply') }}: {{ \Illuminate\Support\Str::limit($ticket->admin_reply, 90) }}</p>
      @endif
      <div class="btn-group" style="margin-top:14px">
        <button class="btn orange" type="submit">{{ __('fedex.save_reply_status') }}</button>
        <a class="btn light" href="{{ route('admin.tickets.index') }}">{{ __('fedex.back_to_tickets') }}</a>
      </div>
    </form>
  </div>
</div>
@endsection
