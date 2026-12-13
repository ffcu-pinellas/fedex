@extends('layouts.public')
@section('title', 'Support | FedEx')
@section('hero')
<div class="public-hero"><h1>Customer Support</h1><p style="margin:0">Check a ticket or shipment, or send us a message — a person on our team replies to every request.</p></div>
@endsection
@section('content')

<div class="card" style="max-width:860px;margin:0 auto 20px">
  <h2 style="margin-top:0;color:var(--purple-dark)">Check your ticket or shipment</h2>
  <p class="small" style="margin-top:0">Enter a support ticket number (for example <b>C-12</b> or just <b>12</b>), or a 12-digit tracking number.</p>
  <form id="support-lookup-form" style="display:flex;gap:10px;flex-wrap:wrap">
    <input type="text" id="support-lookup-input" placeholder="Ticket or tracking number" style="flex:1;min-width:240px" autocomplete="off">
    <button class="btn" type="submit">Look up</button>
  </form>
  <div id="support-lookup-result" style="margin-top:16px"></div>
</div>

<div class="frow" style="max-width:1100px;margin:0 auto">
  <div class="card">
    <h2 style="margin-top:0;color:var(--purple-dark)">Send us a message or file a complaint</h2>
    <p class="small" style="margin-top:0">Missing or damaged package, delivery problem, billing question — tell us here. You will receive a ticket number, and our team will reply to your email.</p>
    <form method="POST" action="{{ route('portal.support.ticket') }}">
      @csrf
      <input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">
      <label class="f">Your name *</label><input type="text" name="name" value="{{ old('name', auth()->user()?->name) }}" required>
      <label class="f">Email *</label><input type="email" name="email" value="{{ old('email', auth()->user()?->email) }}" required>
      <label class="f">Tracking number (if relevant)</label><input type="text" name="tracking_number" value="{{ old('tracking_number') }}">
      <label class="f">Subject *</label><input type="text" name="subject" value="{{ old('subject') }}" placeholder="e.g. Package never arrived" required>
      <label class="f">Priority</label><select name="priority"><option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option><option value="urgent">Urgent</option></select>
      <label class="f">Message *</label><textarea name="message" rows="6" placeholder="Tell us what happened…" required>{{ old('message') }}</textarea>
      <button class="btn orange" style="margin-top:16px" type="submit">Send to support</button>
    </form>
  </div>
  <div class="card">
    <h2 style="margin-top:0;color:var(--purple-dark)">Quick help</h2>
    <p>📦 <a href="/portal/track">Track a package</a></p>
    <p>💲 <a href="/portal/ship">Rates &amp; Ship</a></p>
    <p>📍 <a href="/portal/locations">Find a location</a></p>
    <p>🧾 <a href="/portal/claims">File a claim (damaged / lost)</a></p>
    <p class="small">Phone: {{ \App\Models\Setting::getValue('support_phone', '1-800-463-3339') }}<br>Email: {{ \App\Models\Setting::getValue('support_email', 'support@fedex.local') }}</p>
    @auth
      <p class="small">Signed in? Manage conversations under <a href="{{ route('user.tickets.index') }}">My Support Tickets</a>.</p>
    @endauth
  </div>
</div>

<script>
document.getElementById('support-lookup-form').addEventListener('submit', function (e) {
  e.preventDefault();
  var q = document.getElementById('support-lookup-input').value.trim();
  var host = document.getElementById('support-lookup-result');
  if (!q) { host.innerHTML = '<p class="small">Enter a ticket or tracking number first.</p>'; return; }
  host.innerHTML = '<p class="small">Looking up <b>' + q.replace(/</g, '&lt;') + '</b>…</p>';
  fetch('/portal/support/lookup?format=json&q=' + encodeURIComponent(q))
    .then(function (r) { return r.json(); })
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
    .catch(function () {
      host.innerHTML = '<p>We could not complete the lookup right now. Please try again in a moment.</p>';
    });
});
</script>
@endsection
