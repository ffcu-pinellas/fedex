@php
  $supportChatUser = auth()->user();
  $chatHours = \App\Models\SupportTicket::responseHours();
  $chatTracking = trim((string) (request('tracking') ?: request('number') ?: ''));
@endphp
{{-- Two-way support chat card. Hydrated by /portal-assets/support-chat.js;
     messages are stored server-side and staff replies arrive via 4s polling. --}}
<div class="card support-chat-card" id="support-chat" data-support-chat data-chat-tracking="{{ mb_substr($chatTracking, 0, 40) }}">
  <div class="sc-head">
    <div>
      <h2>{{ __('support.chat.heading') }}</h2>
      <p class="sc-promise" data-chat-promise>{{ __('support.chat.promise', ['hours' => $chatHours]) }}</p>
    </div>
    <span class="badge blue">{{ __('support.chat.badge') }}</span>
  </div>

  <div class="sc-identity" data-chat-identity @if($supportChatUser) hidden @endif>
    <label>{{ __('support.chat.name') }}
      <input type="text" data-chat-name value="{{ $supportChatUser?->name }}" autocomplete="name" maxlength="255">
    </label>
    <label>{{ __('support.chat.email') }}
      <input type="email" data-chat-email value="{{ $supportChatUser?->email }}" autocomplete="email" maxlength="255">
    </label>
    <p class="small sc-identity-hint">{{ __('support.chat.identity_hint') }}</p>
  </div>

  <div class="sc-messages" data-chat-messages role="log" aria-live="polite"></div>
  <div class="sc-empty" data-chat-empty>{{ __('support.chat.empty') }}</div>

  <form class="sc-form" data-chat-form novalidate>
    <label class="sr-only" for="support-chat-input">{{ __('support.chat.placeholder') }}</label>
    <textarea id="support-chat-input" data-chat-input rows="2" maxlength="2000" placeholder="{{ __('support.chat.placeholder') }}"></textarea>
    <button class="btn orange" type="submit" data-chat-send>{{ __('support.chat.send') }}</button>
  </form>
  <p class="sc-error" data-chat-error role="alert" hidden></p>
  <p class="small sc-note">{{ __('support.chat.note') }}</p>
  <noscript><p class="small">{{ __('support.chat.no_js') }}</p></noscript>
</div>
