@extends('layouts.portal')
@section('title', 'Claim CL-' . $claim->id)
@section('content')
<div class="card">
  <a href="{{ route('admin.claims.index') }}" class="small">← All claims</a>
  <h2 style="margin:8px 0 4px">CL-{{ $claim->id }}: {{ $claim->subject }}</h2>
  <p class="small">{{ \App\Models\Claim::TYPES[$claim->type] ?? $claim->type }} · Filed by {{ $claim->user->name ?? 'Guest' }} ({{ $claim->user->email ?? '' }}) · {{ $claim->created_at->format('M j, Y g:i A') }}
    @if($claim->tracking_number) · <a href="{{ route('admin.shipments.show', $claim->shipment) }}">Shipment {{ $claim->tracking_number }}</a>@endif</p>
  <p>{{ $claim->description }}</p>

  <form method="POST" action="{{ route('admin.claims.update', $claim) }}" style="margin-top:18px">
    @csrf @method('PUT')
    <div class="frow3">
      <div><label class="f">Status</label>
        <select name="status">@foreach(\App\Models\Claim::STATUSES as $st)<option value="{{ $st }}" {{ $claim->status === $st ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$st)) }}</option>@endforeach</select></div>
      <div><label class="f">Approved amount ($)</label><input type="number" step="0.01" min="0" name="amount" value="{{ $claim->amount }}"></div>
      <div></div>
    </div>
    <label class="f">Resolution (shown to customer)</label>
    <textarea name="resolution" rows="3">{{ $claim->resolution }}</textarea>
    <label class="f">Internal admin notes</label>
    <textarea name="admin_notes" rows="3">{{ $claim->admin_notes }}</textarea>
    <div style="margin-top:12px"><button class="btn orange">Update claim</button></div>
  </form>

  <h3 style="color:var(--purple-dark);margin-top:26px">Conversation</h3>
  @forelse($claim->messages as $msg)
    <div style="border:1px solid #dfe0e8;border-radius:4px;padding:12px 14px;margin-bottom:10px;background:{{ $msg->sender_role === 'admin' ? '#f2eefc' : '#fff' }}">
      <div class="small">{{ ucfirst($msg->sender_role ?? 'Customer') }}{{ $msg->sender ? ' · ' . $msg->sender->name : '' }} · {{ $msg->created_at->format('M j, Y g:i A') }}</div>
      <div style="white-space:pre-wrap">{{ $msg->body }}</div>
    </div>
  @empty<p class="small">No messages yet.</p>@endforelse

  <form method="POST" action="{{ route('admin.claims.reply', $claim) }}" style="margin-top:16px">
    @csrf
    <label class="f">Reply to customer</label>
    <textarea name="body" rows="4" required></textarea>
    <div style="margin-top:12px"><button class="btn orange">Send reply</button></div>
  </form>
</div>
@endsection
