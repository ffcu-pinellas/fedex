@extends('layouts.public')
@section('title', __('ui.public.support.support_fedex'))
@section('hero')
<div class="public-hero"><h1>{{ __('ui.common.nav.customer_support_2') }}</h1><p style="margin:0">{{ __('ui.public.support.check_a_ticket_or_shipment_or_send_us_a_messag') }}</p></div>
@endsection
@section('content')

<div class="card" style="max-width:860px;margin:0 auto 20px">
  <h2 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.public.support.check_your_ticket_or_shipment') }}</h2>
  <p class="small" style="margin-top:0">{{ __('ui.public.support.enter_a_support_ticket_number_for_example') }} <b>{{ __('ui.public.support.c_12') }}</b> {{ __('ui.public.support.or_just') }} <b>12</b>{{ __('ui.public.support.or_a_12_digit_tracking_number') }}</p>
  <form id="support-lookup-form" data-bridge-ignore style="display:flex;gap:10px;flex-wrap:wrap">
    <input type="text" id="support-lookup-input" placeholder="{{ __('ui.public.support.ticket_or_tracking_number') }}" style="flex:1;min-width:240px" autocomplete="off">
    <button class="btn" type="submit">{{ __('ui.common.actions.look_up') }}</button>
  </form>
  <div id="support-lookup-result" style="margin-top:16px"></div>
</div>

<div class="frow" style="max-width:1100px;margin:0 auto">
  <div class="card">
    <h2 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.public.support.send_us_a_message_or_file_a_complaint') }}</h2>
    <p class="small" style="margin-top:0">{{ __('ui.public.support.missing_or_damaged_package_delivery_problem_bi') }}</p>
    <form method="POST" action="{{ route('portal.support.ticket') }}">
      @csrf
      <input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">
      <label class="f">{{ __('ui.public.office_print-products.your_name') }}</label><input type="text" name="name" value="{{ old('name', auth()->user()?->name) }}" required>
      <label class="f">{{ __('ui.common.fields.email') }}</label><input type="email" name="email" value="{{ old('email', auth()->user()?->email) }}" required>
      <label class="f">{{ __('ui.public.support.tracking_number_if_relevant') }}</label><input type="text" name="tracking_number" value="{{ old('tracking_number') }}">
      <label class="f">{{ __('ui.common.fields.subject') }}</label><input type="text" name="subject" value="{{ old('subject') }}" placeholder="{{ __('ui.public.support.e_g_package_never_arrived') }}" required>
      <label class="f">{{ __('ui.common.fields.priority') }}</label><select name="priority"><option value="normal">{{ __('ui.common.status.normal') }}</option><option value="low">{{ __('ui.common.status.low') }}</option><option value="high">{{ __('ui.common.status.high') }}</option><option value="urgent">{{ __('ui.common.status.urgent') }}</option></select>
      <label class="f">{{ __('ui.common.fields.message') }}</label><textarea name="message" rows="6" placeholder="{{ __('ui.public.support.tell_us_what_happened') }}" required>{{ old('message') }}</textarea>
      <button class="btn orange" style="margin-top:16px" type="submit">{{ __('ui.common.actions.send_to_support') }}</button>
    </form>
  </div>
  <div class="card">
    <h2 style="margin-top:0;color:var(--purple-dark)">{{ __('ui.common.nav.quick_help') }}</h2>
    <p>📦 <a href="/portal/track">{{ __('ui.common.nav.track_a_package') }}</a></p>
    <p>💲 <a href="/portal/ship">{{ __('ui.public.support.rates_ship') }}</a></p>
    <p>📍 <a href="/portal/locations">{{ __('ui.common.nav.find_a_location') }}</a></p>
    <p>🧾 <a href="/portal/claims">{{ __('ui.public.support.file_a_claim_damaged_lost') }}</a></p>
    <p class="small">{{ __('ui.public.locations.phone') }} {{ \App\Models\Setting::getValue('support_phone', '1-800-463-3339') }}<br>{{ __('ui.public.support.email') }} {{ \App\Models\Setting::getValue('support_email', 'support@fedex.local') }}</p>
    @auth
      <p class="small">{{ __('ui.public.support.signed_in_manage_conversations_under') }} <a href="{{ route('user.tickets.index') }}">{{ __('ui.common.nav.my_support_tickets_2') }}</a>.</p>
    @endauth
  </div>
</div>

<script>
document.getElementById('support-lookup-form').addEventListener('submit', function (e) {
  e.preventDefault();
  var q = document.getElementById('support-lookup-input').value.trim();
  var host = document.getElementById('support-lookup-result');
  if (!q) { host.innerHTML = '<p class="small">{{ __('ui.public.support.enter_a_ticket_or_tracking_number_first') }}</p>'; return; }
  host.innerHTML = '<p class="small">{{ __('ui.public.support.looking_up') }} <b>' + q.replace(/</g, '&lt;') + '</b>…</p>';
  fetch('/portal/support/lookup?format=json&q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json'}})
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
          html += '<p style="margin-top:10px"><a href="/portal/track?number=' + encodeURIComponent(j.shipment.tracking_number) + '">See full tracking details</a></p>';
        }
        if (j.kind === 'ticket' && j.ticket) {
          html += '<p style="margin-top:10px"><a href="/portal/support/lookup?q=C-' + j.ticket.id + '">Open this ticket</a></p>';
        }
      } else {
        html += '<h3 style="margin:0 0 6px">Nothing found for that number</h3><p style="margin:0">' + String(j.message || 'Please check the number and try again.').replace(/</g, '&lt;') + '</p>';
      }
      html += '</div>';
      host.innerHTML = html;
    })
    .catch(function (err) {
      host.innerHTML = '<div class="flash-err" role="alert"><b>Something went wrong while loading your support ticket.</b> Please try again. If it keeps failing, contact support with the number you entered.<br><span class="small">' + String(err && err.message ? err.message : err).replace(/</g, '&lt;') + '</span></div>';
    });
});
</script>
@endsection
