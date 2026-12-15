<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'es' ? 'es-US' : 'en-US' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#4d148c">
<title>@yield('title', 'Guest Shipping | FedEx')</title>
<meta name="description" content="@yield('description', 'Ship a package as a guest with FedEx Ship Manager. No account needed.')">
<link rel="icon" href="/shippingplus/favicon.ico" type="image/x-icon">
{{-- C8 installable mobile website (PWA) --}}
<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/portal-assets/icons/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="FedEx">
<link rel="stylesheet" href="/shippingplus/styles-GTNUB4Q6.css">
<link rel="stylesheet" href="/portal-assets/guest-shipping.css?v=20261215a">
@stack('styles')
</head>
<body class="guest-chrome">
@include('public.guest-shipping.icons')
<a class="skip-link" href="#main">{{ __('ui.common.nav.skip_to_main_content') }}</a>

{{-- Simplified FedEx header (the real guest-shipping page uses the purple simplified nav, not the marketing mega-menu). --}}
<header class="guest-header">
  <div class="guest-header__masthead">
    <div class="guest-header__inner">
      <a class="guest-header__logo" href="{{ route('portal.track.page') }}" aria-label="FedEx home">
        <img src="/portal-assets/fedex-logo.png?v=20261214b" alt="FedEx" width="88" height="25">
      </a>
      <nav id="guest-primary-nav" class="guest-header__nav" aria-label="FedEx">
        <a href="{{ route('portal.ship.guest.create') }}"@if(request()->routeIs('portal.ship.guest.*')) aria-current="page"@endif>Shipping</a>
        <a href="{{ route('portal.track.page') }}">Tracking</a>
        <a href="{{ \Illuminate\Support\Facades\Route::has('office.home') ? route('office.home') : '/office' }}">Design &amp; Print</a>
        <a href="{{ route('portal.locations.page') }}">Locations</a>
        <a href="{{ route('portal.support.page') }}">Support</a>
      </nav>
      <div class="guest-header__actions">
        <a class="guest-header__signin" href="{{ route('portal.login') }}">
          <span>Sign Up or Log In</span>
          <svg class="fdx-c-icon guest-header__signin-icon" aria-hidden="true" focusable="false"><use href="#circle-user"></use></svg>
        </a>
        <button type="button" class="guest-header__icon-btn" data-guest-search-toggle aria-label="Search FedEx" aria-expanded="false" aria-controls="guest-search-panel">
          <svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#loupe"></use></svg>
        </button>
        <button type="button" class="guest-header__icon-btn guest-header__burger" data-guest-nav-toggle aria-label="Open menu" aria-expanded="false" aria-controls="guest-primary-nav">
          <span class="guest-burger" aria-hidden="true"><span></span><span></span><span></span></span>
        </button>
      </div>
    </div>
    <div class="guest-header__search" id="guest-search-panel" hidden>
      <form class="guest-header__search-form" action="{{ route('portal.search.page') }}" method="GET" role="search">
        <label class="fdx-u-visual-hidden" for="guest-site-search">Search FedEx</label>
        <input type="search" id="guest-site-search" name="q" placeholder="Search" autocomplete="off">
        <button type="submit" class="guest-header__search-submit">Search</button>
        <button type="button" class="guest-header__search-close" data-guest-search-close aria-label="Close search">
          <svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#status_close_small"></use></svg>
        </button>
      </form>
    </div>
  </div>
</header>

{{-- White "FedEx Ship Manager" sub-bar with the feedback (chat bubble) action on the right. --}}
<div class="guest-subbar">
  <div class="guest-subbar__inner">
    <span class="guest-subbar__title">FedEx Ship Manager</span>
    <button type="button" class="guest-subbar__feedback" data-guest-feedback aria-label="Feedback" title="Feedback" aria-expanded="false" aria-controls="guest-feedback-panel">
      <svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#communication_and_devices_message_small"></use></svg>
    </button>
  </div>
  <div class="guest-feedback" id="guest-feedback-panel" role="dialog" aria-label="Feedback" hidden>
    <p class="guest-feedback__title">Share your feedback</p>
    <p class="guest-feedback__text">Tell us about your experience with FedEx Ship Manager, or get help with your shipment.</p>
    <div class="guest-feedback__actions">
      <a class="fdx-c-button fdx-c-button--primary guest-feedback__btn" href="{{ route('portal.support.page') }}"><span class="fdx-c-button__title">Contact support</span></a>
      <button type="button" class="fdx-c-button fdx-c-button--text" data-guest-feedback-close><span class="fdx-c-button__title">Close</span></button>
    </div>
  </div>
</div>

