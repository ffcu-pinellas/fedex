@php
  $prefill = $prefill ?? [];
  $fromLookup = $fromLookup ?? false;
  $query = $query ?? '';
  $hours = \App\Models\SupportTicket::responseHours();
  $idPrefix = $idPrefix ?? 'support-contact';
  $honeypotName = $honeypotName ?? 'website';
  $heading = $heading ?? __('support.contact.heading');
  $pName = (string) ($prefill['name'] ?? auth()->user()?->name ?? '');
  $pEmail = (string) ($prefill['email'] ?? auth()->user()?->email ?? '');
  $pSubject = (string) ($prefill['subject'] ?? '');
  $pTracking = (string) ($prefill['tracking_number'] ?? '');
  $pMessage = (string) ($prefill['message'] ?? '');
@endphp
{{-- Server-rendered inline contact form for support lookup failures. The
     /portal/support lookup renders the same form via support-chat.js. --}}
<div class="sc-contact" data-sc-contact>
  <h3>{{ $heading }}</h3>
  <p class="sc-contact-intro">
    @if($fromLookup && $query !== '')
      {{ __('support.contact.from_lookup', ['query' => $query]) }}
    @endif
    {{ __('support.contact.intro', ['hours' => $hours]) }}
  </p>
  <form class="sc-contact-form" method="POST" action="{{ route('portal.support.ticket') }}">
    @csrf
    <input type="text" name="{{ $honeypotName }}" class="sc-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
    <div class="sc-contact-row">
      <label for="{{ $idPrefix }}-name">{{ __('support.contact.name') }}
        <input id="{{ $idPrefix }}-name" type="text" name="name" value="{{ old('name', $pName) }}" autocomplete="name" required maxlength="255">
      </label>
      <label for="{{ $idPrefix }}-email">{{ __('support.contact.email') }}
        <input id="{{ $idPrefix }}-email" type="email" name="email" value="{{ old('email', $pEmail) }}" autocomplete="email" required maxlength="255">
      </label>
    </div>
    <label for="{{ $idPrefix }}-subject">{{ __('support.contact.subject') }}
      <input id="{{ $idPrefix }}-subject" type="text" name="subject" value="{{ old('subject', $pSubject) }}" required maxlength="255">
    </label>
    <label for="{{ $idPrefix }}-tracking">{{ __('support.contact.tracking') }}
      <input id="{{ $idPrefix }}-tracking" type="text" name="tracking_number" value="{{ old('tracking_number', $pTracking) }}" inputmode="numeric" autocomplete="off" maxlength="40">
    </label>
    <label for="{{ $idPrefix }}-message">{{ __('support.contact.message') }}
      <textarea id="{{ $idPrefix }}-message" name="message" rows="4" placeholder="{{ __('support.contact.message_placeholder') }}" required maxlength="5000">{{ old('message', $pMessage) }}</textarea>
    </label>
    <div class="sc-contact-actions">
      <button class="btn orange" type="submit" data-sc-contact-submit>{{ __('support.contact.submit') }}</button>
    </div>
  </form>
</div>
