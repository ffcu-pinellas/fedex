{{-- Conversation thread shared by customer and admin claim views.
     Expects: $claim (with messages.sender loaded), $isStaff (bool). --}}
<h3 class="section-title">{{ __('fedex.conversation') ?? 'Conversation' }}</h3>
<div class="chat-list" aria-live="polite">
  @forelse($claim->messages as $msg)
    @php $mine = $isStaff ? $msg->sender_role === 'admin' : $msg->sender_role !== 'admin'; @endphp
    <div class="chat-msg {{ $mine ? 'mine' : '' }}">
      <div>{!! nl2br(e($msg->body)) !!}</div>
      <div class="meta">
        {{ $msg->sender ? $msg->sender->name : ucfirst($msg->sender_role ?? 'customer') }}
        · {{ $msg->created_at->format('M j, Y g:i A') }}
      </div>
    </div>
  @empty
    <p class="small">{{ __('fedex.no_messages') ?? 'No messages yet.' }}</p>
  @endforelse
</div>
