<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'es' ? 'es-US' : 'en-US' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#4d148c">
<title>@yield('title', 'FedEx')</title>
<meta name="description" content="@yield('description', 'Track packages, rate and ship, find FedEx locations and get customer support.')">
{{-- C8 installable mobile website (PWA): manifest, home-screen icon, standalone chrome, pwa.js runtime. --}}
<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/portal-assets/icons/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="FedEx">
<link rel="icon" href="/portal-assets/fedex-logo.png?v=20261214b" type="image/png">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base.min.81173de555f45f9b186c5af14b5e3442.css">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base-aem.min.9ced7f1ab0330d5b64423b5131368f70.css">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-dependencies.min.6ef67b4a2125cd92e76e16eabe89393c.css">
<link rel="stylesheet" href="/portal-assets/portal.css?v=20261215b">
<link rel="stylesheet" href="/portal-assets/support-chat.css?v=20261214a">
@stack('styles')
</head>
<body>
<a class="skip-link" href="#main">{{ __('ui.common.nav.skip_to_main_content') }}</a>
@include('layouts.partials.fedex-header')
@yield('hero')
<main id="main" tabindex="-1">
  <div class="wrap">
    @if(session('success'))<div class="flash-ok" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="flash-err" role="alert">{{ session('error') }}</div>@endif
    @if($errors->any())
      <div class="flash-err" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    @yield('content')
  </div>
  <p class="footer-note">{{ \App\Models\Setting::getValue('footer_note', '') }}</p>
</main>
@include('layouts.partials.fedex-footer')
@include('layouts.partials.fedex-footer-bottom')
@include('layouts.partials.language-switcher')
<script src="/portal-assets/fedex-bridge.js?v=20261216b" defer></script>
<script src="/portal-assets/portal.js?v=20261214b" defer></script>
@php
  // Two-way support chat bootstrap: identity, endpoints, promise hours and copy
  // for support-chat.js (support page widget + floating Ava "Talk to support" panel).
  $supportChatUser = auth()->user();
  $supportChatConfig = [
    'user' => $supportChatUser ? ['name' => $supportChatUser->name, 'email' => $supportChatUser->email] : null,
    'responseHours' => \App\Models\SupportTicket::responseHours(),
    'tracking' => mb_substr((string) (request()->query('tracking') ?: request()->query('number') ?: ''), 0, 40),
    'endpoints' => [
      'state' => url('/portal/support/chat/state'),
      'send' => url('/portal/support/chat/send'),
      'poll' => url('/portal/support/chat/poll'),
      'ticket' => url('/portal/support/ticket'),
    ],
    'csrf' => csrf_token(),
    'token' => (string) (session('support_chat_token') ?: ''),
    'i18n' => ['chat' => trans('support.chat'), 'contact' => trans('support.contact')],
  ];
@endphp
<script type="application/json" id="support-chat-config">{!! json_encode($supportChatConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="/portal-assets/support-chat.js?v=20261214a" defer></script>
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
