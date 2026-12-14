@extends('layouts.portal')
@section('title', __('ui.common.nav.claims'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
@php
  $statusLabel = fn ($st) => $st === 'appealed' ? 'Appeal received' : ucwords(str_replace('_', ' ', $st));
@endphp
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.claims_manage') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.claims_manage_sub') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('admin.tickets.index') }}">Support tickets</a>
  </div>
</div>

<div class="grid">
  <div class="kpi orange">
    <span class="lbl">{{ __('fedex.claims_open') }}</span>
    <span class="num">{{ $counts['open'] }}</span>
  </div>
  <div class="kpi">
    <span class="lbl">{{ __('fedex.claims_in_review') }}</span>
    <span class="num">{{ $counts['in_review'] }}</span>
  </div>
  <div class="kpi green">
    <span class="lbl">{{ __('fedex.claims_approved') }}</span>
    <span class="num">{{ $counts['approved'] }}</span>
  </div>
  <div class="kpi blue">
    <span class="lbl">{{ __('fedex.claims_paid') }}</span>
    <span class="num">{{ $counts['paid'] }}</span>
  </div>
  <div class="kpi">
    <span class="lbl">Appealed</span>
    <span class="num">{{ $counts['appealed'] ?? 0 }}</span>
  </div>
  <div class="kpi">
    <span class="lbl">Rejected</span>
    <span class="num">{{ $counts['rejected'] ?? 0 }}</span>
  </div>
</div>

<div class="claim-status-tabs" role="tablist" aria-label="Claim status">
  <a class="claim-status-tab {{ $status === '' ? 'active' : '' }}" href="{{ route('admin.claims.index') }}">All <span class="count">{{ $counts['all'] }}</span></a>
  @foreach(\App\Models\Claim::STATUSES as $st)
    <a class="claim-status-tab {{ $status === $st ? 'active' : '' }}" href="{{ route('admin.claims.index', ['status' => $st]) }}">{{ $statusLabel($st) }} <span class="count">{{ $counts[$st] ?? 0 }}</span></a>
  @endforeach
</div>

<form class="filters" method="GET" action="{{ route('admin.claims.index') }}">
  <div>
    <label class="f" for="claim-status">{{ __('fedex.status') }}</label>
    <select id="claim-status" name="status">
      <option value="">{{ __('fedex.all_statuses') }}</option>
      @foreach(\App\Models\Claim::STATUSES as $st)
        <option value="{{ $st }}" {{ $status === $st ? 'selected' : '' }}>{{ $statusLabel($st) }}</option>
      @endforeach
    </select>
  </div>
  <button class="btn" type="submit">{{ __('fedex.filter') }}</button>
  @if($status !== '')
    <a class="btn light" href="{{ route('admin.claims.index') }}">{{ __('fedex.clear') }}</a>
  @endif
</form>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('fedex.claim') }}</th>
          <th>{{ __('fedex.customer') }}</th>
          <th>{{ __('fedex.tracking') }}</th>
          <th>{{ __('fedex.type') }}</th>
          <th>{{ __('fedex.amount') }}</th>
          <th>{{ __('fedex.status') }}</th>
          <th>Evidence</th>
          <th>{{ __('fedex.filed') }}</th>
          <th class="actions">{{ __('fedex.action') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($claims as $c)
        <tr>
          <td>
            <a href="{{ route('admin.claims.show', $c) }}"><b>CL-{{ $c->id }}</b></a><br>
            <span class="small">{{ \Illuminate\Support\Str::limit($c->subject, 55) }}</span>
          </td>
          <td>
            @if($c->user)
              <a href="{{ route('admin.users.show', $c->user) }}">{{ $c->user->name }}</a><br>
              <span class="small">{{ $c->user->email }}</span>
            @else
              <span class="badge grey">{{ __('fedex.guest') }}</span>
            @endif
          </td>
          <td>
            @if($c->tracking_number)
              <a href="/portal/track?number={{ rawurlencode($c->tracking_number) }}" target="_blank" rel="noopener" class="mono">{{ $c->tracking_number }}</a>
            @else
              <span class="muted">—</span>
            @endif
          </td>
          <td>{{ $c->typeLabel() }}</td>
          <td>{{ $c->amount ? '$'.number_format((float) $c->amount, 2) : '—' }}</td>
          <td><span class="badge {{ $c->statusColor() }}">{{ $statusLabel($c->status) }}</span></td>
          <td class="small">
            @if(($c->attachments_count ?? 0) > 0)
              <span class="badge blue">{{ $c->attachments_count }} file(s)</span>
            @else
              <span class="muted">—</span>
            @endif
          </td>
          <td class="small">{{ $c->created_at->format('M j, Y') }}<br>{{ $c->created_at->diffForHumans() }}</td>
          <td class="actions">
            <a class="btn sm" href="{{ route('admin.claims.show', $c) }}">{{ __('fedex.review') }}</a>
          </td>
        </tr>
      @empty
        <tr><td colspan="9">
          <div class="empty-state">
            <h3>{{ __('fedex.no_claims') }}</h3>
            <p>{{ __('fedex.no_claims_admin_hint') }}</p>
          </div>
        </td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $claims->links() }}</div>

<div class="card claim-settings-card" id="claim-settings">
  <div class="card-title">
    <h2 style="margin:0">Claim page wording</h2>
    <span class="badge grey">Customers see this</span>
  </div>
  <p class="small" style="margin-top:0">These values power the response promise, the payment explanation and the status note on every claim page and in the help panel. Leave a box empty to use the default wording.</p>
  <form method="POST" action="{{ route('admin.claims.settings.update') }}">
    @csrf
    <div class="claim-settings-grid">
      <div>
        <label class="f" for="claims_response_hours">Reply promise (hours)</label>
        <input id="claims_response_hours" type="number" name="claims_response_hours" min="1" max="336" value="{{ old('claims_response_hours', $settings['response_hours']) }}" required>
        <p class="small upload-hint">Currently shown: <b>We reply within {{ $responseHours }} hours.</b></p>
      </div>
      <div>
        <label class="f" for="claims_payment_note">How payment works</label>
        <textarea id="claims_payment_note" name="claims_payment_note" rows="3" placeholder="{{ \App\Models\Claim::DEFAULT_PAYMENT_NOTE }}">{{ old('claims_payment_note', $settings['payment_note']) }}</textarea>
        <p class="small upload-hint">Shown on claim pages and in the claims help panel.</p>
      </div>
      <div>
        <label class="f" for="claims_status_message">Plain status note</label>
        <textarea id="claims_status_message" name="claims_status_message" rows="3" placeholder="{{ \App\Models\Claim::DEFAULT_STATUS_MESSAGE }}">{{ old('claims_status_message', $settings['status_message']) }}</textarea>
        <p class="small upload-hint">Shown in the “About your claim” card on the customer claim page.</p>
      </div>
    </div>
    <div class="claim-actions">
      <button class="btn orange" type="submit">Save claim settings</button>
    </div>
  </form>
</div>
@endsection
