@extends('layouts.public')
@section('title', 'Support | FedEx')
@section('hero')
<div class="public-hero"><h1>Customer Support</h1><p style="margin:0">We reply to every request — usually same business day.</p></div>
@endsection
@section('content')
<div class="frow">
  <div class="card">
    <h2 style="margin-top:0;color:var(--purple-dark)">Send us a message</h2>
    <form method="POST" action="{{ route('portal.support.ticket') }}">
      @csrf
      <input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">
      <label class="f">Your name *</label><input type="text" name="name" value="{{ old('name', auth()->user()?->name) }}" required>
      <label class="f">Email *</label><input type="email" name="email" value="{{ old('email', auth()->user()?->email) }}" required>
      <label class="f">Tracking number (if relevant)</label><input type="text" name="tracking_number" value="{{ old('tracking_number') }}">
      <label class="f">Subject *</label><input type="text" name="subject" value="{{ old('subject') }}" required>
      <label class="f">Message *</label><textarea name="message" rows="5" required>{{ old('message') }}</textarea>
      <label class="f">Priority</label><select name="priority"><option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option><option value="urgent">Urgent</option></select>
      <button class="btn orange" style="margin-top:16px" type="submit">Send Request</button>
    </form>
  </div>
  <div class="card">
    <h2 style="margin-top:0;color:var(--purple-dark)">Quick help</h2>
    <p>💬 Use the <b>Support</b> button (bottom-right) — our assistant can track a package, show rates and find locations instantly.</p>
    <p>📦 <a href="/portal/track">Track a package</a></p>
    <p>💲 <a href="/portal/ship">Rates &amp; Ship</a></p>
    <p>📍 <a href="/portal/locations">Find a location</a></p>
    <p class="small">Phone: {{ \App\Models\Setting::getValue('support_phone', '1-800-463-3339') }}<br>Email: {{ \App\Models\Setting::getValue('support_email', 'support@fedex.local') }}</p>
  </div>
</div>
@endsection