<main id="main" class="guest-chrome__main" tabindex="-1">
  <div class="guest-chrome__messages">
    @if(session('success'))
      <div class="guest-flash guest-flash--ok" role="status">
        <span class="guest-flash__icon" aria-hidden="true"><svg class="fdx-c-icon" focusable="false"><use href="#status_circle_check_small"></use></svg></span>
        <div class="guest-flash__body">{{ session('success') }}</div>
      </div>
    @endif
    @if(session('status'))
      <div class="guest-flash guest-flash--ok" role="status">
        <span class="guest-flash__icon" aria-hidden="true"><svg class="fdx-c-icon" focusable="false"><use href="#status_circle_check_small"></use></svg></span>
        <div class="guest-flash__body">{{ session('status') }}</div>
      </div>
    @endif
    @if(session('error'))
      <div class="guest-flash guest-flash--err" role="alert">
        <span class="guest-flash__icon" aria-hidden="true"><svg class="fdx-c-icon" focusable="false"><use href="#assistance_information_small"></use></svg></span>
        <div class="guest-flash__body">{{ session('error') }}</div>
      </div>
    @endif
    @if($errors->any())
      <div class="guest-flash guest-flash--err" role="alert">
        <span class="guest-flash__icon" aria-hidden="true"><svg class="fdx-c-icon" focusable="false"><use href="#assistance_information_small"></use></svg></span>
        <div class="guest-flash__body">
          <strong>{{ __('ui.public.shell.please_fix_the_following') }}</strong>
          <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
      </div>
    @endif
  </div>
  @yield('content')
</main>

<footer class="guest-footer">
  <div class="guest-footer__toggle-row">
    <button type="button" class="guest-footer__toggle" data-guest-footer-toggle aria-expanded="false" aria-controls="guest-footer-content">
      <span data-footer-toggle-label>Show more about FedEx</span>
      <svg class="fdx-c-icon guest-footer__chevron" aria-hidden="true" focusable="false"><use href="#navigational_chevron_down_small"></use></svg>
    </button>
  </div>
  <div class="guest-footer__content" id="guest-footer-content" hidden>
    <div class="guest-footer__inner">
      <div class="guest-footer__cols">
        <div class="guest-footer__col">
          <h2 class="guest-footer__heading">Our Company</h2>
          <ul>
            <li><a href="{{ route('portal.support.page') }}">About FedEx</a></li>
            <li><a href="{{ route('portal.locations.page') }}">FedEx locations</a></li>
            <li><a href="{{ route('portal.track.page') }}">Track a package</a></li>
          </ul>
        </div>
        <div class="guest-footer__col">
          <h2 class="guest-footer__heading">Shipping</h2>
          <ul>
            <li><a href="/en-us/shipping/ship-manager/login.html">Create a shipment</a></li>
            <li><a href="{{ route('portal.track.page') }}">Tracking</a></li>
            <li><a href="{{ route('portal.locations.page') }}">Find a location</a></li>
          </ul>
        </div>
        <div class="guest-footer__col">
          <h2 class="guest-footer__heading">Support</h2>
          <ul>
            <li><a href="{{ route('portal.support.page') }}">Customer Support</a></li>
            <li><a href="{{ route('portal.search.page') }}">Search FedEx</a></li>
            <li><a href="{{ route('portal.register') }}">Create an account</a></li>
          </ul>
        </div>
        <div class="guest-footer__col">
          <h2 class="guest-footer__heading">Account</h2>
          <ul>
            <li><a href="{{ route('portal.login') }}">Log in</a></li>
            <li><a href="{{ route('portal.register') }}">Sign up</a></li>
            <li><a href="{{ route('portal.ship.guest.create') }}">Guest shipping</a></li>
          </ul>
        </div>
      </div>
      <div class="guest-footer__bottom">
        <p class="guest-footer__copyright">&copy; FedEx 1995&ndash;{{ date('Y') }}. All rights reserved.</p>
        <ul class="guest-footer__legal">
          <li><a href="{{ route('portal.support.page') }}">Customer Support</a></li>
          <li><a href="{{ route('portal.track.page') }}">Track a package</a></li>
          <li><a href="{{ route('portal.locations.page') }}">Find a location</a></li>
        </ul>
      </div>
    </div>
  </div>
</footer>

<script src="/portal-assets/guest-shipping.js?v=20261215a" defer></script>
<script src="/portal-assets/address-autocomplete.js?v=20261215b" defer></script>
<script src="/portal-assets/fedex-bridge.js?v=20261217a" defer></script>
@include('layouts.partials.support-chat-assets')
@php
  $pwaI18n = [
    'install' => __('ship.pwa.install'), 'install_title' => __('ship.pwa.install_title'), 'install_copy' => __('ship.pwa.install_copy'),
    'install_cta' => __('ship.pwa.install_cta'), 'not_now' => __('ship.pwa.not_now'), 'installed' => __('ship.pwa.installed'),
    'online' => __('ship.pwa.online'), 'offline_banner' => __('ship.pwa.offline_banner'), 'offline_last_known' => __('ship.pwa.offline_last_known'),
    'offline_last_number' => __('ship.pwa.offline_last_number'), 'offline_no_status' => __('ship.pwa.offline_no_status'), 'offline_updated' => __('ship.pwa.offline_updated'),
    'offline_retry' => __('ship.pwa.offline_retry'), 'install_note' => __('ship.pwa.install_note'),
  ];
@endphp
<script type="application/json" id="pwa-i18n">{!! json_encode($pwaI18n, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="/portal-assets/pwa.js?v=20261214a" defer></script>
@stack('scripts')
</body>
</html>
