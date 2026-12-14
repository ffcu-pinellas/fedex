<!DOCTYPE html>
<html lang="en-US">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#4D148C">
<title>@yield('title', 'Guest shipping | FedEx')</title>
<meta name="description" content="@yield('description', 'Ship a package as a guest with FedEx Ship Manager. No account needed.')">
<link rel="icon" href="/shippingplus/favicon.ico" type="image/x-icon">
<link rel="stylesheet" href="/shippingplus/styles-GTNUB4Q6.css">
<link rel="stylesheet" href="/portal-assets/guest-shipping.css">
@stack('styles')
</head>
<body class="guest-chrome">
<a class="skip-link" href="#main">{{ __('ui.common.nav.skip_to_main_content') }}</a>

<header class="guest-chrome__header">
  <div class="guest-chrome__masthead">
    <div class="guest-chrome__wrapper guest-chrome__masthead-row">
      <a class="guest-chrome__logo" href="/en-us/home.html" aria-label="{{ __('ui.public.shell.fedex_home') }}">
        <img src="/content/dam/fedex-com/logos/logo.png" alt="FedEx" width="134" height="40">
      </a>
      <nav class="guest-chrome__utility" aria-label="FedEx">
        <a href="{{ route('portal.track.page') }}">{{ __('ui.common.actions.track') }}</a>
        <a href="{{ route('portal.locations.page') }}">{{ __('ui.common.nav.locations') }}</a>
        <a href="{{ route('portal.support.page') }}">{{ __('ui.common.nav.support') }}</a>
        <a class="guest-chrome__login" href="{{ route('portal.login') }}">{{ __('ui.common.actions.log_in') }}</a>
      </nav>
    </div>
  </div>
  <div class="guest-chrome__subnav">
    <div class="guest-chrome__wrapper guest-chrome__subnav-row">
      <span class="guest-chrome__subnav-title">{{ $shipManagerTitle ?? __('ui.public.shell.guest_shipping') }}</span>
      <a class="guest-chrome__subnav-help" href="{{ route('portal.support.page') }}">{{ __('ui.public.shell.help') }}</a>
    </div>
  </div>
</header>

<main id="main" class="guest-chrome__main" tabindex="-1">
  <div class="guest-chrome__messages">
    @if(session('success'))<div class="guest-flash guest-flash--ok" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="guest-flash guest-flash--err" role="alert">{{ session('error') }}</div>@endif
    @if($errors->any())
      <div class="guest-flash guest-flash--err" role="alert">
        <strong>{{ __('ui.public.shell.please_fix_the_following') }}</strong>
        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
      </div>
    @endif
  </div>
  @yield('content')
</main>

<footer class="guest-chrome__footer">
  <div class="guest-chrome__wrapper guest-chrome__footer-row">
    <ul class="guest-chrome__footer-links">
      <li><a href="{{ route('portal.support.page') }}">{{ __('ui.common.nav.customer_support_2') }}</a></li>
      <li><a href="{{ route('portal.track.page') }}">{{ __('ui.common.nav.track_a_package') }}</a></li>
      <li><a href="{{ route('portal.locations.page') }}">{{ __('ui.common.nav.find_a_location') }}</a></li>
      <li><a href="{{ route('portal.register') }}">{{ __('ui.common.actions.create_an_account_2') }}</a></li>
    </ul>
    <p class="guest-chrome__copyright">&copy; FedEx 1995&ndash;{{ date('Y') }}. All rights reserved.</p>
  </div>
</footer>

@stack('scripts')
</body>
</html>
