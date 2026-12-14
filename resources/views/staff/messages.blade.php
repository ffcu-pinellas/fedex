@extends('layouts.portal')
@section('title', __('staff.messages_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.messages_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('staff.messages_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.team') }}">{{ __('staff.nav_team') }}</a>
  </div>
</div>
@include('staff._nav')

<div class="card">
  <div class="card-title">
    <h2>{{ $partner ? __('staff.direct_message_with', ['name' => $partner->name]) : __('staff.team_channel') }}</h2>
    <span class="small">{{ __('staff.unread_count') }}: <b id="staff-unread-count">{{ $unread }}</b></span>
  </div>

  <div class="status-tabs" aria-label="{{ __('staff.messages_title') }}">
    <a class="status-tab {{ ! $partner ? 'active' : '' }}" href="{{ route('staff.messages') }}"@if(! $partner) aria-current="page"@endif>{{ __('staff.team_channel') }}</a>
    @foreach($staff as $member)
      <a class="status-tab {{ $partner && (int) $partner->id === (int) $member->id ? 'active' : '' }}"
         href="{{ route('staff.messages', ['with' => $member->id]) }}"
         @if($partner && (int) $partner->id === (int) $member->id) aria-current="page" @endif>
        {{ $member->name }}@if((int) $assignedOfficerId === (int) $member->id) <span class="sr-only">({{ __('staff.assigned_officer') }})</span><span aria-hidden="true">★</span>@endif
      </a>
    @endforeach
  </div>
  @if($assignedOfficerId)
    <p class="small" style="margin:-4px 0 14px">{{ __('staff.assigned_officer_legend') }}</p>
  @endif

  <div class="chat-list" id="staff-conversation">
    @forelse($messages as $message)
      @php $mine = (int) $message->sender_id === (int) $user->id; @endphp
      <div class="chat-msg{{ $mine ? ' mine' : '' }}" data-message-id="{{ $message->id }}">
        <div class="meta">{{ $message->sender?->name }} · {{ $message->created_at->format('M j, g:i A') }}</div>
        @if($message->body)<div class="msg-body">{{ $message->body }}</div>@endif
        @if($message->file_path)
          <div class="meta" style="margin-top:6px">
            <a href="{{ route('staff.messages.attachment', $message) }}">{{ __('staff.attachment') }}: {{ $message->file_name ?: __('staff.attachment') }}</a>
            @if($message->file_size) ({{ number_format($message->file_size / 1024, 1) }} KB)@endif
          </div>
        @endif
      </div>
    @empty
      <p class="small" style="margin:0">{{ __('staff.no_messages') }}</p>
    @endforelse
  </div>

  <form class="chat-compose" method="POST" action="{{ route('staff.chat.send') }}" enctype="multipart/form-data">
    @csrf
    @if($partner)<input type="hidden" name="recipient_id" value="{{ $partner->id }}">@endif
    <label class="f" for="staff-message-body">{{ __('staff.message_label') }}</label>
    <textarea id="staff-message-body" name="body" rows="3" maxlength="5000" placeholder="{{ __('staff.message_placeholder') }}"></textarea>
    <div class="chat-compose-row">
      <input type="file" name="file" class="small" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.csv,.doc,.docx,.xls,.xlsx" aria-label="{{ __('staff.attachment') }}">
      <span class="small">{{ __('staff.attachment_hint') }}</span>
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
  var attachmentLabel = @json(__('staff.attachment'));

  function escapeHtml(value) {
    var div = document.createElement('div');
    div.textContent = value || '';
    return div.innerHTML;
  }

  function appendMessage(message) {
    var bubble = document.createElement('div');
    bubble.className = 'chat-msg' + (message.mine ? ' mine' : '');
    bubble.setAttribute('data-message-id', message.id);
    var html = '<div class="meta">' + escapeHtml(message.sender_name) + ' · ' + escapeHtml(message.created_at_label) + '</div>';
    if (message.body) { html += '<div class="msg-body">' + escapeHtml(message.body) + '</div>'; }
    if (message.file_url) {
      html += '<div class="meta" style="margin-top:6px"><a href="' + escapeHtml(message.file_url) + '">' + escapeHtml(message.file_name || attachmentLabel) + '</a></div>';
    }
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
