@php $user = auth()->user(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'FedEx') — Portal</title>
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base.min.81173de555f45f9b186c5af14b5e3442.css">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base-aem.min.9ced7f1ab0330d5b64423b5131368f70.css">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-dependencies.min.6ef67b4a2125cd92e76e16eabe89393c.css">
<link rel="stylesheet" href="/portal-assets/portal.css">
</head>
<body>
@include('layouts.partials.fedex-header')
<div class="crumbbar">
  <a href="{{ $user->dashboardPath() }}">Home</a>
  <span class="sep">›</span>
  <span class="cur">@yield('title', 'Dashboard')</span>
  <span class="clock" id="portal-clock"></span>
  <span style="color:#fff;font-weight:600">{{ $user->name }} · {{ ucwords(str_replace('_',' ', $user->role)) }}</span>
  <form method="POST" action="{{ route('portal.logout') }}" style="display:inline">
    @csrf
    <button type="submit" style="background:#ff6200;border:0;color:#fff;font-weight:700;padding:6px 14px;border-radius:999px;cursor:pointer;font-family:inherit">Sign out</button>
  </form>
</div>
<div class="layout">
  <nav class="sidebar">
    @if($user->isAdmin())
      <div class="side-title">Admin</div>
      <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">Dashboard</a>
      <a href="{{ route('admin.tracking.index') }}" class="{{ request()->is('portal/admin/tracking-numbers*') ? 'active' : '' }}">Tracking Numbers</a>
      <a href="{{ route('admin.shipments.index') }}" class="{{ request()->is('portal/admin/shipments*') ? 'active' : '' }}">Shipments</a>
      <a href="{{ route('admin.locations.index') }}" class="{{ request()->is('portal/admin/locations*') ? 'active' : '' }}">Locations</a>
      <a href="{{ route('admin.services.index') }}" class="{{ request()->is('portal/admin/services*') ? 'active' : '' }}">Services &amp; Rates</a>
      <a href="{{ route('admin.users.index') }}" class="{{ request()->is('portal/admin/users*') ? 'active' : '' }}">Users &amp; Staff</a>
      <a href="{{ route('admin.tickets.index') }}" class="{{ request()->is('portal/admin/tickets*') ? 'active' : '' }}">Support Tickets</a>
      @if($user->isSuperAdmin())
      <a href="{{ route('admin.settings.index') }}" class="{{ request()->is('portal/admin/settings*') ? 'active' : '' }}">Settings</a>
      @endif
      <a href="{{ route('admin.audit.index') }}" class="{{ request()->is('portal/admin/audit-log*') ? 'active' : '' }}">Audit Log</a>
    @elseif($user->isOfficer())
      <div class="side-title">Officer</div>
      <a href="{{ route('officer.dashboard') }}" class="{{ request()->routeIs('officer.dashboard') ? 'active' : '' }}">Dashboard</a>
      <a href="{{ route('officer.shipments.index') }}" class="{{ request()->is('portal/officer/shipments*') ? 'active' : '' }}">Assigned Shipments</a>
    @else
      <div class="side-title">My FedEx</div>
      <a href="{{ route('user.dashboard') }}" class="{{ request()->routeIs('user.dashboard') ? 'active' : '' }}">Dashboard</a>
      <a href="{{ route('portal.ship.create') }}">Rate &amp; Ship</a>
      <a href="{{ route('user.shipments.index') }}" class="{{ request()->is('portal/user/shipments*') ? 'active' : '' }}">My Shipments</a>
    @endif
    <div class="side-title" style="margin-top:14px">Services</div>
    <a href="/portal/track">Track a Package</a>
    <a href="/portal/locations">Locations</a>
    <a href="/portal/support">Support</a>
    <a href="/">FedEx Home</a>
  </nav>
  <main class="main">
    @if(session('success'))<div class="flash-ok">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="flash-err">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="flash-err"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @yield('content')
    <p class="footer-note">{{ \App\Models\Setting::getValue('footer_note', '') }}</p>
  </main>
</div>
{{-- No marketing footer in portal app shell: dashboards are applications, not public pages.
     The fxg header above stays for navigation/search/sign-out consistency. --}}
<script src="/portal-assets/fedex-bridge.js?v=6" defer></script>
<script>(function(){var c=document.getElementById('portal-clock');if(!c)return;function t(){c.textContent=new Date().toLocaleString('en-US',{weekday:'short',month:'short',day:'numeric',hour:'numeric',minute:'2-digit'});}t();setInterval(t,30000);})();</script>
@stack('scripts')
</body>
</html>
