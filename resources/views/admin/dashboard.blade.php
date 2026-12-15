@extends('layouts.portal')
@section('title', __('ui.admin.dashboard.admin_dashboard'))
@section('content')
<div class="dash-hero dash-hero--admin">
  <div class="dash-hero__main">
    <span class="dash-eyebrow">{{ __('fedex.officer') ?? 'Operations' }} · {{ now()->format('l, F j') }}</span>
    <h1>{{ __('ui.admin.dashboard.operations_dashboard') }}</h1>
    <p>{{ __('ui.admin.dashboard.shipments_revenue_people_and_support_at_a_glan') }}</p>
    <div class="dash-hero__actions">
      <a class="btn orange" href="{{ route('admin.shipments.create') }}">{{ __('ui.admin.dashboard.new_shipment') }}</a>
      <a class="btn light" href="{{ route('admin.approvals.index') }}">{{ __('fedex.approvals') ?? 'Approvals' }}{{ $approvalsPending > 0 ? ' (' . $approvalsPending . ')' : '' }}</a>
      <a class="btn light" href="/portal/admin/delivery-changes">Delivery changes</a>
      <a class="btn light" href="{{ route('admin.tracking.create') }}">{{ __('ui.admin.dashboard.generate_tracking') }}</a>
    </div>
  </div>
  <div class="dash-hero__card">
    <b>Operations shortcuts</b>
    <p>Invoices, delivery requests, tracking notifications and backups — all in one place.</p>
    <a href="/portal/admin/billing">Billing &amp; invoices →</a>
  </div>
</div>

<div class="dash-quicklinks" aria-label="Admin shortcuts">
  <a href="/portal/admin/delivery-changes"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7h11v8H3z"/><path d="M14 10h4l3 3v2h-7z"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/></svg>Delivery changes</a>
  <a href="/portal/admin/billing"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>Invoices &amp; statements</a>
  <a href="/portal/admin/tracking-notifications"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 10-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>Tracking notifications</a>
  <a href="{{ route('admin.backups.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7c0-2 3.6-3 8-3s8 1 8 3-3.6 3-8 3-8-1-8-3z"/><path d="M4 7v10c0 2 3.6 3 8 3s8-1 8-3V7"/></svg>Backups &amp; restore</a>
  <a href="{{ route('admin.system-health.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h4l3 8 4-16 3 8h4"/></svg>System health</a>
  <a href="{{ route('admin.staff.index') }}">{{ __('staff.admin_title') }}</a>
  <a href="{{ route('admin.settings.index') }}">{{ __('fedex.settings') ?? 'Settings' }}</a>
  <a href="{{ route('admin.audit.index') }}">{{ __('fedex.audit_log') ?? 'Audit log' }}</a>
</div>

