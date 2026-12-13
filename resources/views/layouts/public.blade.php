<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'FedEx')</title>
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base.min.81173de555f45f9b186c5af14b5e3442.css">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base-aem.min.9ced7f1ab0330d5b64423b5131368f70.css">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-dependencies.min.6ef67b4a2125cd92e76e16eabe89393c.css">
<link rel="stylesheet" href="/portal-assets/portal.css">
</head>
<body>
@include('layouts.partials.fedex-header')
@yield('hero')
<div class="wrap">
  @if(session('success'))<div class="flash-ok">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="flash-err"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
  @yield('content')
</div>
<p class="footer-note">{{ \App\Models\Setting::getValue('footer_note', '') }}</p>
@include('layouts.partials.fedex-footer')
<div class="fdx-sjson-c-footer__bottom__wrapper" style="border-top:1px solid #e3e3ea;background:#fff;font-family:FedExSans,Arial,sans-serif"><div style="max-width:1280px;margin:0 auto;padding:18px 22px;display:flex;gap:22px;flex-wrap:wrap;align-items:center"><h3 class="fdx-sjson-c-footer__bottom__title" style="margin:0;font-size:13px;font-weight:600;color:#333">&copy; FedEx 1995-2026</h3><span style="flex:1"></span><a href="https://www.fedex.com/en-us/sitemap.html" style="color:#333;text-decoration:none;font-size:13px">Site Map</a><a href="#" style="color:#333;text-decoration:none;font-size:13px">Your Privacy Choices</a></div></div>
<script src="/portal-assets/fedex-bridge.js?v=6" defer></script>
</body>
</html>
