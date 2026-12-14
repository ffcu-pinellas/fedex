@extends('layouts.portal')
@section('title', __('ui.common.nav.my_claims'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.my_claims_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.claims_subtitle') ?? 'Track claims you have filed and reply to our team.' }}</p>
  </div>
  <div class="actions">
    <a class="btn orange" href="{{ route('portal.claims.create') }}">{{ __('fedex.file_new_claim') }}</a>
  </div>
</div>

<div class="grid">
  <div class="kpi orange">
    <span class="lbl">{{ __('fedex.claims_open') ?? 'Open claims' }}</span>
    <span class="num">{{ $stats['open'] }}</span>
    <span class="hint">{{ __('fedex.claims_open_hint') ?? 'Awaiting review or your reply' }}</span>
  </div>
  <div class="kpi green">
    <span class="lbl">{{ __('fedex.claims_resolved') ?? 'Resolved' }}</span>
    <span class="num">{{ $stats['resolved'] }}</span>
    <span class="hint">{{ __('fedex.claims_resolved_hint') ?? 'Approved, paid or closed' }}</span>
  </div>
  <div class="kpi">
    <span class="lbl">{{ __('fedex.claims_total') ?? 'Total claims' }}</span>
    <span class="num">{{ $stats['total'] }}</span>
    <span class="hint">{{ __('fedex.claims_total_hint') ?? 'All time' }}</span>
  </div>
</div>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('fedex.claim') ?? 'Claim' }}</th>
          <th>{{ __('fedex.type') ?? 'Type' }}</th>
          <th>{{ __('fedex.tracking') ?? 'Tracking' }}</th>
          <th>{{ __('fedex.amount') ?? 'Amount' }}</th>
          <th>{{ __('fedex.status') ?? 'Status' }}</th>
          <th>{{ __('fedex.filed') ?? 'Filed' }}</th>
          <th class="actions">{{ __('fedex.action') ?? 'Action' }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($claims as $c)
        <tr>
          <td>
            <a href="{{ route('user.claims.show', $c) }}"><b>CL-{{ $c->id }}</b></a><br>
            <span class="small">{{ \Illuminate\Support\Str::limit($c->subject, 60) }}</span>
          </td>
          <td>{{ \App\Models\Claim::TYPES[$c->type] ?? ucfirst($c->type) }}</td>
          <td>
            @if($c->tracking_number)
              <a href="/portal/track?number={{ rawurlencode($c->tracking_number) }}" class="mono">{{ $c->tracking_number }}</a>
            @else
              <span class="muted">—</span>
            @endif
          </td>
          <td>{{ $c->amount ? '$'.number_format($c->amount, 2) : '—' }}</td>
          <td><span class="badge {{ $c->statusColor() }}">{{ $c->statusLabel() }}</span></td>
          <td class="small">{{ $c->created_at->format('M j, Y') }}</td>
          <td class="actions"><a class="btn sm light" href="{{ route('user.claims.show', $c) }}">{{ __('fedex.view') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="7">
          <div class="empty-state">
            <h3>{{ __('fedex.no_claims') }}</h3>
            <p>{{ __('fedex.no_claims_hint') ?? 'If a shipment was delayed, damaged or lost, file a claim and our team will review it.' }}</p>
            <a class="btn orange" href="{{ route('portal.claims.create') }}">{{ __('fedex.file_new_claim') }}</a>
          </div>
        </td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $claims->links() }}</div>
@endsection
