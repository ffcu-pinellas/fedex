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
<script src="/portal-assets/fedex-bridge.js?v=6" defer></script>
</body>
</html>
