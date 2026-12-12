@extends('layouts.portal')
@section('title', 'My account')
@section('content')
<h1 class="page">My account &amp; delivery preferences</h1>
<p class="subtitle">Defaults applied to new shipments. Per-shipment overrides live on each shipment page.</p>

<div class="card">
    <h2 style="margin-top:0">Delivery Manager preferences</h2>
    <form method="POST" action="{{ route('portal.account.delivery') }}">
        @csrf
        <label class="f">Delivery instructions</label>
        <textarea name="delivery_instructions" rows="3" placeholder="e.g. Leave at front door, ring bell twice">{{ old('delivery_instructions', $user->delivery_instructions) }}</textarea>
        <label class="f"><input type="checkbox" name="remote_sign_default" value="1" {{ $user->remote_sign_default ? 'checked' : '' }}> Remote signature release by default</label>
        <div class="frow">
            <div><label class="f">Vacation hold start</label><input type="date" name="vacation_start" value="{{ old('vacation_start', optional($user->vacation_start)->format('Y-m-d')) }}"></div>
            <div><label class="f">Vacation hold end</label><input type="date" name="vacation_end" value="{{ old('vacation_end', optional($user->vacation_end)->format('Y-m-d')) }}"></div>
        </div>
        <button class="btn orange" style="margin-top:12px">Save delivery preferences</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">Language</h2>
    <form method="POST" action="{{ route('portal.account.locale') }}" style="display:flex;gap:10px;align-items:end">
        @csrf
        <div><label class="f">Preferred language</label>
            <select name="locale">
                <option value="en" {{ $user->preferred_locale === 'en' ? 'selected' : '' }}>English</option>
                <option value="es" {{ $user->preferred_locale === 'es' ? 'selected' : '' }}>Español</option>
            </select></div>
        <button class="btn">Save language</button>
    </form>
    <p class="small">Account chrome currently renders in English; your preference is stored and applied to locale-aware strings.</p>
</div>

<div class="card">
    <h2 style="margin-top:0">Quick links</h2>
    <p>
        <a class="btn light sm" href="{{ route('portal.security') }}">Sign-in security &amp; passkeys</a>
        <a class="btn light sm" href="{{ route('portal.notifications.index') }}">Notifications</a>
        <a class="btn light sm" href="{{ route('user.addresses.index') }}">Address book</a>
        <a class="btn light sm" href="{{ route('user.documents.index') }}">Document vault</a>
    </p>
</div>
@endsection
