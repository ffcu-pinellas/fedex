{{-- Shared support-ticket conversation + attachment thumbnails + reply form.
     Vars: $ticket (messages.sender, messages.attachments, attachments loaded), $replyAction. --}}
@php
  $responseHours = $responseHours ?? \App\Models\SupportTicket::responseHours();
@endphp

<div class="card ticket-meta-card">
  <h2 class="section-title" style="margin-top:0">{{ __('claims.tickets.conversation_heading') }}</h2>
  <dl class="kv">
    <div><dt>{{ __('claims.tickets.from') }}</dt><dd>{{ $ticket->name }} &lt;{{ $ticket->email }}&gt;</dd></div>
    <div><dt>{{ __('claims.tickets.subject') }}</dt><dd>{{ $ticket->subject }}</dd></div>
    @if($ticket->claim_reference)
      <div><dt>{{ __('claims.tickets.claim_label') }}</dt><dd>{{ $ticket->claim_reference }}</dd></div>
    @endif
    @if($ticket->tracking_number)
      <div><dt>{{ __('claims.tickets.tracking_label_short') }}</dt><dd><a class="mono" href="/portal/track?number={{ rawurlencode($ticket->tracking_number) }}">{{ $ticket->tracking_number }}</a></dd></div>
    @endif
  </dl>
</div>

<div class="card">
  <div class="chat-list" aria-live="polite">
    @forelse($ticket->messages as $m)
      @php
        $staff = $m->isStaff();
        $who = $m->sender?->name ?? ($staff ? __('claims.tickets.support_name') : $ticket->name);
        $roleLabel = $staff ? __('claims.roles.staff') : __('claims.roles.customer');
      @endphp
      <div class="chat-msg {{ $staff ? 'mine' : '' }}">
        <div class="chat-body">{!! nl2br(e($m->body)) !!}</div>
        @if($m->attachments->isNotEmpty())
          <div class="msg-attachments" aria-label="{{ __('claims.evidence.heading') }}">
            @foreach($m->attachments as $att)
              @php $url = route('tickets.attachments.show', ['ticket' => $ticket, 'attachment' => $att]); @endphp
              <a class="msg-attachment" href="{{ $url }}" target="_blank" rel="noopener" title="{{ $att->original_name }}">
                @if($att->isImage())
                  <img src="{{ $url }}" alt="{{ $att->original_name }}" loading="lazy">
                @else
                  <span class="evidence-pdf" aria-hidden="true">PDF</span>
                @endif
                <span class="msg-attachment-name">{{ \Illuminate\Support\Str::limit($att->original_name, 22) }}</span>
              </a>
            @endforeach
          </div>
        @endif
        <div class="meta">{{ $who }} · {{ $roleLabel }} · {{ $m->created_at->format('M j, Y g:i A') }}</div>
      </div>
    @empty
      <div class="chat-msg">
        <div class="chat-body">{!! nl2br(e($ticket->message)) !!}</div>
        <div class="meta">{{ $ticket->name }} · {{ $ticket->created_at->format('M j, Y g:i A') }}</div>
      </div>
    @endforelse
  </div>

  <div class="ticket-reply-block">
    <h3 class="section-title">{{ __('claims.tickets.reply_heading') }}</h3>
    <form method="POST" action="{{ $replyAction }}" enctype="multipart/form-data">
      @csrf
      <label class="f" for="ticket-reply-body-{{ $ticket->id }}">{{ __('claims.tickets.reply_label') }}</label>
      <textarea id="ticket-reply-body-{{ $ticket->id }}" name="body" rows="4" placeholder="{{ __('claims.tickets.reply_placeholder') }}">{{ old('body') }}</textarea>
      @error('body')<div class="form-error">{{ $message }}</div>@enderror
      <p class="small upload-hint">{{ __('claims.tickets.reply_hint', ['hours' => $responseHours]) }}</p>
      @include('partials.evidence-fields', ['idPrefix' => 'ticket-reply-' . $ticket->id, 'withKind' => false])
      <div style="margin-top:12px">
        <button class="btn orange" type="submit">{{ __('claims.tickets.reply_submit') }}</button>
      </div>
    </form>
  </div>
</div>
