@extends('layouts.public')
@section('title', __('ui.public.support.support_fedex'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('hero')
<div class="public-hero"><h1>{{ __('ui.common.nav.customer_support_2') }}</h1><p style="margin:0">{{ __('ui.public.support.check_a_ticket_or_shipment_or_send_us_a_messag') }}</p></div>
@endsection
@section('content')
@php
  $supportHours = \App\Models\SupportTicket::responseHours();
  $claimsHours = \App\Models\Claim::responseHours();
  $paymentNote = \App\Models\Claim::paymentNote();

  $qTracking = trim((string) request('tracking', ''));
  $qClaimRaw = trim((string) request('claim', ''));
  $qClaim = '';
  if ($qClaimRaw !== '') {
      $qClaim = preg_match('/^CL-/i', $qClaimRaw) ? strtoupper($qClaimRaw) : 'CL-' . (int) preg_replace('/\D/', '', $qClaimRaw);
  }
  $qSubject = trim((string) request('subject', ''));
  if ($qSubject === '' && $qClaim !== '') {
      $qSubject = __('claims.ticket.subject_claim', ['ref' => $qClaim]);
  }
  if ($qSubject === '' && $qTracking !== '') {
      $qSubject = __('claims.ticket.subject_tracking', ['tracking' => $qTracking]);
  }
  // A guest who just filed a claim can continue about that claim without retyping the tracking number.
  if ($qTracking === '' && $qClaim !== '' && session('guest_claim_' . (int) preg_replace('/\D/', '', $qClaim))) {
      $claimForPrefill = \App\Models\Claim::find((int) preg_replace('/\D/', '', $qClaim));
      if ($claimForPrefill && $claimForPrefill->tracking_number) {
          $qTracking = $claimForPrefill->tracking_number;
      }
  }
  $qName = trim((string) request('name', auth()->user()?->name ?? ''));
  $qEmail = trim((string) request('email', auth()->user()?->email ?? ''));
  $qMessage = trim((string) request('message', ''));
  $signedInUrl = route('user.tickets.create', array_filter([
      'tracking' => $qTracking,
      'subject' => $qSubject,
      'claim' => $qClaim,
  ], fn ($v) => $v !== null && $v !== ''));

  $replace = [':claims_hours' => (string) $claimsHours, ':support_hours' => (string) $supportHours, ':payment_note' => $paymentNote];
  $faqs = [];
  for ($i = 1; $i <= 5; $i++) {
      $q = __('claims.support.faq.q' . $i);
      $a = __('claims.support.faq.a' . $i);
      if ($q === 'claims.support.faq.q' . $i) {
          continue;
      }
      $a = str_replace(array_keys($replace), array_values($replace), $a);
      $faqs[] = ['q' => $q, 'a' => $a];
  }
@endphp

<div class="card" style="max-width:960px;margin:0 auto 20px">
  <h2 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.public.support.check_your_ticket_or_shipment') }}</h2>
  <p class="small" style="margin-top:0">{{ __('ui.public.support.enter_a_support_ticket_number_for_example') }} <b>{{ __('ui.public.support.c_12') }}</b> {{ __('ui.public.support.or_just') }} <b>12</b>{{ __('ui.public.support.or_a_12_digit_tracking_number') }}</p>
  <form id="support-lookup-form" data-bridge-ignore style="display:flex;gap:10px;flex-wrap:wrap">
    <input type="text" id="support-lookup-input" placeholder="{{ __('ui.public.support.ticket_or_tracking_number') }}" style="flex:1;min-width:240px" autocomplete="off">
    <button class="btn" type="submit">{{ __('ui.common.actions.look_up') }}</button>
  </form>
  <div id="support-lookup-result" style="margin-top:16px"></div>
</div>

{{-- Support chat lives in the FedEx Assistant panel (floating bot), not as an
     in-page card. Use the "Chat with support" buttons on this page or the
     assistant button to open it. --}}

<div class="card support-faq-card" style="max-width:960px;margin:0 auto 20px">
  <div class="support-faq-head">
    <div>
      <h2 style="margin:0;color:var(--purple-dark)">{{ __('claims.support.faq_heading') }}</h2>
      <p class="small" style="margin:6px 0 0">{{ __('claims.support.faq_sub') }}</p>
    </div>
    <div class="support-faq-search">
      <label class="sr-only" for="support-faq-search">{{ __('claims.support.faq_search_label') }}</label>
      <input id="support-faq-search" type="search" placeholder="{{ __('claims.support.faq_search_placeholder') }}" autocomplete="off" aria-controls="support-faq-list">
    </div>
  </div>
  <div id="support-faq-list" class="support-faq-list">
    @foreach($faqs as $faq)
      @php $haystack = mb_strtolower($faq['q'] . ' ' . strip_tags($faq['a'])); @endphp
      <details class="help-q support-faq-item" data-faq-item data-faq="{{ $haystack }}">
        <summary>{{ $faq['q'] }}</summary>
        <div class="help-a">{!! $faq['a'] !!}</div>
      </details>
    @endforeach
  </div>
  <p id="support-faq-empty" class="small" hidden>{{ __('claims.support.faq_none') }}</p>
</div>

<div class="frow" style="max-width:1100px;margin:0 auto;align-items:start">
  <div class="card support-contact-card">
    @auth
      <h2 style="margin-top:0;color:var(--purple-dark)">{{ __('claims.support.signed_in_heading') }}</h2>
      <p class="small" style="margin-top:0">{{ __('claims.support.signed_in_as', ['name' => auth()->user()->name, 'email' => auth()->user()->email]) }}</p>
      <p>{{ __('claims.support.signed_in_hint') }}</p>
      @if($qClaim !== '' || $qTracking !== '')
        <p class="claim-ref-line">
          @if($qClaim !== '')<span class="badge amber">{{ __('claims.support.claim_prefill', ['ref' => $qClaim]) }}</span>@endif
          @if($qTracking !== '')<span class="badge blue">{{ __('claims.support.tracking_prefill', ['tracking' => $qTracking]) }}</span>@endif
        </p>
      @endif
      <div class="claim-promise claim-promise-inline" role="note">
        <span class="claim-promise-dot" aria-hidden="true"></span>
        <div><b>{{ __('claims.promise', ['hours' => $supportHours]) }}</b> <span>{{ __('claims.support.contact_promise_note') }}</span></div>
      </div>
      <div class="claim-actions">
        <a class="btn orange" href="{{ $signedInUrl }}">{{ __('claims.support.open_ticket') }}</a>
        <a class="btn light" href="{{ route('user.tickets.index') }}">{{ __('claims.support.my_tickets') }}</a>
        <button type="button" class="btn light" data-support-chat-open>{{ __('support.chat.open') }}</button>
      </div>
      {{-- Always-available message form, prefilled with the signed-in customer's name + email. --}}
      <div style="margin-top:18px">
        @include('public.partials.support-contact-form', [
            'prefill' => ['name' => $qName, 'email' => $qEmail, 'subject' => $qSubject, 'tracking_number' => $qTracking, 'message' => $qMessage],
            'heading' => __('support.contact.send_message'),
            'honeypotName' => 'company_website',
            'idPrefix' => 'account-support-contact',
        ])
      </div>
    @else
      <h2 style="margin-top:0;color:var(--purple-dark)">{{ __('claims.support.contact_heading') }}</h2>
      <p class="small" style="margin-top:0">{{ __('claims.support.contact_sub', ['hours' => $supportHours]) }}</p>
      <div class="claim-promise claim-promise-inline" role="note">
        <span class="claim-promise-dot" aria-hidden="true"></span>
        <div><b>{{ __('claims.promise', ['hours' => $supportHours]) }}</b> <span>{{ __('claims.support.contact_promise_note') }}</span></div>
      </div>
      <form method="POST" action="{{ route('portal.support.ticket') }}">
        @csrf
        <input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">
        <label class="f" for="support-name">{{ __('ui.public.office_print-products.your_name') }}</label>
        <input id="support-name" type="text" name="name" value="{{ old('name', $qName) }}" autocomplete="name" required>
        <label class="f" for="support-email">{{ __('ui.common.fields.email') }}</label>
        <input id="support-email" type="email" name="email" value="{{ old('email', $qEmail) }}" autocomplete="email" required>
        <label class="f" for="support-tracking">{{ __('ui.public.support.tracking_number_if_relevant') }}</label>
        <input id="support-tracking" type="text" name="tracking_number" value="{{ old('tracking_number', $qTracking) }}" inputmode="numeric" autocomplete="off">
        <label class="f" for="support-subject">{{ __('ui.common.fields.subject') }}</label>
        <input id="support-subject" type="text" name="subject" value="{{ old('subject', $qSubject) }}" placeholder="{{ __('ui.public.support.e_g_package_never_arrived') }}" required>
        <label class="f" for="support-priority">{{ __('ui.common.fields.priority') }}</label>
        <select id="support-priority" name="priority">
          <option value="normal" {{ old('priority', 'normal') === 'normal' ? 'selected' : '' }}>{{ __('ui.common.status.normal') }}</option>
          <option value="low" {{ old('priority') === 'low' ? 'selected' : '' }}>{{ __('ui.common.status.low') }}</option>
          <option value="high" {{ old('priority') === 'high' ? 'selected' : '' }}>{{ __('ui.common.status.high') }}</option>
          <option value="urgent" {{ old('priority') === 'urgent' ? 'selected' : '' }}>{{ __('ui.common.status.urgent') }}</option>
        </select>
        <label class="f" for="support-message">{{ __('ui.common.fields.message') }}</label>
        <textarea id="support-message" name="message" rows="5" placeholder="{{ __('ui.public.support.tell_us_what_happened') }}" required>{{ old('message', $qMessage) }}</textarea>
        @if($qClaim !== '')
          <p class="small" style="margin-top:8px">{{ __('claims.support.claim_prefill', ['ref' => $qClaim]) }} — {{ __('claims.support.claim_prefill_hint') }}</p>
        @endif
        <button class="btn orange" style="margin-top:16px" type="submit">{{ __('ui.common.actions.send_to_support') }}</button>
      </form>
      <p style="margin-top:12px"><button type="button" class="btn light" data-support-chat-open>{{ __('support.chat.open') }}</button></p>
      <p class="small" style="margin-top:12px">{!! __('claims.support.guest_sign_in') !!}</p>
    @endauth
  </div>

  <div class="card">
    <h2 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.common.nav.quick_help') }}</h2>
    <p><a href="/portal/track">{{ __('ui.common.nav.track_a_package') }}</a></p>
    <p><a href="/portal/claims">{{ __('ui.public.support.file_a_claim_damaged_lost') }}</a> <span class="small">· {{ __('claims.promise', ['hours' => $claimsHours]) }}</span></p>
    @auth
      <p><a href="{{ route('user.claims.index') }}">{{ __('claims.index.title') }}</a></p>
      <p><a href="{{ route('user.tickets.index') }}">{{ __('claims.tickets.my_title') }}</a></p>
    @endauth
    <p><a href="/portal/ship">{{ __('ui.public.support.rates_ship') }}</a></p>
    <p><a href="/portal/locations">{{ __('ui.common.nav.find_a_location') }}</a></p>
    <p><button type="button" class="btn light sm" data-support-chat-open>{{ __('support.chat.open') }}</button></p>
    <p class="small">{{ __('claims.support.claims_promise_note', ['hours' => $claimsHours]) }}</p>
    <p class="small">{{ __('ui.public.locations.phone') }} {{ \App\Models\Setting::getValue('support_phone', '1-800-463-3339') }}<br>{{ __('ui.public.support.email') }} {{ \App\Models\Setting::getValue('support_email', 'support@fedex.local') }}</p>
  </div>
</div>

<script>
(function () {
  var form = document.getElementById('support-lookup-form');
  var input = document.getElementById('support-lookup-input');
  var host = document.getElementById('support-lookup-result');
  if (!form || !input || !host) return;
  var msgEmpty = @json(__('ui.public.support.enter_a_ticket_or_tracking_number_first'));
  var msgLooking = @json(__('ui.public.support.looking_up'));
  var msgError = @json(__('claims.support.lookup_error'));
  var msgNoneTitle = @json(__('claims.support.lookup_none_title'));
  var msgSeeTracking = @json(__('claims.support.lookup_see_tracking'));
  var msgOpenTicket = @json(__('claims.support.lookup_open_ticket'));
  var msgContact = @json(__('support.contact.heading'));

  // Lookup failure: show the inline contact form right in the result area so
  // the visitor can contact support immediately (prefilled with the query).
  function showInlineContact(query) {
    if (window.FedexSupportChat && typeof window.FedexSupportChat.showContactForm === 'function') {
      window.FedexSupportChat.showContactForm(host, { query: query, fromLookup: true });
      return;
    }
    var fallback = document.createElement('p');
    fallback.style.marginTop = '12px';
    var a = document.createElement('a');
    a.className = 'btn';
    a.href = '/portal/support';
    a.setAttribute('data-support-chat-open', '1');
    a.textContent = msgContact;
    fallback.appendChild(a);
    host.appendChild(fallback);
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var q = input.value.trim();
    if (!q) { host.innerHTML = '<p class="small">' + msgEmpty + '</p>'; return; }
    host.innerHTML = '<p class="small">' + msgLooking + ' <b>' + q.replace(/</g, '&lt;') + '</b>…</p>';
    fetch('/portal/support/lookup?format=json&q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
      .then(function (r) {
        var ct = (r.headers.get('content-type') || '').toLowerCase();
        if (!r.ok || ct.indexOf('json') === -1) {
          throw new Error('Lookup service returned HTTP ' + r.status + ' without JSON.');
        }
        return r.json();
      })
      .then(function (j) {
        var html = '<div style="background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:18px 20px">';
        if (j.found) {
          html += '<h3 style="margin:0 0 6px;color:#4d148c">' + String(j.title).replace(/</g, '&lt;') + ' — ' + String(j.status).replace(/</g, '&lt;') + '</h3>';
          (j.lines || []).forEach(function (l) { html += '<p style="margin:4px 0">' + String(l).replace(/</g, '&lt;') + '</p>'; });
          if (j.kind === 'tracking' && j.shipment) {
            html += '<p style="margin-top:10px"><a href="/portal/track?number=' + encodeURIComponent(j.shipment.tracking_number) + '">' + msgSeeTracking + '</a></p>';
          }
          if (j.kind === 'ticket' && j.ticket) {
            html += '<p style="margin-top:10px"><a href="/portal/support/lookup?q=C-' + j.ticket.id + '">' + msgOpenTicket + '</a></p>';
          }
        } else {
          html += '<h3 style="margin:0 0 6px">' + msgNoneTitle + '</h3><p style="margin:0">' + String(j.message || msgEmpty).replace(/</g, '&lt;') + '</p>';
        }
        html += '</div>';
        host.innerHTML = html;
        if (!j.found) {
          showInlineContact(q);
        }
      })
      .catch(function (err) {
        host.innerHTML = '<div class="flash-err" role="alert"><b>' + msgError + '</b><br><span class="small">' + String(err && err.message ? err.message : err).replace(/</g, '&lt;') + '</span></div>';
        showInlineContact(q);
      });
  });

  // Searchable FAQ: filters the short answers locally (no network).
  var search = document.getElementById('support-faq-search');
  var items = Array.prototype.slice.call(document.querySelectorAll('[data-faq-item]'));
  var empty = document.getElementById('support-faq-empty');
  if (search) {
    var filter = function () {
      var q = search.value.trim().toLowerCase();
      var shown = 0;
      items.forEach(function (el) {
        var match = q === '' || (el.getAttribute('data-faq') || '').indexOf(q) !== -1;
        el.hidden = !match;
        if (match) shown++;
      });
      if (empty) empty.hidden = shown !== 0;
    };
    search.addEventListener('input', filter);
    search.addEventListener('search', filter);
  }
})();
</script>
@endsection
