@extends('layouts.portal')
@section('title', 'Ticket #' . $ticket->id)
@section('content')
<h1 class="page">Ticket #{{ $ticket->id }}</h1>
<p class="subtitle">{{ $ticket->created_at->format('M j, Y g:i A') }} · <span class="badge">{{ ucwords(str_replace('_',' ',$ticket->status)) }}</span> · <span class="badge">{{ ucfirst($ticket->priority) }} priority</span></p>

<div class="card">
  <p><b>From:</b> {{ $ticket->name }} &lt;{{ $ticket->email }}&gt; @if($ticket->user)· account: {{ $ticket->user->email }}@endif</p>
  <p><b>Subject:</b> {{ $ticket->subject }}</p>
  <p style="white-space:pre-wrap">{{ $ticket->message }}</p>
  @if($ticket->messages->isNotEmpty())
  <hr><p><b>Conversation:</b></p>
  @foreach($ticket->messages as $m)
    <div style="margin:0 0 10px;padding:10px 12px;border:1px solid #dfe0e8;border-radius:6px;background:{{ $m->isStaff() ? '#f4eefb' : '#fff' }}">
      <div class="small"><b>{{ $m->sender?->name ?? 'Customer' }}</b> · {{ $m->created_at->format('M j, g:i A') }}</div>
      <p style="white-space:pre-wrap;margin:4px 0 0">{{ $m->body }}</p>
    </div>
  @endforeach
  @endif
  @if($ticket->admin_reply && $ticket->messages->isEmpty())
  <hr><p><b>Our reply:</b></p><p style="white-space:pre-wrap">{{ $ticket->admin_reply }}</p>
  @endif
</div>

<form method="POST" action="{{ route('admin.tickets.update', $ticket) }}">
  @csrf @method('PUT')
  <div class="frow3">
    <div><label class="f">Status</label><select name="status">@foreach(['open','in_progress','resolved','closed'] as $s)<option value="{{ $s }}" {{ $ticket->status === $s ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$s)) }}</option>@endforeach</select></div>
    <div><label class="f">Priority</label><select name="priority">@foreach(['low','normal','high','urgent'] as $p)<option value="{{ $p }}" {{ $ticket->priority === $p ? 'selected' : '' }}>{{ ucfirst($p) }}</option>@endforeach</select></div>
    <div><label class="f">Assign to</label><select name="assigned_to"><option value="">— Unassigned —</option>@foreach($staff as $u)<option value="{{ $u->id }}" {{ $ticket->assigned_to == $u->id ? 'selected' : '' }}>{{ $u->name }} ({{ ucwords(str_replace('_',' ',$u->role)) }})</option>@endforeach</select></div>
  </div>
  <label class="f">Reply to customer</label><textarea name="admin_reply" rows="5">{{ $ticket->admin_reply }}</textarea>
  <button class="btn orange" style="margin-top:14px" type="submit">Save Reply &amp; Status</button>
  <a class="btn light" href="{{ route('admin.tickets.index') }}">Back to tickets</a>
</form>
@endsection
