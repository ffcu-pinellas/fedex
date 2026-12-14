@extends('layouts.portal')
@section('title', $conversation->reference())
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
<link rel="stylesheet" href="/portal-assets/support-chat.css?v=20261214a">
@endpush
@section('content')
<div class="claim-wrap claim-wrap-portal">
  <div class="page-head">
    <div>
      <a class="small" href="{{ route('admin.support-chat.index') }}">← Support chat inbox</a>
      <h1 class="page" style="margin-top:6px">{{ $conversation->reference() }} — {{ $conversation->customerName() }}</h1>
      <p class="subtitle" style="margin-bottom:0">
        <span class="badge {{ $conversation->isOpen() ? 'blue' : 'grey' }}">{{ $conversation->statusLabel() }}</span>
        @if($conversation->tracking_number) · Tracking <b>{{ $conversation->tracking_number }}</b>@endif
        · Started {{ $conversation->created_at->format('M j, Y g:i A') }}
      </p>
    </div>
    <div class="actions">
      @if($conversation->tracking_number)
        <a class="btn light" target="_blank" rel="noopener" href="/portal/track?number={{ rawurlencode($conversation->tracking_number) }}">Track shipment</a>
      @endif
      @if($conversation->isOpen())
        <form method="POST" action="{{ route('admin.support-chat.close', $conversation) }}">@csrf<button class="btn light" type="submit">Close conversation</button></form>
      @else
        <form method="POST" action="{{ route('admin.support-chat.reopen', $conversation) }}">@csrf<button class="btn light" type="submit">Reopen conversation</button></form>
      @endif
    </div>
  </div>

  <div class="claim-promise claim-promise-inline" role="note">
    <span class="claim-promise-dot" aria-hidden="true"></span>
    <div>
      <b>Customer promise: We usually reply within {{ $responseHours }} hours.</b>
      <span>Your reply is stored in the thread and shown to the customer on their next poll (~4 seconds). We also email them a “you have a reply” note when they gave an address. New customer messages alert the ops Telegram chat automatically; admin replies do not.</span>
    </div>
  </div>

  <div class="claim-grid">
    <div class="claim-main">
      <div class="card">
        <div class="card-title">
          <h2 style="margin:0">Conversation</h2>
          <span class="badge grey">{{ $conversation->messages->count() }} messages @if($unread > 0) · {{ $unread }} unread @endif</span>
        </div>
        @if($conversation->messages->isEmpty())
          <p class="small">No messages in this conversation yet.</p>
        @else
          <div class="chat-list">
            @foreach($conversation->messages as $m)
              <div class="chat-msg {{ $m->sender_type === 'admin' ? 'mine' : '' }}">
                <div class="chat-body">{!! nl2br(e($m->body)) !!}</div>
                <div class="meta">
                  @if($m->sender_type === 'admin')
                    Support{{ $m->sender?->name ? ' · ' . $m->sender->name : '' }}
                  @else
                    {{ $conversation->customerName() }}
                  @endif
                  · {{ $m->created_at->format('M j, g:i A') }}
                  @if($m->sender_type === 'customer' && $m->read_at)
                    · Read {{ $m->read_at->format('M j, g:i A') }}
                  @endif
                </div>
              </div>
            @endforeach
          </div>
        @endif
      </div>

      <div class="card sc-reply-form">
        <h2 style="margin-top:0">Reply to {{ $conversation->customerName() }}</h2>
        <p class="small" style="margin-top:0">Replying marks the customer's messages as read and reopens the conversation if it was closed. The customer sees it on their next poll and by email.</p>
        <form method="POST" action="{{ route('admin.support-chat.reply', $conversation) }}">
          @csrf
          <label class="f" for="sc-reply-body">Message</label>
          <textarea id="sc-reply-body" name="body" rows="5" required maxlength="5000" placeholder="Write your reply…">{{ old('body') }}</textarea>
          @error('body')<p class="small" style="color:#b3261e">{{ $message }}</p>@enderror
          <div class="sc-reply-actions">
            <button class="btn orange" type="submit">Send reply</button>
            <a class="btn light" href="{{ route('admin.support-chat.index') }}">Back to inbox</a>
          </div>
        </form>
      </div>
    </div>

    <aside class="claim-side">
      <div class="card">
        <h2 style="margin-top:0">Customer</h2>
        <p style="margin:0 0 4px"><b>{{ $conversation->customerName() }}</b></p>
        <p class="small" style="margin:0 0 8px;overflow-wrap:anywhere">{{ $conversation->customerEmail() ?: 'No email captured' }}</p>
        @if($conversation->user)
          <p class="small" style="margin:0 0 4px">Account: {{ $conversation->user->name }} · {{ $conversation->user->email }}</p>
        @else
          <p class="small" style="margin:0 0 4px">Guest visitor (identified by chat token)</p>
        @endif
        @if($conversation->tracking_number)
          <p class="small" style="margin:0 0 4px">Tracking: <b>{{ $conversation->tracking_number }}</b></p>
        @endif
        @if($conversation->subject)
          <p class="small" style="margin:8px 0 0">Subject: {{ $conversation->subject }}</p>
        @endif
        <p class="small" style="margin:8px 0 0">Opened {{ $conversation->created_at->format('M j, Y g:i A') }} · Last activity {{ ($conversation->last_message_at ?? $conversation->created_at)->format('M j, Y g:i A') }}</p>
        <p class="small" style="margin:8px 0 0">Telegram: <code>/chat {{ $conversation->id }}</code> · reply <code>/replychat {{ $conversation->id }} &lt;text&gt;</code></p>
      </div>
    </aside>
  </div>
</div>
@endsection
