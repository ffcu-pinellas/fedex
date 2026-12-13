@extends('layouts.portal')
@section('title', 'My account')
@section('content')
<h1 class="page">{{ __('fedex.account_title') }}</h1>
<p class="subtitle">{{ __('fedex.account_subtitle') }}</p>

<div class="card">
    <h2 style="margin-top:0">{{ __('fedex.delivery_manager') }}</h2>
    <form method="POST" action="{{ route('portal.account.delivery') }}">
        @csrf
        <label class="f">{{ __('fedex.delivery_instructions') }}</label>
        <textarea name="delivery_instructions" rows="3" placeholder="e.g. Leave at front door, ring bell twice">{{ old('delivery_instructions', $user->delivery_instructions) }}</textarea>
        <label class="f"><input type="checkbox" name="remote_sign_default" value="1" {{ $user->remote_sign_default ? 'checked' : '' }}> {{ __('fedex.remote_sign_default') }}</label>
        <div class="frow">
            <div><label class="f">{{ __('fedex.vacation_start') }}</label><input type="date" name="vacation_start" value="{{ old('vacation_start', optional($user->vacation_start)->format('Y-m-d')) }}"></div>
            <div><label class="f">{{ __('fedex.vacation_end') }}</label><input type="date" name="vacation_end" value="{{ old('vacation_end', optional($user->vacation_end)->format('Y-m-d')) }}"></div>
        </div>
        <button class="btn orange" style="margin-top:12px">{{ __('fedex.save_delivery') }}</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('fedex.language') }}</h2>
    <form method="POST" action="{{ route('portal.account.locale') }}" style="display:flex;gap:10px;align-items:end">
        @csrf
        <div><label class="f">{{ __('fedex.preferred_language') }}</label>
            <select name="locale">
                <option value="en" {{ $user->preferred_locale === 'en' ? 'selected' : '' }}>English</option>
                <option value="es" {{ $user->preferred_locale === 'es' ? 'selected' : '' }}>Español</option>
            </select></div>
        <button class="btn">{{ __('fedex.save_language') }}</button>
    </form>
    <p class="small">{{ __('fedex.language_note') }}</p>
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('fedex.quick_links') }}</h2>
    <p>
        <a class="btn light sm" href="{{ route('portal.security') }}">{{ __('fedex.security_passkeys') }}</a>
        <a class="btn light sm" href="{{ route('portal.notifications.index') }}">{{ __('fedex.notifications') }}</a>
        <a class="btn light sm" href="{{ route('user.addresses.index') }}">{{ __('fedex.address_book') }}</a>
        <a class="btn light sm" href="{{ route('user.documents.index') }}">{{ __('fedex.document_vault') }}</a>
    </p>
</div>
@endsection
