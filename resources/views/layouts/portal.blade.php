@php
    $user = auth()->user();
    $unread = $user->notifications()->whereNull('read_at')->count();
    $currentLocale = session('locale', $user->preferred_locale ?? 'en');
    $pendingApprovals = $user->isAdmin()
        ? \App\Models\PendingAction::where('status', 'pending')
            ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count()
        : 0;
@endphp
<!DOCTYPE html>
<html lang="{{ $currentLocale === 'es' ? 'es-US' : 'en-US' }}" data-portal="1">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#4D148C">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title', 'Dashboard') | FedEx</title>
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base.min.81173de555f45f9b186c5af14b5e3442.css">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-base-aem.min.9ced7f1ab0330d5b64423b5131368f70.css">
<link rel="stylesheet" href="/etc.clientlibs/fedex-core/clientlibs/clientlib-dependencies.min.6ef67b4a2125cd92e76e16eabe89393c.css">
<link rel="stylesheet" href="/portal-assets/portal.css?v=20261215b">
<link rel="stylesheet" href="/portal-assets/dashboard.css?v=20261215">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="/portal-assets/fedex-logo.png?v=20261214b" type="image/png">
<link rel="apple-touch-icon" href="/portal-assets/fedex-logo.png?v=20261214b">
@stack('styles')
</head>
<body>
<a class="skip-link" href="#main">{{ __('portal.skip_to_main') }}</a>

<div class="crumbbar">
  <a class="crumb-brand" href="{{ $user->dashboardPath() }}" aria-label="FedEx home"><img src="/portal-assets/fedex-logo.png?v=20261214b" alt="FedEx" height="22"></a>
  <button class="nav-toggle" id="portal-nav-toggle" type="button" aria-label="Open navigation menu" aria-controls="portal-sidebar" aria-expanded="false">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18v2H3V6zm0 5h18v2H3v-2zm0 5h18v2H3v-2z"/></svg>
  </button>
  <a href="{{ $user->dashboardPath() }}">{{ __('portal.home') }}</a>
  <span class="sep" aria-hidden="true">›</span>
  <span class="cur">@yield('title', 'Dashboard')</span>
  <span class="clock" id="portal-clock" aria-hidden="true"></span>
  <a class="crumb-notif" href="{{ route('portal.notifications.index') }}" aria-label="Notifications{{ $unread ? ', '.$unread.' unread' : '' }}">
    {{ __('fedex.notifications') ?? 'Notifications' }}@if($unread)<span class="count">{{ $unread }}</span>@endif
  </a>
  <form class="crumb-form" method="POST" action="{{ route('portal.account.locale') }}">
    @csrf
    <select name="locale" onchange="this.form.submit()" aria-label="Language / Idioma">
      <option value="en" {{ $currentLocale === 'en' ? 'selected' : '' }}>EN</option>
      <option value="es" {{ $currentLocale === 'es' ? 'selected' : '' }}>ES</option>
    </select>
  </form>
  <span class="crumb-user">{{ $user->name }} · {{ ucwords(str_replace('_',' ', $user->role)) }}</span>
  <form class="crumb-form" method="POST" action="{{ route('portal.logout') }}">
    @csrf
    <button class="btn crumb-signout" type="submit">{{ __('fedex.sign_out') ?? 'Sign out' }}</button>
  </form>
</div>

