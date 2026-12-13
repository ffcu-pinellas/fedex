@extends('layouts.public')
@section('title', 'Check your support ticket | FedEx')
@section('hero')
<div class="public-hero"><h1>Check up on your support ticket</h1></div>
@endsection
@section('content')
<div class="card">
  <form method="GET" action="/portal/support/lookup" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
    @csrf
    <div style="flex:1;min-width:260px">
      <label class="f">Enter your support ticket or tracking number</label>
      <input type="text" name="t" value="{{ $q }}" placeholder="e.g. C-42 or 281397569145">
    </div>
    <button class="btn orange" type="submit">Check now</button>
  </form>

  @if($q !== '')
    @if($found)
      <h2 style="color:var(--purple-dark);margin-top:24px">{{ $title }} <span class="badge">{{ $status }}</span></h2>
      @foreach($lines as $line)<p>{{ $line }}</p>@endforeach
      @if($kind === 'tracking' && $shipment)
        <p><a class="btn" href="/portal/track?number={{ urlencode($shipment->tracking_number) }}">See full tracking details</a></p>
        <div class="timeline">
          @forelse($shipment->events as $e)
          <div class="ev"><div class="what">{{ $e->typeLabel() }}</div><div class="when">{{ $e->event_at->format('M j, Y g:i A') }} · {{ $e->locationLabel() }}</div>@if($e->remark_visible)<div>{{ $e->remark_visible }}</div>@endif</div>
          @empty<p class="small">Label created — waiting for first scan.</p>@endforelse
        </div>
      @endif
      @if($ticket)
        <h3>Conversation</h3>
        @forelse($ticket->messages as $msg)
          <div style="border:1px solid #dfe0e8;border-radius:4px;padding:12px 14px;margin-bottom:10px">
            <div class="small">{{ ucfirst($msg->sender_role ?? 'Customer') }} · {{ $msg->created_at->format('M j, Y g:i A') }}</div>
            <div>{{ $msg->body }}</div>
          </div>
        @empty<p class="small">No messages yet.</p>@endforelse
      @endif
    @else
      <div class="flash-err" style="margin-top:20px">{{ $message }}</div>
    @endif
  @endif
  <p style="margin-top:18px"><a href="/portal/support">Contact Customer Support</a></p>
</div>
@endsection
