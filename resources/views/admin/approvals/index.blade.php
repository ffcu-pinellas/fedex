@extends('layouts.portal')
@section('title', __('fedex.approvals_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.approvals_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.approvals_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="{{ route('admin.dashboard') }}">{{ __('fedex.dashboard') }}</a>
    <a class="btn light sm" href="{{ route('admin.telegram.setup') }}">{{ __('fedex.telegram_setup') }}</a>
  </div>
</div>

<div class="notice info">
  <p class="small" style="margin:0">{{ __('fedex.approval_telegram_note') }}</p>
</div>

<nav class="status-tabs" aria-label="{{ __('fedex.approvals_title') }}">
  @foreach($filters as $f)
    <a class="status-tab{{ $filter === $f ? ' active' : '' }}"
       href="{{ route('admin.approvals.index', array_filter(['status' => $f, 'action' => $actionFilter, 'q' => $search])) }}"
       @if($filter === $f) aria-current="page" @endif>
      {{ __('fedex.approvals_' . $f) }} <span class="count">{{ $counts[$f] ?? 0 }}</span>
    </a>
  @endforeach
</nav>

<form class="filters" method="GET" action="{{ route('admin.approvals.index') }}">
  <input type="hidden" name="status" value="{{ $filter }}">
  <div>
    <label class="f" for="approval-q">{{ __('fedex.approval_search') }}</label>
    <input id="approval-q" type="search" name="q" value="{{ $search }}" placeholder="{{ __('fedex.approval_search_placeholder') }}">
  </div>
  <div>
    <label class="f" for="approval-action">{{ __('fedex.approval_action_type') }}</label>
    <select id="approval-action" name="action">
      <option value="">{{ __('fedex.approvals_all') }}</option>
      @foreach($actions as $a)
        <option value="{{ $a }}" {{ $actionFilter === $a ? 'selected' : '' }}>@php $actLabel = __('fedex.approval_action_' . $a); @endphp{{ str_starts_with($actLabel, 'fedex.') ? ucwords(str_replace('_',' ', $a)) : $actLabel }}</option>
      @endforeach
    </select>
  </div>
  <button class="btn sm" type="submit">{{ __('fedex.filter') }}</button>
  @if($search !== '' || $actionFilter !== '')
    <a class="btn light sm" href="{{ route('admin.approvals.index', ['status' => $filter]) }}">{{ __('fedex.clear') }}</a>
  @endif
</form>

@if($pendingActions->isEmpty())
  <div class="card">
    <div class="empty-state">
      <h3>{{ __('fedex.approvals_none') }}</h3>
      <p>{{ __('fedex.approvals_none_hint') }}</p>
      @if($filter !== 'all')
        <a class="btn light" href="{{ route('admin.approvals.index', ['status' => 'all']) }}">{{ __('fedex.approvals_all') }}</a>
      @endif
    </div>
  </div>
@else
  <div class="card flush">
    <div class="table-scroll">
      <table class="tbl approvals-table">
        <thead>
          <tr>
            <th>{{ __('fedex.approval') }}</th>
            <th>{{ __('fedex.approval_requester') }}</th>
            <th>{{ __('fedex.approval_subject') }}</th>
            <th>{{ __('fedex.approval_payload') }}</th>
            <th>{{ __('fedex.approval_expiry') }}</th>
            <th>{{ __('fedex.status') }}</th>
            <th class="actions">{{ __('ui.common.fields.actions') }}</th>
          </tr>
        </thead>
        <tbody>
        @foreach($pendingActions as $pending)
          @php
            $state = $pending->statusKey();
            $summary = $pending->payloadSummary();
            $isActionable = $state === 'pending';
          @endphp
          <tr>
            <td>
              <b>#{{ $pending->id }}</b>
              <br><span class="badge">{{ $pending->actionLabel() }}</span>
              <br><code class="small">{{ $pending->action }}</code>
            </td>
            <td>{{ $pending->requester() }}</td>
            <td>{{ $pending->subjectLabel() }}</td>
            <td class="small" style="min-width:200px;max-width:340px">
              @if($summary !== '')
                {{ $summary }}
              @else
                <span class="muted">—</span>
              @endif
            </td>
            <td class="small">
              @if($pending->expires_at)
                <span class="countdown" data-countdown data-expires-at="{{ $pending->expires_at->toIso8601String() }}" data-expired-label="{{ __('fedex.approval_expired') }}" data-prefix="{{ __('fedex.approval_expires_in') }}">{{ $pending->expiryLabel() }}</span>
                <br><span class="muted">{{ $pending->expires_at->format('M j, Y g:i A') }}</span>
              @else
                <span class="muted">{{ __('fedex.approval_no_expiry') }}</span>
              @endif
            </td>
            <td>
              <span class="badge {{ $pending->statusColor() }}">{{ $pending->statusLabel() }}</span>
              @if($state === 'done')
                <br><span class="small">{{ $pending->executed_by }} · {{ optional($pending->executed_at)->format('M j, g:i A') }}</span>
              @elseif($state === 'rejected')
                <br><span class="small">{{ $pending->rejected_by }}@if($pending->rejection_reason) — {{ $pending->rejection_reason }}@endif</span>
              @elseif($state === 'expired')
                <br><span class="small">{{ __('fedex.approval_expired_note') }}</span>
              @endif
            </td>
            <td class="actions">
              @if($isActionable)
                <div class="approval-actions">
                  <form method="POST" action="{{ route('admin.approvals.approve', $pending) }}" data-confirm="{{ __('fedex.approval_confirm_approve') }}">
                    @csrf
                    <button class="btn sm green" type="submit">{{ __('fedex.approval_approve') }}</button>
                  </form>
                  <details class="reject-details">
                    <summary class="btn sm light">{{ __('fedex.approval_reject') }}</summary>
                    <form method="POST" action="{{ route('admin.approvals.reject', $pending) }}" class="reject-form">
                      @csrf
                      <label class="f" for="reject-reason-{{ $pending->id }}">{{ __('fedex.approval_reject_reason') }}</label>
                      <textarea id="reject-reason-{{ $pending->id }}" name="reason" rows="2" maxlength="255" placeholder="{{ __('fedex.approval_reject_reason_placeholder') }}"></textarea>
                      <button class="btn sm danger" type="submit">{{ __('fedex.approval_reject') }}</button>
                    </form>
                  </details>
                </div>
              @elseif($state === 'expired')
                <form method="POST" action="{{ route('admin.approvals.reject', $pending) }}" data-confirm="{{ __('fedex.approval_confirm_reject') }}">
                  @csrf
                  <input type="hidden" name="reason" value="Expired before approval">
                  <button class="btn sm light" type="submit">{{ __('fedex.approval_reject') }}</button>
                </form>
              @else
                <span class="muted small">{{ $pending->executed_by ?? $pending->rejected_by ?? '—' }}</span>
              @endif
            </td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
  </div>
  <div class="pager">{{ $pendingActions->links() }}</div>
@endif
@endsection
