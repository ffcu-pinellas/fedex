<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'es' ? 'es-US' : 'en-US' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#4D148C">
<title>@yield('title', 'FedEx')</title>
<meta name="description" content="@yield('description', 'Track packages, rate and ship, find FedEx locations and get customer support.')">
<link rel="icon" href="/portal-assets/fedex-logo.png?v=20261214b" type="image/png">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base.min.81173de555f45f9b186c5af14b5e3442.css">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base-aem.min.9ced7f1ab0330d5b64423b5131368f70.css">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-dependencies.min.6ef67b4a2125cd92e76e16eabe89393c.css">
<link rel="stylesheet" href="/portal-assets/portal.css?v=20261214b">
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
<script src="/portal-assets/fedex-bridge.js?v=20261214b" defer></script>
<script src="/portal-assets/portal.js?v=20261214b" defer></script>
@stack('scripts')
</body>
</html>
