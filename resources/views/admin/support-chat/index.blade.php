@extends('layouts.portal')
@section('title', 'Support chat inbox')
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
<link rel="stylesheet" href="/portal-assets/support-chat.css?v=20261214a">
@endpush
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">Support chat inbox</h1>
    <p class="subtitle" style="margin-bottom:0">Live conversations from the support page and the FedEx Assistant. We promise a reply within {{ $responseHours }} hours.</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('admin.tickets.index') }}">Support tickets</a>
    <a class="btn light" href="{{ route('admin.telegram.setup') }}">Telegram commands</a>
  </div>
</div>

<div class="claim-promise claim-promise-inline" role="note">
  <span class="claim-promise-dot" aria-hidden="true"></span>
  <div>
    <b>Every new customer message pings the ops Telegram chat.</b>
    <span>Open a thread below to reply. Replying marks the customer's messages read, reopens a closed thread and emails the customer a “you have a reply” note.</span>
  </div>
</div>

<div class="claim-status-tabs" role="tablist" aria-label="Conversation status">
  <a class="claim-status-tab {{ $filter === 'open' ? 'active' : '' }}" href="{{ route('admin.support-chat.index', ['status' => 'open']) }}">Open</a>
  <a class="claim-status-tab {{ $filter === 'closed' ? 'active' : '' }}" href="{{ route('admin.support-chat.index', ['status' => 'closed']) }}">Closed</a>
  <a class="claim-status-tab {{ $filter === 'all' ? 'active' : '' }}" href="{{ route('admin.support-chat.index', ['status' => 'all']) }}">All</a>
</div>

<div class="card" style="padding:0;overflow-x:auto">
  <div class="table-scroll">
    <table class="tbl">
      <tr>
        <th>#</th><th>Customer</th><th>Subject / last message</th><th>Tracking</th><th>Status</th><th>Unread</th><th>Last activity</th><th></th>
      </tr>
      @forelse($conversations as $c)
        @php $unread = (int) ($c->unread_count ?? 0); @endphp
        <tr>
          <td><a href="{{ route('admin.support-chat.show', $c) }}">{{ $c->reference() }}</a></td>
          <td>
            {{ $c->customerName() }}
            <br><span class="small">{{ $c->customerEmail() }}</span>
            @if($c->user)<br><span class="badge blue">Account</span>@endif
          </td>
          <td>
            @if($c->subject)<b>{{ \Illuminate\Support\Str::limit($c->subject, 60) }}</b><br>@endif
            <span class="small">{{ $c->latestMessage ? \Illuminate\Support\Str::limit($c->latestMessage->body, 90) : 'No messages yet' }}</span>
          </td>
          <td>{{ $c->tracking_number ?: '—' }}</td>
          <td><span class="badge {{ $c->isOpen() ? 'blue' : 'grey' }}">{{ $c->statusLabel() }}</span></td>
          <td><span class="sc-unread {{ $unread > 0 ? '' : 'zero' }}">{{ $unread }}</span></td>
          <td>{{ ($c->last_message_at ?? $c->created_at)?->format('M j, g:i A') }}</td>
          <td><a class="btn sm" href="{{ route('admin.support-chat.show', $c) }}">Open</a></td>
        </tr>
      @empty
        <tr><td colspan="8">No support chats match this filter yet. New customer messages from the <a href="/portal/support">support page</a> and the FedEx Assistant will appear here.</td></tr>
      @endforelse
    </table>
  </div>
</div>
<div class="pager">{{ $conversations->links() }}</div>
@endsection
