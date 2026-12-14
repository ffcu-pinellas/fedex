@extends('layouts.portal')
@section('title', __('ui.common.nav.my_account'))
@section('content')
@php
  $methods = $user->mfaMethods();
  $vacationActive = $user->vacation_start && $user->vacation_end
      && now()->between($user->vacation_start, $user->vacation_end);
  $vacationUpcoming = $user->vacation_start && $user->vacation_start->isFuture();
@endphp
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.account_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.account_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('portal.security') }}">{{ __('fedex.security_passkeys') }}</a>
  </div>
</div>

@if($vacationActive)
  <div class="notice warn" role="status"><b>{{ __('fedex.vacation_active') }}</b> — {{ __('fedex.vacation_active_hint') }} ({{ $user->vacation_start->format('M j') }} – {{ $user->vacation_end->format('M j, Y') }})</div>
@elseif($vacationUpcoming)
  <div class="notice info" role="status"><b>{{ __('fedex.vacation_upcoming') }}</b> — {{ $user->vacation_start->format('M j') }} – {{ $user->vacation_end->format('M j, Y') }}</div>
@endif

<div class="frow" style="align-items:start">
  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.delivery_manager') }}</h2>
    <p class="small" style="margin-top:0">{{ __('fedex.delivery_manager_hint') }}</p>
    <form method="POST" action="{{ route('portal.account.delivery') }}">
      @csrf
      <label class="f" for="delivery-instructions">{{ __('fedex.standing_instructions') }}</label>
      <textarea id="delivery-instructions" name="delivery_instructions" rows="3" placeholder="{{ __('fedex.instructions_placeholder') }}">{{ old('delivery_instructions', $user->delivery_instructions) }}</textarea>
      @error('delivery_instructions')<div class="form-error">{{ $message }}</div>@enderror

      <label class="f" for="remote-sign" style="display:flex;align-items:center;gap:9px;margin-top:18px;font-weight:500">
        <input id="remote-sign" type="checkbox" name="remote_sign_default" value="1" {{ $user->remote_sign_default ? 'checked' : '' }}>
        <span>{{ __('fedex.remote_sign_default') }}</span>
      </label>
      <p class="small" style="margin:4px 0 0 27px">{{ __('fedex.remote_sign_hint') }}</p>

      <h3 class="section-title">{{ __('fedex.vacation_hold') }}</h3>
      <div class="frow">
        <div>
          <label class="f" for="vacation-start">{{ __('fedex.vacation_start') }}</label>
          <input id="vacation-start" type="date" name="vacation_start" value="{{ old('vacation_start', optional($user->vacation_start)->format('Y-m-d')) }}">
        </div>
        <div>
          <label class="f" for="vacation-end">{{ __('fedex.vacation_end') }}</label>
          <input id="vacation-end" type="date" name="vacation_end" value="{{ old('vacation_end', optional($user->vacation_end)->format('Y-m-d')) }}">
        </div>
      </div>
      @error('vacation_end')<div class="form-error">{{ $message }}</div>@enderror
      <div style="margin-top:16px"><button class="btn orange" type="submit">{{ __('fedex.save_delivery') }}</button></div>
    </form>
  </div>

  <div class="stack" style="display:grid;gap:20px">
    <div class="card">
      <h2 style="margin-top:0">{{ __('fedex.profile') }}</h2>
      <form method="POST" action="{{ route('portal.account.profile') }}">
        @csrf
        <div class="frow">
          <div>
            <label class="f" for="profile-name">{{ __('fedex.name') }}</label>
            <input id="profile-name" type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="120">
          </div>
          <div>
            <label class="f" for="profile-phone">{{ __('fedex.phone') }}</label>
            <input id="profile-phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="32">
          </div>
        </div>
        <label class="f" for="profile-email">{{ __('fedex.email') }}</label>
        <input id="profile-email" type="email" value="{{ $user->email }}" disabled>
        <p class="small" style="margin-top:6px">{{ __('fedex.profile_email_note') }}</p>
        <div style="margin-top:12px"><button class="btn" type="submit">{{ __('fedex.save_profile') }}</button></div>
      </form>
      <hr>
      <dl class="kv">
        <div><dt>{{ __('fedex.member_since') }}</dt><dd>{{ $user->created_at?->format('M j, Y') }}</dd></div>
        <div><dt>{{ __('fedex.role') }}</dt><dd><span class="badge">{{ ucwords(str_replace('_',' ', $user->role)) }}</span></dd></div>
      </dl>
    </div>

    <div class="card">
      <h2 style="margin-top:0">{{ __('fedex.language') }}</h2>
      <form method="POST" action="{{ route('portal.account.locale') }}" class="inline-form" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
        @csrf
        <div style="flex:1;min-width:150px">
          <label class="f" for="locale">{{ __('fedex.preferred_language') }}</label>
          <select id="locale" name="locale">
            <option value="en" {{ $user->preferred_locale === 'en' ? 'selected' : '' }}>{{ __('ui.user.account.english') }}</option>
            <option value="es" {{ $user->preferred_locale === 'es' ? 'selected' : '' }}>{{ __('ui.user.account.espanol') }}</option>
          </select>
        </div>
        <button class="btn" type="submit">{{ __('fedex.save_language') }}</button>
      </form>
      <p class="small">{{ __('fedex.language_note') }}</p>
    </div>

    <div class="card">
      <h2 style="margin-top:0">{{ __('fedex.sign_in_security') }}</h2>
      @forelse($methods as $method)
        <span class="badge green">{{ ucfirst($method) }}</span>
      @empty
        <p class="small" style="margin:0">{{ __('fedex.no_mfa_methods') }}</p>
      @endforelse
      <div style="margin-top:14px">
        <a class="btn light sm" href="{{ route('portal.security') }}">{{ __('fedex.manage_security') }}</a>
        <a class="btn light sm" href="{{ route('portal.notifications.index') }}">{{ __('fedex.notification_prefs') }}</a>
      </div>
    </div>
  </div>
</div>

<div class="card">
  <h2 style="margin-top:0">{{ __('fedex.quick_links') }}</h2>
  <div class="btn-group">
    <a class="btn light sm" href="{{ route('user.addresses.index') }}">{{ __('fedex.address_book') }}</a>
    <a class="btn light sm" href="{{ route('user.templates.index') }}">{{ __('fedex.shipment_templates') }}</a>
    <a class="btn light sm" href="{{ route('user.documents.index') }}">{{ __('fedex.document_vault') }}</a>
    <a class="btn light sm" href="{{ route('user.claims.index') }}">{{ __('fedex.my_claims') }}</a>
    <a class="btn light sm" href="{{ route('user.tickets.index') }}">{{ __('fedex.my_support_tickets') }}</a>
  </div>
</div>
@endsection