<h2 class="dash-section-title">Needs attention</h2>
<div class="dash-attention">
  <a class="dash-attention__item {{ $approvalsPending > 0 ? 'dash-attention__item--warn' : 'dash-attention__item--ok' }}" href="{{ route('admin.approvals.index') }}">
    <span>Approvals waiting</span>
    <span class="dash-attention__count {{ $approvalsPending > 0 ? 'dash-attention__count--warn' : 'dash-attention__count--ok' }}">{{ $approvalsPending }}</span>
  </a>
  <a class="dash-attention__item {{ $exceptions > 0 ? 'dash-attention__item--danger' : 'dash-attention__item--ok' }}" href="{{ route('admin.shipments.index', ['status' => 'exception']) }}">
    <span>Shipment exceptions</span>
    <span class="dash-attention__count {{ $exceptions > 0 ? 'dash-attention__count--danger' : 'dash-attention__count--ok' }}">{{ $exceptions }}</span>
  </a>
  <a class="dash-attention__item {{ $openClaims > 0 ? 'dash-attention__item--warn' : 'dash-attention__item--ok' }}" href="{{ route('admin.claims.index', ['status' => 'open']) }}">
    <span>Open claims</span>
    <span class="dash-attention__count {{ $openClaims > 0 ? 'dash-attention__count--warn' : 'dash-attention__count--ok' }}">{{ $openClaims }}</span>
  </a>
  <a class="dash-attention__item {{ $pendingPayments > 0 ? 'dash-attention__item--warn' : 'dash-attention__item--ok' }}" href="{{ route('admin.payments.index') }}">
    <span>Payments to review</span>
    <span class="dash-attention__count {{ $pendingPayments > 0 ? 'dash-attention__count--warn' : 'dash-attention__count--ok' }}">{{ $pendingPayments }}</span>
  </a>
  <a class="dash-attention__item {{ $stuckShipments->count() > 0 ? 'dash-attention__item--danger' : 'dash-attention__item--ok' }}" href="{{ route('admin.shipments.index') }}">
    <span>Stuck in transit &gt; 48h</span>
    <span class="dash-attention__count {{ $stuckShipments->count() > 0 ? 'dash-attention__count--danger' : 'dash-attention__count--ok' }}">{{ $stuckShipments->count() }}</span>
  </a>
  <a class="dash-attention__item {{ $openTickets > 0 ? 'dash-attention__item--warn' : 'dash-attention__item--ok' }}" href="{{ route('admin.tickets.index') }}">
    <span>Open support tickets</span>
    <span class="dash-attention__count {{ $openTickets > 0 ? 'dash-attention__count--warn' : 'dash-attention__count--ok' }}">{{ $openTickets }}</span>
  </a>
</div>

<h2 class="dash-section-title">Headline metrics</h2>
<div class="grid">
  <a class="kpi amber" href="{{ route('admin.approvals.index') }}">
    <span class="lbl">{{ __('fedex.approvals_pending_kpi') }}</span><span class="num">{{ $approvalsPending }}</span>
    <span class="hint">{{ $approvalsExpired > 0 ? $approvalsExpired . ' ' . __('fedex.approvals_expired_hint') : __('fedex.approvals_pending_hint') }}</span>
  </a>
  <a class="kpi red" href="{{ route('admin.shipments.index', ['status' => 'exception']) }}">
    <span class="lbl">{{ __('ui.common.status.exceptions') }}</span><span class="num">{{ $exceptions }}</span><span class="hint">{{ __('ui.admin.dashboard.shipments_needing_action') }}</span>
  </a>
  <a class="kpi orange" href="{{ route('admin.tickets.index') }}">
    <span class="lbl">{{ __('ui.admin.dashboard.open_tickets') }}</span><span class="num">{{ $openTickets }}</span><span class="hint">{{ __('ui.common.nav.customer_support_3') }}</span>
  </a>
  <a class="kpi amber" href="{{ route('admin.claims.index', ['status' => 'open']) }}">
    <span class="lbl">{{ __('ui.admin.dashboard.open_claims') }}</span><span class="num">{{ $openClaims }}</span><span class="hint">{{ __('ui.admin.dashboard.awaiting_review') }}</span>
  </a>
  <a class="kpi blue" href="{{ route('admin.payments.index') }}">
    <span class="lbl">{{ __('ui.admin.dashboard.payments_to_review') }}</span><span class="num">{{ $pendingPayments }}</span><span class="hint">{{ __('ui.admin.dashboard.pending_manual_capture') }}</span>
  </a>
</div>

