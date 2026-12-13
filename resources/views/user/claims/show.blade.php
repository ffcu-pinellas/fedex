@extends('layouts.portal')
@section('title', 'Claim CL-' . $claim->id)
@section('content')
<div class="card">
  <a href="{{ route('user.claims.index') }}" class="small">← My claims</a>
  <h2 style="margin:8px 0 4px">Claim CL-{{ $claim->id }}: {{ $claim->subject }}</h2>
  <p class="small">{{ \App\Models\Claim::TYPES[$claim->type] ?? $claim->type }} · Status: <span class="badge">{{ $claim->statusLabel() }}</span>
    @if($claim->tracking_number) · <a href="/portal/track?number={{ urlencode($claim->tracking_number) }}">Tracking {{ $claim->tracking_number }}</a>@endif
    · Filed {{ $claim->created_at->format('M j, Y g:i A') }}</p>
  <p>{{ $claim->description }}</p>
  @if($claim->amount)<p><b>Claim amount:</b> ${{ number_format($claim->amount, 2) }}</p>@endif
  @if($claim->resolution)<div class="flash-ok"><b>Resolution:</b> {{ $claim->resolution }}</div>@endif

  <h3 style="color:var(--purple-dark);margin-top:22px">Conversation</h3>
  @forelse($claim->messages as $msg)
    <div style="border:1px solid #dfe0e8;border-radius:4px;padding:12px 14px;margin-bottom:10px;background:{{ $msg->sender_role === 'customer' ? '#fff' : '#f7f7fa' }}">
      <div class="small">{{ ucfirst($msg->sender_role ?? 'Customer') }}{{ $msg->sender ? ' · ' . $msg->sender->name : '' }} · {{ $msg->created_at->format('M j, Y g:i A') }}</div>
      <div style="white-space:pre-wrap">{{ $msg->body }}</div>
    </div>
  @empty<p class="small">No messages yet.</p>@endforelse

  <form method="POST" action="{{ route('user.claims.reply', $claim) }}" style="margin-top:18px">
    @csrf
    <label class="f">Add a reply</label>
    <textarea name="body" rows="4" required></textarea>
    <div style="margin-top:12px"><button class="btn orange">Send reply</button></div>
  </form>
</div>
@endsection
