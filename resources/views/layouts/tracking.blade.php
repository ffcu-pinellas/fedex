<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'es' ? 'es-US' : 'en-US' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#4D148C">
<title>@yield('title', 'Tracking Your Shipment or Packages | FedEx')</title>
<meta name="description" content="@yield('description', 'Track FedEx packages: enter a tracking number to see delivery status, estimated delivery and the full travel history.')">
<link rel="icon" href="/portal-assets/fedex-logo.png?v=20261215" type="image/png">
{{-- PWA hooks (manifest + icons + registration served locally by the PWA feature). --}}
<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/portal-assets/icons/icon-192.png">
{{-- Simplified FedEx tracking chrome (fdx-sjson-*), same build the FedEx tracking app ships. --}}
<link rel="stylesheet" href="/etc/clientlibs/fedex/commoncore-min.css">
<link rel="stylesheet" href="/simplifiedhf/css/common-core_SHF.css">
{{-- FedEx design kit (fdx-c-* components + fdx-o-grid). --}}
<link rel="stylesheet" href="/portal-assets/fedex-login/styles.css?v=20261215">
{{-- FedEx detailed-tracking components (travel history, shipment facts, phase3 hero). --}}
<link rel="stylesheet" href="/wtrk/track/styles-U2SS66QN.css">
{{-- Local bridge + simplified-chrome/results shell rules. --}}
<link rel="stylesheet" href="/portal-assets/tracking.css?v=20261221">
<link rel="stylesheet" href="/portal-assets/tracking-landing.css?v=20261216">
@stack('styles')
</head>
<body class="page basicpage trk-app @yield('body_class')">
@include('public.tracking.icons')
@include('layouts.partials.tracking-header')
<main id="main" class="trk-main" tabindex="-1">
  <div class="wrap">
    @yield('content')
  </div>
</main>
@include('layouts.partials.tracking-footer')
<script src="/portal-assets/tracking.js?v=20261221" defer></script>
<script src="/portal-assets/tracking-landing.js?v=20261217" defer></script>
<script src="/portal-assets/fedex-bridge.js?v=20261217a" defer></script>
@include('layouts.partials.support-chat-assets')
<script src="/portal-assets/pwa.js" defer></script>
@stack('scripts')
</body>
</html>
