@extends('layouts.portal')
@section('title', 'Staff Chat')
@section('content')
<div class="card">
  <h2 style="margin-top:0">Staff chat</h2>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
    <a class="btn {{ !$partner ? 'orange' : 'light' }}" href="{{ route('staff.chat') }}">Team channel</a>
    @foreach($staff as $s)
      @if($s->id !== $user->id)
      <a class="btn {{ $partner && $partner->id === $s->id ? 'orange' : 'light' }}" href="{{ route('staff.chat', ['with' => $s->id]) }}">DM: {{ $s->name }}</a>
      @endif
    @endforeach
  </div>
  <p class="small">Conversation: <b>{{ $partner ? 'Direct message with ' . $partner->name : 'Team channel (all staff)' }}</b></p>

  <div style="display:flex;flex-direction:column;gap:10px;margin:16px 0">
    @forelse($messages as $m)
      <div style="align-self:{{ $m->sender_id === $user->id ? 'flex-end' : 'flex-start' }};max-width:78%;background:{{ $m->sender_id === $user->id ? '#4d148c' : '#f1f1f6' }};color:{{ $m->sender_id === $user->id ? '#fff' : '#232323' }};border-radius:10px;padding:10px 14px">
        <div class="small" style="opacity:.85">{{ $m->sender->name }} · {{ $m->created_at->format('M j, g:i A') }}</div>
        @if($m->body)<div style="white-space:pre-wrap;margin-top:4px">{{ $m->body }}</div>@endif
        @if($m->file_name)<div class="small" style="margin-top:4px">Attachment: {{ $m->file_name }}</div>@endif
      </div>
    @empty<p class="small">No messages yet — say hello.</p>@endforelse
  </div>

  <form method="POST" action="{{ route('staff.chat.send') }}" enctype="multipart/form-data" style="border-top:1px solid #dfe0e8;padding-top:16px">
    @csrf
    @if($partner)<input type="hidden" name="recipient_id" value="{{ $partner->id }}">@endif
    <textarea name="body" rows="3" placeholder="Type a message…"></textarea>
    <div style="display:flex;gap:12px;align-items:center;margin-top:10px;flex-wrap:wrap">
      <input type="file" name="file" class="small">
      <span style="flex:1"></span>
      <button class="btn orange">Send</button>
    </div>
  </form>
</div>
@endsection
