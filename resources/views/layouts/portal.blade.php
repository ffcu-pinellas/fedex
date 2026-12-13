@php $user = auth()->user(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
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
    <button type="submit" style="background:#ff6200;border:0;color:#fff;font-weight:700;padding:6px 14px;border-radius:999px;cursor:pointer;font-family:inherit">{{ __('fedex.sign_out') }}</button>
  </form>
</div>
<div class="layout">
  <nav class="sidebar">
    @if($user->isAdmin())
      <div class="side-title">Admin</div>
      <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">{{ __('fedex.dashboard') }}</a>
      <a href="{{ route('admin.tracking.index') }}" class="{{ request()->is('portal/admin/tracking-numbers*') ? 'active' : '' }}">{{ __('fedex.tracking_numbers') }}</a>
      <a href="{{ route('admin.shipments.index') }}" class="{{ request()->is('portal/admin/shipments*') ? 'active' : '' }}">{{ __('fedex.shipments') }}</a>
      <a href="{{ route('admin.locations.index') }}" class="{{ request()->is('portal/admin/locations*') ? 'active' : '' }}">{{ __('fedex.locations') }}</a>
      <a href="{{ route('admin.services.index') }}" class="{{ request()->is('portal/admin/services*') ? 'active' : '' }}">{{ __('fedex.services_rates') }}</a>
      <a href="{{ route('admin.users.index') }}" class="{{ request()->is('portal/admin/users*') ? 'active' : '' }}">{{ __('fedex.users_staff') }}</a>
      <a href="{{ route('admin.tickets.index') }}" class="{{ request()->is('portal/admin/tickets*') ? 'active' : '' }}">{{ __('fedex.support_tickets') }}</a>
      <a href="{{ route('admin.claims.index') }}" class="{{ request()->is('portal/admin/claims*') ? 'active' : '' }}">{{ __('fedex.claims') }}</a>
      <a href="{{ route('admin.payments.index') }}" class="{{ request()->is('portal/admin/payments*') ? 'active' : '' }}">{{ __('fedex.payments') }}</a>
      <a href="{{ route('staff.dashboard') }}" class="{{ request()->is('portal/staff*') ? 'active' : '' }}">{{ __('fedex.staff_portal') }}</a>
      <a href="{{ route('admin.telegram.setup') }}" class="{{ request()->is('portal/admin/telegram*') ? 'active' : '' }}">{{ __('fedex.telegram_setup') }}</a>
      <a href="{{ route('admin.email-templates.index') }}" class="{{ request()->is('portal/admin/email-templates*') ? 'active' : '' }}">{{ __('fedex.email_templates') }}</a>
      <a href="{{ route('admin.jobs.index') }}" class="{{ request()->is('portal/admin/scheduled-jobs*') ? 'active' : '' }}">{{ __('fedex.scheduled_jobs') }}</a>
      <a href="{{ route('admin.backups.index') }}" class="{{ request()->is('portal/admin/backups*') ? 'active' : '' }}">{{ __('fedex.backups') }}</a>
      <a href="{{ route('admin.deleted-accounts.index') }}" class="{{ request()->is('portal/admin/deleted-accounts*') ? 'active' : '' }}">{{ __('fedex.deleted_accounts') }}</a>
      @if($user->isSuperAdmin())
      <a href="{{ route('admin.permissions.index') }}" class="{{ request()->is('portal/admin/permissions*') ? 'active' : '' }}">{{ __('fedex.permissions') }}</a>
      @endif
      @if($user->isSuperAdmin())
      <a href="{{ route('admin.settings.index') }}" class="{{ request()->is('portal/admin/settings*') ? 'active' : '' }}">{{ __('fedex.settings') }}</a>
      @endif
      <a href="{{ route('admin.audit.index') }}" class="{{ request()->is('portal/admin/audit-log*') ? 'active' : '' }}">{{ __('fedex.audit_log') }}</a>
    @elseif($user->isOfficer())
      <div class="side-title">{{ __('fedex.officer') }}</div>
      <a href="{{ route('officer.dashboard') }}" class="{{ request()->routeIs('officer.dashboard') ? 'active' : '' }}">{{ __('fedex.dashboard') }}</a>
      <a href="{{ route('officer.board') }}" class="{{ request()->is('portal/officer/board*') ? 'active' : '' }}">{{ __('fedex.dispatch_board') }}</a>
      <a href="{{ route('officer.shipments.index') }}" class="{{ request()->is('portal/officer/shipments*') ? 'active' : '' }}">{{ __('fedex.assigned_shipments') }}</a>
      <a href="{{ route('officer.tickets.index') }}" class="{{ request()->is('portal/officer/tickets*') ? 'active' : '' }}">{{ __('fedex.support_tickets') }}</a>
      <a href="{{ route('officer.documents.index') }}" class="{{ request()->is('portal/officer/documents*') ? 'active' : '' }}">{{ __('fedex.document_review') }}</a>
      <a href="{{ route('staff.dashboard') }}" class="{{ request()->is('portal/staff*') ? 'active' : '' }}">{{ __('fedex.staff_portal') }}</a>
    @else
      <div class="side-title">{{ __('fedex.my_fedex') }}</div>
      <a href="{{ route('user.dashboard') }}" class="{{ request()->routeIs('user.dashboard') ? 'active' : '' }}">{{ __('fedex.dashboard') }}</a>
      <a href="{{ route('portal.ship.create') }}">{{ __('fedex.rate_ship') }}</a>
      <a href="{{ route('user.shipments.index') }}" class="{{ request()->is('portal/user/shipments*') ? 'active' : '' }}">{{ __('fedex.my_shipments') }}</a>
      <a href="{{ route('user.incoming') }}" class="{{ request()->is('portal/user/incoming*') ? 'active' : '' }}">{{ __('fedex.incoming_shipments') }}</a>
      <a href="{{ route('user.addresses.index') }}" class="{{ request()->is('portal/user/addresses*') ? 'active' : '' }}">{{ __('fedex.address_book') }}</a>
      <a href="{{ route('user.templates.index') }}" class="{{ request()->is('portal/user/templates*') ? 'active' : '' }}">{{ __('fedex.shipment_templates') }}</a>
      <a href="{{ route('user.documents.index') }}" class="{{ request()->is('portal/user/documents*') ? 'active' : '' }}">{{ __('fedex.my_documents') }}</a>
      <a href="{{ route('user.tickets.index') }}" class="{{ request()->is('portal/user/tickets*') ? 'active' : '' }}">{{ __('fedex.my_support_tickets') }}</a>
      <a href="{{ route('user.claims.index') }}" class="{{ request()->is('portal/user/claims*') ? 'active' : '' }}">{{ __('fedex.my_claims') }}</a>
      <a href="{{ route('portal.account') }}" class="{{ request()->is('portal/account*') ? 'active' : '' }}">{{ __('fedex.my_account') }}</a>
    @endif
    <div class="side-title" style="margin-top:14px">{{ __('fedex.services') }}</div>
    <a href="{{ route('portal.security') }}" class="{{ request()->is('portal/security*') ? 'active' : '' }}">{{ __('fedex.sign_in_security') }}</a>
    <a href="/portal/track">{{ __('fedex.track_package') }}</a>
    <a href="/portal/locations">{{ __('fedex.locations') }}</a>
    <a href="/portal/support">{{ __('fedex.support') }}</a>
    <a href="/">{{ __('fedex.fedex_home') }}</a>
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
    <div class="fdx-sjson-c-footer__bottom__wrapper" style="border-top:1px solid #e3e3ea;background:#fff;font-family:FedExSans,Arial,sans-serif"><div style="max-width:1280px;margin:0 auto;padding:18px 22px;display:flex;gap:22px;flex-wrap:wrap;align-items:center"><h3 class="fdx-sjson-c-footer__bottom__title" style="margin:0;font-size:13px;font-weight:600;color:#333">&copy; FedEx 1995-2026</h3><span style="flex:1"></span><a href="https://www.fedex.com/en-us/sitemap.html" style="color:#333;text-decoration:none;font-size:13px">{{ __('fedex.site_map') }}</a><a href="#" style="color:#333;text-decoration:none;font-size:13px">{{ __('fedex.privacy_choices') }}</a></div></div>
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
