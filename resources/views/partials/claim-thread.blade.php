{{-- Conversation thread shared by customer, guest receipt and admin claim views.
     Expects: $claim (with messages.sender loaded), $isStaff (bool). --}}
<div class="chat-list" aria-live="polite">
  @forelse($claim->messages as $msg)
    @php
      $isStaffMsg = in_array($msg->sender_role, ['admin', 'officer', 'super_admin'], true);
      $mine = $isStaff ? $isStaffMsg : ! $isStaffMsg;
      $who = $isStaff
          ? ($msg->sender?->name ?? ($isStaffMsg ? __('claims.roles.staff') : __('claims.roles.customer')))
          : ($mine ? __('claims.roles.you') : ($msg->sender?->name ?? __('claims.roles.staff')));
      $roleLabel = $isStaffMsg ? __('claims.roles.staff') : ($msg->sender_role === 'guest' ? __('claims.roles.guest') : __('claims.roles.customer'));
    @endphp
    <div class="chat-msg {{ $mine ? 'mine' : '' }}">
      <div class="chat-body">{!! nl2br(e($msg->body)) !!}</div>
      <div class="meta">{{ $who }} · {{ $roleLabel }} · {{ $msg->created_at->format('M j, Y g:i A') }}</div>
    </div>
  @empty
    <p class="small">{{ __('claims.conversation.empty') }}</p>
  @endforelse
</div>
