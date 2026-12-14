@extends('layouts.portal')
@section('title', __('claims.index.title'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('claims.index.title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('claims.index.subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn orange" href="{{ route('portal.claims.create') }}">{{ __('claims.index.new_claim') }}</a>
  </div>
</div>

<div class="claim-promise claim-promise-inline" role="note">
  <span class="claim-promise-dot" aria-hidden="true"></span>
  <div>
    <b>{{ __('claims.promise', ['hours' => $responseHours]) }}</b>
    <span>{{ __('claims.index.promise_note', ['hours' => $responseHours]) }}</span>
  </div>
</div>

<div class="grid">
  <div class="kpi orange">
    <span class="lbl">{{ __('claims.index.kpi_open') }}</span>
    <span class="num">{{ $stats['open'] }}</span>
    <span class="hint">{{ __('claims.index.kpi_open_hint') }}</span>
  </div>
  <div class="kpi green">
    <span class="lbl">{{ __('claims.index.kpi_resolved') }}</span>
    <span class="num">{{ $stats['resolved'] }}</span>
    <span class="hint">{{ __('claims.index.kpi_resolved_hint') }}</span>
  </div>
  <div class="kpi">
    <span class="lbl">{{ __('claims.index.kpi_total') }}</span>
    <span class="num">{{ $stats['total'] }}</span>
    <span class="hint">{{ __('claims.index.kpi_total_hint') }}</span>
  </div>
</div>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('claims.index.col_claim') }}</th>
          <th>{{ __('claims.index.col_type') }}</th>
          <th>{{ __('claims.index.col_tracking') }}</th>
          <th>{{ __('claims.index.col_amount') }}</th>
          <th>{{ __('claims.index.col_status') }}</th>
          <th>{{ __('claims.index.col_filed') }}</th>
          <th class="actions">{{ __('claims.index.col_action') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($claims as $c)
        <tr>
          <td>
            <a href="{{ route('user.claims.show', $c) }}"><b>CL-{{ $c->id }}</b></a><br>
            <span class="small">{{ \Illuminate\Support\Str::limit($c->subject, 60) }}</span>
            @if(($c->attachments_count ?? 0) > 0)
              <br><span class="small">{{ __('claims.index.evidence_count', ['count' => $c->attachments_count]) }}</span>
            @endif
          </td>
          <td>{{ $c->typeLabel() }}</td>
          <td>
            @if($c->tracking_number)
              <a href="/portal/track?number={{ rawurlencode($c->tracking_number) }}" class="mono">{{ $c->tracking_number }}</a>
            @else
              <span class="muted">—</span>
            @endif
          </td>
          <td>{{ $c->amount ? '$'.number_format((float) $c->amount, 2) : '—' }}</td>
          <td><span class="badge {{ $c->statusColor() }}">{{ __('claims.statuses.' . $c->status) }}</span></td>
          <td class="small">{{ $c->created_at->format('M j, Y') }}</td>
          <td class="actions"><a class="btn sm light" href="{{ route('user.claims.show', $c) }}">{{ __('claims.index.view') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="7">
          <div class="empty-state">
            <h3>{{ __('claims.index.empty_title') }}</h3>
            <p>{{ __('claims.index.empty_hint') }}</p>
            <a class="btn orange" href="{{ route('portal.claims.create') }}">{{ __('claims.index.new_claim') }}</a>
          </div>
        </td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $claims->links() }}</div>

<div class="claim-help-wrap">
  @include('partials.support-help', ['context' => 'claims'])
</div>
@endsection
