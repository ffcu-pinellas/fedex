<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'FedEx')</title>
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base.min.81173de555f45f9b186c5af14b5e3442.css">
<link rel="stylesheet" href="/portal-assets/portal.css">
</head>
<body>
<header class="topbar">
  <a class="brand" href="/">Fed<span class="ex">Ex</span></a>
  <nav style="display:flex;gap:16px;flex-wrap:wrap">
    <a style="color:var(--purple);text-decoration:none;font-weight:600" href="/portal/track">Track</a>
    <a style="color:var(--purple);text-decoration:none;font-weight:600" href="/portal/ship">Rate &amp; Ship</a>
    <a style="color:var(--purple);text-decoration:none;font-weight:600" href="/portal/locations">Locations</a>
    <a style="color:var(--purple);text-decoration:none;font-weight:600" href="/portal/support">Support</a>
  </nav>
  <div style="margin-left:auto">
    @auth
      <a class="btn light sm" href="{{ auth()->user()->dashboardPath() }}">My Dashboard</a>
    @else
      <a class="btn orange sm" href="{{ route('portal.login') }}">Sign Up / Log In</a>
    @endauth
  </div>
</header>
@yield('hero')
<div class="wrap">
  @if(session('success'))<div class="flash-ok">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="flash-err"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
  @yield('content')
</div>
<p class="footer-note">{{ \App\Models\Setting::getValue('footer_note', '') }}</p>
<script src="/portal-assets/fedex-bridge.js?v=5" defer></script>
</body>
</html>
