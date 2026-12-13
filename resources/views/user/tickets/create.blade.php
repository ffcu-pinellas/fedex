@extends('layouts.portal')
@section('title', 'New support ticket')
@section('content')
<h1 class="page">New support ticket</h1>
<p class="subtitle">Tell us what happened. Our support team replies in this conversation — you'll also get an email notification.</p>

<div class="card" style="max-width:760px">
<form method="POST" action="{{ route('user.tickets.store') }}">
    @csrf
    <label class="f">Subject *</label>
    <input type="text" name="subject" value="{{ old('subject') }}" placeholder="e.g. Missing package, damaged box, wrong delivery address" required>

    <label class="f">Tracking number (if this is about a shipment)</label>
    <input type="text" name="tracking_number" value="{{ old('tracking_number', $tracking) }}" placeholder="12-digit tracking number">

    <label class="f">Priority</label>
    <select name="priority">
        <option value="normal" {{ old('priority') === 'normal' ? 'selected' : '' }}>Normal</option>
        <option value="low" {{ old('priority') === 'low' ? 'selected' : '' }}>Low</option>
        <option value="high" {{ old('priority') === 'high' ? 'selected' : '' }}>High</option>
        <option value="urgent" {{ old('priority') === 'urgent' ? 'selected' : '' }}>Urgent</option>
    </select>

    <label class="f">Message *</label>
    <textarea name="message" rows="6" placeholder="Describe the problem, what you expected, and anything we should know…" required>{{ old('message') }}</textarea>

    <div style="display:flex;gap:10px;margin-top:18px;flex-wrap:wrap">
        <button class="btn orange" type="submit">Send to support</button>
        <a class="btn light" href="{{ route('user.tickets.index') }}">Back to my tickets</a>
    </div>
</form>
</div>
@endsection