{{-- Headline metrics --}}
<div class="grid">
  <a class="kpi" href="{{ route('admin.shipments.index') }}"><span class="lbl">{{ __('ui.admin.dashboard.total_shipments') }}</span><span class="num">{{ $totalShipments }}</span></a>
  <a class="kpi blue" href="{{ route('admin.shipments.index', ['status' => 'in_transit']) }}"><span class="lbl">{{ __('ui.common.status.in_transit') }}</span><span class="num">{{ $inTransit }}</span></a>
  <a class="kpi green" href="{{ route('admin.shipments.index', ['status' => 'delivered']) }}"><span class="lbl">{{ __('ui.admin.dashboard.delivered_today') }}</span><span class="num">{{ $deliveredToday }}</span></a>
  <a class="kpi" href="{{ route('admin.tracking.index') }}"><span class="lbl">{{ __('ui.common.fields.tracking_available') }}</span><span class="num">{{ $availableNumbers }}</span></a>
  <a class="kpi red" href="{{ route('admin.tracking.index') }}"><span class="lbl">{{ __('ui.admin.dashboard.invalid_void') }}</span><span class="num">{{ $invalidNumbers }}</span></a>
  <a class="kpi" href="{{ route('admin.users.index', ['role' => 'user']) }}"><span class="lbl">{{ __('ui.admin.dashboard.customers') }}</span><span class="num">{{ $customers }}</span></a>
  <a class="kpi" href="{{ route('admin.users.index', ['role' => 'officer']) }}"><span class="lbl">{{ __('ui.admin.dashboard.officers') }}</span><span class="num">{{ $officers }}</span></a>
  <div class="kpi orange"><span class="lbl">{{ __('ui.admin.dashboard.rated_revenue') }}</span><span class="num">${{ number_format($revenue, 0) }}</span></div>
</div>

<div class="frow">
  <div class="card" style="margin:0">
    <h2 style="margin-top:0">{{ __('ui.admin.dashboard.shipments_last_7_days') }}</h2>
    @php $max = max(1, max($counts)); @endphp
    <div class="bar-row">
      @foreach($counts as $i => $c)
        <div class="bar-col">
          <div class="val">{{ $c }}</div>
          <div class="bar" style="height:{{ max(4, round($c / $max * 120)) }}px"></div>
          <div class="d">{{ $labels[$i] }}</div>
        </div>
      @endforeach
    </div>
  </div>
  <div class="card" style="margin:0">
    <h2 style="margin-top:0">{{ __('ui.admin.dashboard.rated_revenue_last_7_days') }}</h2>
    @php $rmax = max(1, max($revenueByDay ?: [0])); @endphp
    <div class="bar-row">
      @foreach($revenueByDay as $i => $amt)
        <div class="bar-col">
          <div class="val">${{ number_format($amt, 0) }}</div>
          <div class="bar" style="height:{{ max(4, round($amt / $rmax * 120)) }}px;background:var(--orange)"></div>
          <div class="d">{{ $labels[$i] }}</div>
        </div>
      @endforeach
    </div>
  </div>
</div>

<div class="frow" style="align-items:start">
  <div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.dashboard.shipments_by_status') }}</h2>
    <div class="table-scroll">
      <table class="tbl">
        <thead><tr><th>Status</th><th>Count</th></tr></thead>
        <tbody>
        @forelse($statusBreakdown as $status => $c)
          <tr><td><span class="badge {{ (new \App\Models\Shipment(['status' => $status]))->statusColor() }}">{{ \App\Models\Shipment::STATUSES[$status] ?? $status }}</span></td><td><b>{{ $c }}</b></td></tr>
        @empty
          <tr><td colspan="2">{{ __('ui.admin.dashboard.no_shipments_yet') }}</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.dashboard.top_site_searches') }}</h2>
    <div class="table-scroll">
      <table class="tbl">
        <thead><tr><th>{{ __('ui.common.fields.query') }}</th><th>Count</th></tr></thead>
        <tbody>
        @forelse($topSearches as $s)
          <tr><td>{{ $s->query }}</td><td><b>{{ $s->c }}</b></td></tr>
        @empty
          <tr><td colspan="2">{{ __('ui.admin.dashboard.no_searches_logged_yet') }}</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>
</div>

