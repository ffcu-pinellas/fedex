<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Sign In') — FedEx</title>
<link rel="stylesheet" href="/portal-assets/portal.css">
</head>
<body>
<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-head"><a class="brand" href="/">Fed<span class="ex">Ex</span></a></div>
    @if(session('success'))<div class="flash-ok" style="margin:16px 26px 0">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="flash-err" style="margin:16px 26px 0">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="flash-err" style="margin:16px 26px 0"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @yield('content')
  </div>
</div>
</body>
</html>
