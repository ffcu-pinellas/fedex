@extends('layouts.portal')
@section('title', 'Admin Dashboard')
@section('content')
<h1 class="page">Admin Dashboard</h1>
<p class="subtitle">Operations overview — shipments, tracking numbers, people and support.</p>

<div class="grid">
  <div class="kpi"><div class="num">{{ $totalShipments }}</div><div class="lbl">Total Shipments</div></div>
  <div class="kpi orange"><div class="num">{{ $inTransit }}</div><div class="lbl">In Transit</div></div>
  <div class="kpi green"><div class="num">{{ $deliveredToday }}</div><div class="lbl">Delivered Today</div></div>
  <div class="kpi red"><div class="num">{{ $exceptions }}</div><div class="lbl">Exceptions</div></div>
  <div class="kpi"><div class="num">{{ $availableNumbers }}</div><div class="lbl">Available Tracking #s</div></div>
  <div class="kpi red"><div class="num">{{ $invalidNumbers }}</div><div class="lbl">Invalid / Void</div></div>
  <div class="kpi"><div class="num">{{ $customers }}</div><div class="lbl">Customers</div></div>
  <div class="kpi"><div class="num">{{ $officers }}</div><div class="lbl">Officers</div></div>
  <div class="kpi orange"><div class="num">{{ $openTickets }}</div><div class="lbl">Open Tickets</div></div>
  <div class="kpi green"><div class="num">${{ number_format($revenue, 2) }}</div><div class="lbl">Rated Revenue</div></div>
</div>

<div class="card">
  <h2 style="margin-top:0">Shipments — last 7 days</h2>
  @php $max = max(1, max($counts)); @endphp
  <div class="bar-row">
    @foreach($counts as $i => $c)
      <div class="bar-col"><div>{{ $c }}</div><div class="bar" style="height:{{ max(3, round($c / $max * 110)) }}px"></div><div class="d">{{ $labels[$i] }}</div></div>
    @endforeach
  </div>
</div>

<div class="card">
  <h2 style="margin-top:0">Rated revenue — last 7 days (total ${{ number_format($revenue, 2) }})</h2>
  @php $rmax = max(1, max($revenueByDay ?: [0])); @endphp
  <div class="bar-row">
    @foreach($revenueByDay as $i => $amt)
      <div class="bar-col"><div>${{ number_format($amt, 0) }}</div><div class="bar" style="height:{{ max(3, round($amt / $rmax * 110)) }}px;background:var(--orange)"></div><div class="d">{{ $labels[$i] }}</div></div>
    @endforeach
  </div>
</div>

<div class="frow">
  <div class="card" style="margin:0">
    <h2 style="margin-top:0">Shipments by status</h2>
    <table class="tbl">
      @forelse($statusBreakdown as $status => $c)
      <tr><td>{{ \App\Models\Shipment::STATUSES[$status] ?? $status }}</td><td><b>{{ $c }}</b></td></tr>
      @empty<tr><td>No shipments yet.</td></tr>@endforelse
    </table>
  </div>
  <div class="card" style="margin:0">
    <h2 style="margin-top:0">Top site searches</h2>
    <table class="tbl">
      @forelse($topSearches as $s)
      <tr><td>{{ $s->query }}</td><td><b>{{ $s->c }}</b></td></tr>
      @empty<tr><td>No searches logged yet.</td></tr>@endforelse
    </table>
  </div>
</div>

@if($stuckShipments->count())
<div class="card" style="border-color:var(--red)">
  <h2 style="margin-top:0;color:var(--red)">Stuck in transit &gt; 48 hours</h2>
  <table class="tbl"><tr><th>Tracking</th><th>Route</th><th>Status</th><th>Created</th></tr>
  @foreach($stuckShipments as $s)
    <tr><td><a href="{{ route('admin.shipments.show', $s) }}">{{ $s->tracking_number }}</a></td><td>{{ $s->routeSummary() }}</td><td><span class="badge amber">{{ $s->statusLabel() }}</span></td><td>{{ $s->created_at->format('M j, g:i A') }}</td></tr>
  @endforeach
  </table>
</div>
@endif

<div class="card">
  <h2 style="margin-top:0">Recent Shipments</h2>
  <table class="tbl"><tr><th>Tracking</th><th>Customer</th><th>Service</th><th>Route</th><th>Status</th><th></th></tr>
  @forelse($recentShipments as $s)
    <tr><td><a href="{{ route('admin.shipments.show', $s) }}">{{ $s->tracking_number }}</a></td><td>{{ $s->user?->name ?? 'Guest' }}</td><td>{{ $s->service->name ?? '—' }}</td><td>{{ $s->routeSummary() }}</td><td><span class="badge">{{ $s->statusLabel() }}</span></td><td><a class="btn sm light" href="/portal/track?number={{ urlencode($s->tracking_number) }}">Public view</a></td></tr>
  @empty
    <tr><td colspan="6">No shipments yet. <a href="{{ route('admin.shipments.create') }}">Create the first shipment</a>.</td></tr>
  @endforelse
  </table>
</div>

<div class="card">
  <h2 style="margin-top:0">Recent Activity</h2>
  <table class="tbl"><tr><th>When</th><th>Actor</th><th>Action</th><th>IP</th></tr>
  @forelse($recentAudit as $a)
    <tr><td>{{ $a->created_at->format('M j, g:i A') }}</td><td>{{ $a->user->name ?? 'System' }} <span class="small">({{ $a->actor_role }})</span></td><td>{{ $a->action }}</td><td>{{ $a->ip }}</td></tr>
  @empty
    <tr><td colspan="4">No activity recorded yet.</td></tr>
  @endforelse
  </table>
</div>
@endsection
