@extends('layouts.portal')
@section('title', __('staff.messages_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.messages_title') }}</h1>
    <p class="subtitle">{{ __('staff.messages_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.dashboard') }}">{{ __('staff.nav_dashboard') }}</a>
    <a class="btn light" href="{{ route('staff.team') }}">{{ __('staff.nav_team') }}</a>
  </div>
</div>

<div class="card">
  <div class="card-title">
    <h2>{{ $partner ? __('staff.direct_message_with', ['name' => $partner->name]) : __('staff.team_channel') }}</h2>
    <span class="small">{{ __('staff.unread_count') }}: <b id="staff-unread-count">{{ $unread }}</b></span>
  </div>

  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
    <a class="btn sm {{ ! $partner ? 'orange' : 'light' }}" href="{{ route('staff.messages') }}">{{ __('staff.team_channel') }}</a>
    @foreach($staff as $member)
      <a class="btn sm {{ $partner && (int) $partner->id === (int) $member->id ? 'orange' : 'light' }}"
         href="{{ route('staff.messages', ['with' => $member->id]) }}">
        {{ $member->name }}@if((int) $assignedOfficerId === (int) $member->id) ★@endif
      </a>
    @endforeach
  </div>

  <div id="staff-conversation" style="display:flex;flex-direction:column;gap:10px;max-height:520px;overflow-y:auto;padding:4px 2px;margin-bottom:18px">
    @forelse($messages as $message)
      <div class="staff-message" data-message-id="{{ $message->id }}"
           style="align-self:{{ (int) $message->sender_id === (int) $user->id ? 'flex-end' : 'flex-start' }};max-width:78%;background:{{ (int) $message->sender_id === (int) $user->id ? 'var(--purple)' : '#f1f1f6' }};color:{{ (int) $message->sender_id === (int) $user->id ? '#fff' : '#232323' }};border-radius:10px;padding:10px 14px">
        <div class="small" style="opacity:.8">{{ $message->sender?->name }} · {{ $message->created_at->format('M j, g:i A') }}</div>
        @if($message->body)<div style="white-space:pre-wrap;margin-top:4px">{{ $message->body }}</div>@endif
        @if($message->file_path)
          <div class="small" style="margin-top:6px">
            <a href="{{ route('staff.messages.attachment', $message) }}" style="color:inherit;text-decoration:underline">📎 {{ $message->file_name ?: __('staff.attachment') }}</a>
            @if($message->file_size) ({{ number_format($message->file_size / 1024, 1) }} KB)@endif
          </div>
        @endif
      </div>
    @empty
      <p class="small">{{ __('staff.no_messages') }}</p>
    @endforelse
  </div>

  <form method="POST" action="{{ route('staff.chat.send') }}" enctype="multipart/form-data" style="border-top:1px solid var(--line);padding-top:16px">
    @csrf
    @if($partner)<input type="hidden" name="recipient_id" value="{{ $partner->id }}">@endif
    <label class="f" for="staff-message-body">{{ __('staff.message_label') }}</label>
    <textarea id="staff-message-body" name="body" rows="3" maxlength="5000" placeholder="{{ __('staff.message_placeholder') }}"></textarea>
    <div style="display:flex;gap:12px;align-items:center;margin-top:10px;flex-wrap:wrap">
      <input type="file" name="file" class="small" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.csv,.doc,.docx,.xls,.xlsx">
      <span class="small">{{ __('staff.attachment_hint') }}</span>
      <span style="flex:1"></span>
      <button class="btn orange" type="submit">{{ __('staff.send') }}</button>
    </div>
  </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
  var conversation = document.getElementById('staff-conversation');
  if (!conversation) { return; }
  var pollUrl = @json(route('staff.messages.poll', array_filter(['with' => $partner?->id])));
  var lastId = {{ (int) ($messages->last()?->id ?? 0) }};
  var unreadEl = document.getElementById('staff-unread-count');

  function escapeHtml(value) {
    var div = document.createElement('div');
    div.textContent = value || '';
    return div.innerHTML;
  }

  function appendMessage(message) {
    var bubble = document.createElement('div');
    bubble.className = 'staff-message';
    bubble.setAttribute('data-message-id', message.id);
    bubble.style.alignSelf = message.mine ? 'flex-end' : 'flex-start';
    bubble.style.maxWidth = '78%';
    bubble.style.background = message.mine ? 'var(--purple)' : '#f1f1f6';
    bubble.style.color = message.mine ? '#fff' : '#232323';
    bubble.style.borderRadius = '10px';
    bubble.style.padding = '10px 14px';
    var html = '<div class="small" style="opacity:.8">' + escapeHtml(message.sender_name) + ' · ' + escapeHtml(message.created_at_label) + '</div>';
    if (message.body) { html += '<div style="white-space:pre-wrap;margin-top:4px">' + escapeHtml(message.body) + '</div>'; }
    if (message.file_url) { html += '<div class="small" style="margin-top:6px"><a href="' + message.file_url + '" style="color:inherit;text-decoration:underline">📎 ' + escapeHtml(message.file_name || 'Attachment') + '</a></div>'; }
    bubble.innerHTML = html;
    conversation.appendChild(bubble);
    conversation.scrollTop = conversation.scrollHeight;
  }

  function poll() {
    fetch(pollUrl + '&after=' + lastId, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (response) { return response.ok ? response.json() : null; })
      .then(function (payload) {
        if (!payload) { return; }
        (payload.messages || []).forEach(function (message) {
          if (message.id > lastId) { lastId = message.id; appendMessage(message); }
        });
        if (unreadEl) { unreadEl.textContent = payload.unread; }
      })
      .catch(function () {});
  }

  conversation.scrollTop = conversation.scrollHeight;
  setInterval(poll, 15000);
})();
</script>
@endpush
