<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#4d148c">
<title>@yield('title', 'Log In') — FedEx</title>
<link rel="stylesheet" href="/portal-assets/portal.css">
</head>
<body class="auth-body">
<header class="auth-header">
  <a class="brand" href="/">Fed<span class="ex">Ex</span></a>
  <nav class="auth-nav" aria-label="Primary">
    <a href="/portal/ship">Shipping</a>
    <a href="/portal/track">Tracking</a>
    <a href="/en-us/design-print.html">Design &amp; Print</a>
    <a href="/portal/locations">Locations</a>
    <a href="/portal/support">Support</a>
    @auth
      <a class="auth-nav-cta" href="{{ auth()->user()->dashboardPath() }}">My Dashboard</a>
    @else
      <a class="auth-nav-cta" href="{{ url('/secure-login/en-us') }}">Sign Up or Log In</a>
    @endauth
  </nav>
</header>
@if(!empty($mode) && in_array($mode, ['admin', 'staff'], true))
<div class="mode-banner">
  @if($mode === 'admin') Administrator sign-in — {{ url('/admin/login') }} · Restricted access for FedEx operations administrators.
  @else Staff sign-in — {{ url('/staff/login') }} · Restricted access for FedEx officers and staff.
  @endif
</div>
@endif
<main class="auth-main">
  @if(session('success'))<div class="flash-ok">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="flash-err">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="flash-err"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
  @yield('content')
</main>
<footer class="auth-footer">
  <div class="auth-footer-links">
    <a href="/portal/track">Track</a>
    <a href="/portal/locations">Locations</a>
    <a href="/portal/support">Support</a>
    <a href="/portal/ship">Rates &amp; Ship</a>
    <a href="/register">Register</a>
    <a href="{{ url('/secure-login/en-us') }}">Log In</a>
  </div>
  <div class="auth-footer-meta">
    <span>© {{ date('Y') }} FedEx. All rights reserved.</span>
    <span><a href="/portal/support">Terms of Use</a> · <a href="/portal/support">Privacy Policy</a> · <a href="/portal/support">Cookie Preferences</a></span>
  </div>
</footer>
<script src="/portal-assets/fedex-bridge.js?v=3" defer></script>
@stack('scripts')
</body>
</html>
