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
</header>
<main class="auth-main">
  @if(session('success'))<div class="flash-ok">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="flash-err">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="flash-err"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
  @yield('content')
</main>
<footer class="auth-footer">
  <a href="/portal/track">Track</a>·<a href="/portal/locations">Locations</a>·<a href="/portal/support">Support</a>·<a href="/portal/ship">Rates &amp; Ship</a>
  <div style="margin-top:8px">© {{ date('Y') }} FedEx. All rights reserved.</div>
</footer>
</body>
</html>
