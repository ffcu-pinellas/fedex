@extends('layouts.shippingplus')
@section('title', __('ship.save_account.title') . ' | FedEx')
@section('description', 'Save your FedEx guest shipment to a free account in one step — no need to re-enter your shipment details.')
@section('content')
@php
    $breakdown = $breakdown ?? null;
    $loginLink = session('login_link');
    $hasExistingAccountError = session('login_link') !== null;
@endphp
<div class="guest-chrome__wrapper guest-account-page">
  <p class="guest-account__back">
    <a href="{{ route('portal.ship.guest.confirmation', $shipment) }}">← {{ __('ship.save_account.cancel') }}</a>
  </p>

  <div class="guest-account__grid">
    <section class="fdx-c-card guest-account__card" aria-labelledby="guest-save-account-title">
      <div class="fdx-c-card__body">
        <h1 class="fdx-c-heading--h1 guest-account__title" id="guest-save-account-title">{{ __('ship.save_account.heading') }}</h1>
        <p class="guest-account__intro">{{ __('ship.save_account.intro') }}</p>

        @if($hasExistingAccountError)
          <div class="guest-account__existing" role="alert" data-testid="existing-account-notice">
            <svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#assistance_information_small"></use></svg>
            <div>
              <p class="guest-account__existing-title">{{ $errors->first('email') ?: __('ship.save_account.existing_account') }}</p>
              <p class="guest-account__existing-copy">{{ __('ship.save_account.login_note') }}</p>
              <a class="fdx-c-button fdx-c-button--primary guest-account__existing-btn" href="{{ $loginLink ?: route('portal.login') }}" data-testid="existing-account-login">
                <span class="fdx-c-button__title">{{ __('ship.save_account.existing_account_link') }}</span>
              </a>
            </div>
          </div>
        @endif

        <form method="POST" action="{{ route('portal.ship.guest.save-account.store') }}" class="guest-account__form" id="guest-save-account-form" novalidate>
          @csrf
          <input type="hidden" name="shipment" value="{{ $shipment->id }}">

          <div class="guest-fields guest-fields--stack">
            @include('public.guest-shipping.field', ['name' => 'name', 'label' => __('ship.save_account.name'), 'value' => old('name', $prefillName ?? ''), 'required' => true, 'testid' => 'save-account-name', 'attrs' => ['autocomplete' => 'name', 'maxlength' => '255']])
            @include('public.guest-shipping.field', ['name' => 'email', 'type' => 'email', 'label' => __('ship.save_account.email'), 'value' => old('email', $prefillEmail ?? ''), 'required' => true, 'testid' => 'save-account-email', 'attrs' => ['autocomplete' => 'email', 'maxlength' => '255']])
            @include('public.guest-shipping.field', ['name' => 'phone', 'type' => 'tel', 'label' => __('ship.save_account.phone'), 'value' => old('phone', $prefillPhone ?? ''), 'testid' => 'save-account-phone', 'attrs' => ['autocomplete' => 'tel', 'inputmode' => 'tel', 'maxlength' => '30']])
            @include('public.guest-shipping.field', ['name' => 'password', 'type' => 'password', 'label' => __('ship.save_account.password'), 'value' => '', 'required' => true, 'hint' => __('ship.save_account.password_hint'), 'testid' => 'save-account-password', 'attrs' => ['autocomplete' => 'new-password', 'minlength' => '8']])
            @include('public.guest-shipping.field', ['name' => 'password_confirmation', 'type' => 'password', 'label' => __('ship.save_account.password_confirm'), 'value' => '', 'required' => true, 'testid' => 'save-account-password-confirm', 'attrs' => ['autocomplete' => 'new-password']])
          </div>

          <div class="guest-account__actions">
            <button type="submit" class="fdx-c-button fdx-c-button--primary guest-account__submit" data-testid="save-account-submit">
              <span class="fdx-c-button__title">{{ __('ship.save_account.submit') }}</span>
            </button>
            <a class="fdx-c-button fdx-c-button--text" href="{{ route('portal.ship.guest.confirmation', $shipment) }}">
              <span class="fdx-c-button__title">{{ __('ui.common.actions.back') }}</span>
            </a>
          </div>
          <p class="guest-hint guest-account__note">{{ __('ship.save_account.secure_note') }}</p>
        </form>
      </div>
    </section>

    <aside class="guest-account__summary" aria-label="{{ __('ship.save_account.summary_label') }}">
      <div class="guest-account__summary-card">
        <p class="guest-account__summary-eyebrow">{{ __('ship.save_account.shipment_label') }}</p>
        <p class="guest-account__summary-tracking">{{ $shipment->tracking_number }}</p>
        <dl class="guest-account__summary-facts">
          <div><dt>{{ __('ship.common.service') }}</dt><dd>{{ $shipment->service->name ?? '—' }}</dd></div>
          <div><dt>{{ __('ship.common.route') }}</dt><dd>{{ $shipment->routeSummary() }}</dd></div>
          <div><dt>{{ __('ship.common.status') }}</dt><dd><span class="badge">{{ $shipment->statusLabel() }}</span></dd></div>
          @if($breakdown)
            <div><dt>{{ __('ship.form.service_base') }}</dt><dd>{{ $breakdown['service_formatted'] }}</dd></div>
            <div><dt>{{ $breakdown['fuel_label'] }}</dt><dd>{{ $breakdown['fuel_surcharge_formatted'] }}</dd></div>
            <div><dt>{{ __('ship.form.other_fees') }}</dt><dd>{{ $breakdown['other_fees_formatted'] }}</dd></div>
          @endif
          <div class="guest-account__summary-total"><dt>{{ __('ui.public.guest-shipping-confirmation.total') }}</dt><dd>${{ number_format((float) $shipment->rate_amount, 2) }}</dd></div>
        </dl>
        <ul class="guest-account__benefits">
          <li>Keep this shipment in your history and track it any time.</li>
          <li>Ship again in seconds with your saved details.</li>
          <li>Get delivery updates by email or SMS.</li>
        </ul>
        <p class="guest-account__summary-login">{{ __('ship.save_account.login_prompt') }} <a href="{{ route('portal.login') }}">{{ __('ship.save_account.login_cta') }}</a></p>
      </div>
    </aside>
  </div>
</div>
@endsection