<div class="layout">
  <div class="nav-overlay" id="portal-nav-overlay" aria-hidden="true"></div>
  <nav class="sidebar" id="portal-sidebar" aria-label="Portal navigation">
    @if($user->isAdmin())
      <div class="side-title">{{ __('portal.admin_section') }}</div>
      <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">{{ __('fedex.dashboard') ?? 'Dashboard' }}</a>
      <a href="{{ route('admin.approvals.index') }}" class="{{ request()->is('portal/admin/approvals*') ? 'active' : '' }}">
        <span>{{ __('fedex.approvals') }}</span>@if($pendingApprovals > 0)<span class="nav-count" aria-label="{{ $pendingApprovals }} {{ __('fedex.approvals_pending') }}">{{ $pendingApprovals }}</span>@endif
      </a>
      <a href="/portal/admin/delivery-changes" class="{{ request()->is('portal/admin/delivery-changes*') ? 'active' : '' }}">Delivery changes</a>
      <a href="/portal/admin/billing" class="{{ request()->is('portal/admin/billing*') ? 'active' : '' }}">Billing &amp; invoices</a>
      <a href="/portal/admin/tracking-notifications" class="{{ request()->is('portal/admin/tracking-notifications*') ? 'active' : '' }}">Tracking notifications</a>
      <a href="{{ route('admin.tracking.index') }}" class="{{ request()->is('portal/admin/tracking-numbers*') ? 'active' : '' }}">{{ __('fedex.tracking_numbers') ?? 'Tracking numbers' }}</a>
      <a href="{{ route('admin.shipments.index') }}" class="{{ request()->is('portal/admin/shipments*') ? 'active' : '' }}">{{ __('fedex.shipments') ?? 'Shipments' }}</a>
      <a href="{{ route('admin.locations.index') }}" class="{{ request()->is('portal/admin/locations*') ? 'active' : '' }}">{{ __('fedex.locations') ?? 'Locations' }}</a>
      <a href="{{ route('admin.services.index') }}" class="{{ request()->is('portal/admin/services*') ? 'active' : '' }}">{{ __('fedex.services_rates') ?? 'Services & rates' }}</a>
      <a href="{{ route('admin.users.index') }}" class="{{ request()->is('portal/admin/users*') ? 'active' : '' }}">{{ __('fedex.users_staff') ?? 'Users & staff' }}</a>
      <a href="{{ route('admin.staff.index') }}" class="{{ request()->is('portal/admin/staff*') ? 'active' : '' }}">{{ __('staff.admin_title') }}</a>
      <a href="{{ route('admin.tickets.index') }}" class="{{ request()->is('portal/admin/tickets*') ? 'active' : '' }}">{{ __('fedex.support_tickets') ?? 'Support tickets' }}</a>
      <a href="{{ route('admin.claims.index') }}" class="{{ request()->is('portal/admin/claims*') ? 'active' : '' }}">{{ __('fedex.claims') ?? 'Claims' }}</a>
      <a href="{{ route('admin.payments.index') }}" class="{{ request()->is('portal/admin/payments*') ? 'active' : '' }}">{{ __('fedex.payments') ?? 'Payments' }}</a>
      <a href="{{ route('staff.dashboard') }}" class="{{ request()->is('portal/staff*') ? 'active' : '' }}">{{ __('fedex.staff_portal') ?? 'Staff portal' }}</a>
      <a href="{{ route('admin.telegram.setup') }}" class="{{ request()->is('portal/admin/telegram*') ? 'active' : '' }}">{{ __('fedex.telegram_setup') ?? 'Telegram setup' }}</a>
      <a href="{{ route('admin.email-templates.index') }}" class="{{ request()->is('portal/admin/email-templates*') ? 'active' : '' }}">{{ __('fedex.email_templates') ?? 'Email templates' }}</a>
      <a href="{{ route('admin.jobs.index') }}" class="{{ request()->is('portal/admin/scheduled-jobs*') ? 'active' : '' }}">{{ __('fedex.scheduled_jobs') ?? 'Scheduled jobs' }}</a>
      <a href="{{ route('admin.backups.index') }}" class="{{ request()->is('portal/admin/backups*') ? 'active' : '' }}">{{ __('fedex.backups') ?? 'Backups' }}</a>
      <a href="{{ route('admin.system-health.index') }}" class="{{ request()->is('portal/admin/system-health*') ? 'active' : '' }}">System health</a>
      <a href="{{ route('admin.deleted-accounts.index') }}" class="{{ request()->is('portal/admin/deleted-accounts*') ? 'active' : '' }}">{{ __('fedex.deleted_accounts') ?? 'Deleted accounts' }}</a>
      @if($user->isSuperAdmin())
      <a href="{{ route('admin.permissions.index') }}" class="{{ request()->is('portal/admin/permissions*') ? 'active' : '' }}">{{ __('fedex.permissions') ?? 'Permissions' }}</a>
      <a href="{{ route('admin.settings.index') }}" class="{{ request()->is('portal/admin/settings*') ? 'active' : '' }}">{{ __('fedex.settings') ?? 'Settings' }}</a>
      @endif
      <a href="{{ route('admin.audit.index') }}" class="{{ request()->is('portal/admin/audit-log*') ? 'active' : '' }}">{{ __('fedex.audit_log') ?? 'Audit log' }}</a>
    @elseif($user->isOfficer())
      <div class="side-title">{{ __('fedex.officer') ?? 'Officer' }}</div>
      <a href="{{ route('officer.dashboard') }}" class="{{ request()->routeIs('officer.dashboard') ? 'active' : '' }}">{{ __('fedex.dashboard') ?? 'Dashboard' }}</a>
      <a href="{{ route('officer.board') }}" class="{{ request()->is('portal/officer/board*') ? 'active' : '' }}">{{ __('fedex.dispatch_board') ?? 'Dispatch board' }}</a>
      <a href="{{ route('officer.shipments.index') }}" class="{{ request()->is('portal/officer/shipments*') ? 'active' : '' }}">{{ __('fedex.assigned_shipments') ?? 'Assigned shipments' }}</a>
      <a href="{{ route('officer.tickets.index') }}" class="{{ request()->is('portal/officer/tickets*') ? 'active' : '' }}">{{ __('fedex.support_tickets') ?? 'Support tickets' }}</a>
      <a href="{{ route('officer.documents.index') }}" class="{{ request()->is('portal/officer/documents*') ? 'active' : '' }}">{{ __('fedex.document_review') ?? 'Document review' }}</a>
      <a href="{{ route('staff.dashboard') }}" class="{{ request()->is('portal/staff*') ? 'active' : '' }}">{{ __('fedex.staff_portal') ?? 'Staff portal' }}</a>
    @else
      <div class="side-title">{{ __('fedex.my_fedex') ?? 'My FedEx' }}</div>
      <a href="{{ route('user.dashboard') }}" class="{{ request()->routeIs('user.dashboard') ? 'active' : '' }}">{{ __('fedex.dashboard') ?? 'Dashboard' }}</a>
      <a href="/portal/ship" class="{{ request()->is('portal/ship') || request()->routeIs('portal.ship.create') ? 'active' : '' }}">{{ __('fedex.rate_ship') ?? 'Rate & Ship' }}</a>
      <a href="{{ route('user.shipments.index') }}" class="{{ request()->is('portal/user/shipments*') ? 'active' : '' }}">{{ __('fedex.my_shipments') ?? 'My shipments' }}</a>
      <a href="{{ route('user.incoming') }}" class="{{ request()->is('portal/user/incoming*') ? 'active' : '' }}">{{ __('fedex.incoming_shipments') ?? 'Incoming shipments' }}</a>
      <a href="/portal/billing" class="{{ request()->is('portal/billing*') ? 'active' : '' }}">{{ __('dashboard.billing_invoices') }}</a>
      <a href="{{ route('user.addresses.index') }}" class="{{ request()->is('portal/user/addresses*') ? 'active' : '' }}">{{ __('fedex.address_book') ?? 'Address book' }}</a>
      <a href="{{ route('user.templates.index') }}" class="{{ request()->is('portal/user/templates*') ? 'active' : '' }}">{{ __('fedex.shipment_templates') ?? 'Shipment templates' }}</a>
      <a href="{{ route('user.documents.index') }}" class="{{ request()->is('portal/user/documents*') ? 'active' : '' }}">{{ __('fedex.my_documents') ?? 'My documents' }}</a>
      <a href="{{ route('user.tickets.index') }}" class="{{ request()->is('portal/user/tickets*') ? 'active' : '' }}">{{ __('fedex.my_support_tickets') ?? 'My support tickets' }}</a>
      <a href="{{ route('user.claims.index') }}" class="{{ request()->is('portal/user/claims*') ? 'active' : '' }}">{{ __('fedex.my_claims') ?? 'My claims' }}</a>
      <a href="{{ route('portal.account') }}" class="{{ request()->is('portal/account*') ? 'active' : '' }}">{{ __('fedex.my_account') ?? 'My account' }}</a>
    @endif
    <div class="side-title" style="margin-top:14px">{{ __('fedex.services') ?? 'Services' }}</div>
    <a href="{{ route('portal.security') }}" class="{{ request()->is('portal/security*') ? 'active' : '' }}">{{ __('fedex.sign_in_security') ?? 'Sign-in security' }}</a>
    <a href="/portal/track">{{ __('fedex.track_package') ?? 'Track a package' }}</a>
    <a href="/portal/locations">{{ __('fedex.locations') ?? 'Locations' }}</a>
    <a href="/portal/support">{{ __('fedex.support') ?? 'Support' }}</a>
    <a href="/">{{ __('fedex.fedex_home') ?? 'FedEx home' }}</a>
    <div class="side-foot">
      <form method="POST" action="{{ route('portal.logout') }}">
        @csrf
        <button class="btn orange block" type="submit">{{ __('fedex.sign_out') ?? 'Sign out' }}</button>
      </form>
    </div>
  </nav>

  <main class="main" id="main" tabindex="-1">
    @if(session('impersonator_id'))
    <div class="flash-info" role="status">
      <span>{{ __('portal.impersonation_active', ['name' => $user->name, 'email' => $user->email, 'by' => session('impersonator_name')]) }}</span>
      <form method="POST" action="{{ route('portal.impersonate.stop') }}" style="margin-left:auto">@csrf<button class="btn sm light" type="submit">{{ __('portal.stop_impersonation') }}</button></form>
    </div>
    @endif
    @if(session('success'))<div class="flash-ok" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="flash-err" role="alert">{{ session('error') }}</div>@endif
    @if($errors->any())
      <div class="flash-err" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    @yield('content')
    <p class="footer-note">{{ \App\Models\Setting::getValue('footer_note', '') }}</p>
  </main>
</div>


<script src="/portal-assets/portal.js?v=20261214b" defer></script>
<script src="/portal-assets/fedex-bridge.js?v=20261217a" defer></script>
@include('layouts.partials.support-chat-assets')
<script src="/portal-assets/pwa.js" defer></script>
@stack('scripts')
<script>if('serviceWorker' in navigator){window.addEventListener('load',function(){navigator.serviceWorker.register('/sw.js').catch(function(){});});}</script>
</body>
</html>
