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
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#4D148C">
<link rel="apple-touch-icon" href="/portal-assets/fedex-logo.png">
</head>
<body>
@include('layouts.partials.fedex-header')
<div class="crumbbar">
  <a href="{{ $user->dashboardPath() }}">Home</a>
  <span class="sep">›</span>
  <span class="cur">@yield('title', 'Dashboard')</span>
  <span class="clock" id="portal-clock"></span>
  @php $unread = $user->notifications()->whereNull('read_at')->count(); @endphp
  <a href="{{ route('portal.notifications.index') }}" style="color:#fff;font-weight:600">Notifications @if($unread)<span style="background:#ff6200;border-radius:999px;padding:0 7px;font-size:12px">{{ $unread }}</span>@endif</a>
  <form method="POST" action="{{ route('portal.account.locale') }}" style="display:inline">
    @csrf
    <select name="locale" onchange="this.form.submit()" style="padding:4px 6px;border-radius:4px;border:0;font-family:inherit" aria-label="Language">
      <option value="en" {{ session('locale', $user->preferred_locale ?? 'en') === 'en' ? 'selected' : '' }}>EN</option>
      <option value="es" {{ session('locale', $user->preferred_locale ?? 'en') === 'es' ? 'selected' : '' }}>ES</option>
    </select>
  </form>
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
      <a href="{{ route('admin.email-templates.index') }}" class="{{ request()->is('portal/admin/email-templates*') ? 'active' : '' }}">Email Templates</a>
      <a href="{{ route('admin.jobs.index') }}" class="{{ request()->is('portal/admin/scheduled-jobs*') ? 'active' : '' }}">Scheduled Jobs</a>
      <a href="{{ route('admin.backups.index') }}" class="{{ request()->is('portal/admin/backups*') ? 'active' : '' }}">Backups</a>
      <a href="{{ route('admin.deleted-accounts.index') }}" class="{{ request()->is('portal/admin/deleted-accounts*') ? 'active' : '' }}">Deleted Accounts</a>
      @if($user->isSuperAdmin())
      <a href="{{ route('admin.permissions.index') }}" class="{{ request()->is('portal/admin/permissions*') ? 'active' : '' }}">Permissions</a>
      @endif
      @if($user->isSuperAdmin())
      <a href="{{ route('admin.settings.index') }}" class="{{ request()->is('portal/admin/settings*') ? 'active' : '' }}">Settings</a>
      @endif
      <a href="{{ route('admin.audit.index') }}" class="{{ request()->is('portal/admin/audit-log*') ? 'active' : '' }}">Audit Log</a>
    @elseif($user->isOfficer())
      <div class="side-title">Officer</div>
      <a href="{{ route('officer.dashboard') }}" class="{{ request()->routeIs('officer.dashboard') ? 'active' : '' }}">Dashboard</a>
      <a href="{{ route('officer.board') }}" class="{{ request()->is('portal/officer/board*') ? 'active' : '' }}">Dispatch Board</a>
      <a href="{{ route('officer.shipments.index') }}" class="{{ request()->is('portal/officer/shipments*') ? 'active' : '' }}">Assigned Shipments</a>
      <a href="{{ route('officer.tickets.index') }}" class="{{ request()->is('portal/officer/tickets*') ? 'active' : '' }}">Support Tickets</a>
      <a href="{{ route('officer.documents.index') }}" class="{{ request()->is('portal/officer/documents*') ? 'active' : '' }}">Document Review</a>
    @else
      <div class="side-title">My FedEx</div>
      <a href="{{ route('user.dashboard') }}" class="{{ request()->routeIs('user.dashboard') ? 'active' : '' }}">Dashboard</a>
      <a href="{{ route('portal.ship.create') }}">Rate &amp; Ship</a>
      <a href="{{ route('user.shipments.index') }}" class="{{ request()->is('portal/user/shipments*') ? 'active' : '' }}">My Shipments</a>
      <a href="{{ route('user.incoming') }}" class="{{ request()->is('portal/user/incoming*') ? 'active' : '' }}">Incoming Shipments</a>
      <a href="{{ route('user.addresses.index') }}" class="{{ request()->is('portal/user/addresses*') ? 'active' : '' }}">Address Book</a>
      <a href="{{ route('user.templates.index') }}" class="{{ request()->is('portal/user/templates*') ? 'active' : '' }}">Shipment Templates</a>
      <a href="{{ route('user.documents.index') }}" class="{{ request()->is('portal/user/documents*') ? 'active' : '' }}">My Documents</a>
      <a href="{{ route('user.tickets.index') }}" class="{{ request()->is('portal/user/tickets*') ? 'active' : '' }}">My Support Tickets</a>
      <a href="{{ route('portal.account') }}" class="{{ request()->is('portal/account*') ? 'active' : '' }}">My Account</a>
    @endif
    <div class="side-title" style="margin-top:14px">Services</div>
    <a href="{{ route('portal.security') }}" class="{{ request()->is('portal/security*') ? 'active' : '' }}">Sign-in Security</a>
    <a href="/portal/track">Track a Package</a>
    <a href="/portal/locations">Locations</a>
    <a href="/portal/support">Support</a>
    <a href="/">FedEx Home</a>
  </nav>
  <main class="main">
    @if(session('impersonator_id'))
    <div class="flash-err" style="display:flex;justify-content:space-between;align-items:center;gap:12px">
      <span>Impersonation active — you are viewing as <b>{{ $user->name }}</b> ({{ $user->email }}), signed in by {{ session('impersonator_name') }}.</span>
      <form method="POST" action="{{ route('portal.impersonate.stop') }}">@csrf<button class="btn sm light" type="submit">Stop impersonation</button></form>
    </div>
    @endif
    @if(session('success'))<div class="flash-ok">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="flash-err">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="flash-err"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @yield('content')
    <p class="footer-note">{{ \App\Models\Setting::getValue('footer_note', '') }}</p>
  </main>
</div>
{{-- No marketing footer in portal app shell: dashboards are applications, not public pages.
     The fxg header above stays for navigation/search/sign-out consistency. --}}
<script src="/portal-assets/fedex-bridge.js?v=7" defer></script>
<script>(function(){var c=document.getElementById('portal-clock');if(!c)return;function t(){c.textContent=new Date().toLocaleString('en-US',{weekday:'short',month:'short',day:'numeric',hour:'numeric',minute:'2-digit'});}t();setInterval(t,30000);})();</script>
@stack('scripts')
<script>if('serviceWorker' in navigator){window.addEventListener('load',function(){navigator.serviceWorker.register('/sw.js').catch(function(){});});}</script>
</body>
</html>