@if($stuckShipments->count())
<div class="notice warn">
  <div class="card-title" style="margin-bottom:8px">
    <h2 style="margin:0;color:var(--amber)">Stuck in transit &gt; 48 hours ({{ $stuckShipments->count() }})</h2>
    <a class="btn sm light" href="{{ route('admin.shipments.index') }}">{{ __('ui.admin.dashboard.open_shipments') }}</a>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('ui.common.fields.tracking') }}</th><th>Route</th><th>Status</th><th>{{ __('ui.common.fields.created') }}</th></tr></thead>
      <tbody>
      @foreach($stuckShipments as $s)
        <tr>
          <td><a href="{{ route('admin.shipments.show', $s) }}">{{ $s->tracking_number }}</a></td>
          <td>{{ $s->routeSummary() }}</td>
          <td><span class="badge {{ $s->statusColor() }}">{{ $s->statusLabel() }}</span></td>
          <td>{{ $s->created_at->format('M j, g:i A') }}</td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>
@endif

<div class="card">
  <div class="card-title">
    <h2>{{ __('ui.admin.dashboard.recent_shipments') }}</h2>
    <a class="btn sm light" href="{{ route('admin.shipments.index') }}">{{ __('ui.admin.dashboard.view_all') }}</a>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('ui.common.fields.tracking') }}</th><th>Customer</th><th>Service</th><th>Route</th><th>Status</th><th class="actions"></th></tr></thead>
      <tbody>
      @forelse($recentShipments as $s)
        <tr>
          <td><a href="{{ route('admin.shipments.show', $s) }}">{{ $s->tracking_number }}</a></td>
          <td>{{ $s->user?->name ?? 'Guest' }}</td>
          <td>{{ $s->service->name ?? '—' }}</td>
          <td>{{ $s->routeSummary() }}</td>
          <td><span class="badge {{ $s->statusColor() }}">{{ $s->statusLabel() }}</span></td>
          <td class="actions"><a class="btn sm light" href="/portal/track?number={{ rawurlencode($s->tracking_number) }}" target="_blank" rel="noopener">{{ __('ui.admin.dashboard.public_view') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="6">{{ __('ui.admin.dashboard.no_shipments_yet') }} <a href="{{ route('admin.shipments.create') }}">{{ __('ui.admin.dashboard.create_the_first_shipment') }}</a>.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="frow" style="align-items:start">
  <div class="card">
    <div class="card-title"><h2>{{ __('ui.admin.dashboard.recent_claims') }}</h2><a class="btn sm light" href="{{ route('admin.claims.index') }}">{{ __('ui.admin.dashboard.all_claims') }}</a></div>
    <div class="table-scroll">
      <table class="tbl">
        <thead><tr><th>{{ __('ui.common.status.claim') }}</th><th>Customer</th><th>Status</th><th>{{ __('ui.common.status.filed') }}</th></tr></thead>
        <tbody>
        @forelse($recentClaims as $c)
          <tr>
            <td><a href="{{ route('admin.claims.show', $c) }}">CL-{{ $c->id }}</a><br><span class="small">{{ \Illuminate\Support\Str::limit($c->subject, 40) }}</span></td>
            <td>{{ $c->user?->name ?? 'Guest' }}</td>
            <td><span class="badge {{ $c->statusColor() }}">{{ $c->statusLabel() }}</span></td>
            <td class="small">{{ $c->created_at->format('M j') }}</td>
          </tr>
        @empty
          <tr><td colspan="4">{{ __('ui.admin.dashboard.no_claims_yet') }}</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.dashboard.recent_activity') }}</h2>
    <div class="table-scroll">
      <table class="tbl">
        <thead><tr><th>{{ __('ui.common.fields.when') }}</th><th>{{ __('ui.admin.audit.actor') }}</th><th>Action</th><th>IP</th></tr></thead>
        <tbody>
        @forelse($recentAudit as $a)
          <tr>
            <td class="small">{{ $a->created_at->format('M j, g:i A') }}</td>
            <td>{{ $a->user->name ?? __('ui.common.status.system') }} <span class="small">({{ $a->actor_role }})</span></td>
            <td>{{ $a->action }}</td>
            <td class="mono small">{{ $a->ip }}</td>
          </tr>
        @empty
          <tr><td colspan="4">{{ __('ui.admin.dashboard.no_activity_recorded_yet') }}</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>
</div>
@endsection
