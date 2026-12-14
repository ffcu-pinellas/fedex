@extends('layouts.portal')
@section('title', __('staff.pay_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.pay_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">
      {{ __('staff.rate_label') }}:
      <b>{{ $detail ? \App\Models\StaffLedgerEntry::formatCents($detail->hourlyRateCents()) . __('staff.per_hour') : __('staff.rate_not_set') }}</b>
      · {{ __('staff.pay_schedule') }}: <b>{{ ucfirst(str_replace('_', ' ', $detail->pay_schedule ?? 'biweekly')) }}</b>
      · {{ __('staff.next_pay_date') }}: <b>{{ $detail?->next_pay_date?->format('M j, Y') ?? '—' }}</b>
    </p>
  </div>
  <div class="actions">
    <a class="btn orange" href="#request-payout">{{ __('staff.request_payout') }}</a>
  </div>
</div>
@include('staff._nav')

<div class="grid">
  <div class="kpi green">
    <span class="lbl">{{ __('staff.available_balance') }}</span>
    <span class="num">{{ \App\Models\StaffLedgerEntry::formatCents($balance['available_cents']) }}</span>
    <span class="hint">{{ __('staff.balance_raw', ['amount' => \App\Models\StaffLedgerEntry::formatCents($balance['balance_cents'])]) }}</span>
  </div>
  <div class="kpi">
    <span class="lbl">{{ __('staff.earned') }}</span>
    <span class="num">{{ \App\Models\StaffLedgerEntry::formatCents($balance['earned_cents']) }}</span>
    <span class="hint">{{ __('staff.clocked_earnings') }}</span>
  </div>
  <div class="kpi">
    <span class="lbl">{{ __('staff.credits') }}</span>
    <span class="num">{{ \App\Models\StaffLedgerEntry::formatCents($balance['credits_cents']) }}</span>
    <span class="hint">{{ __('staff.bonuses_reimbursements') }}</span>
  </div>
  <div class="kpi orange">
    <span class="lbl">{{ __('staff.debts_holds') }}</span>
    <span class="num">{{ \App\Models\StaffLedgerEntry::formatCents($balance['debts_cents'] + $balance['holds_cents']) }}</span>
    <span class="hint">{{ __('staff.debts') }} {{ \App\Models\StaffLedgerEntry::formatCents($balance['debts_cents']) }} · {{ __('staff.holds') }} {{ \App\Models\StaffLedgerEntry::formatCents($balance['holds_cents']) }}</span>
  </div>
</div>

<div class="card" id="request-payout">
  <div class="card-title"><h2>{{ __('staff.request_payout') }}</h2></div>
  <p class="small" style="margin-top:0">{{ __('staff.payout_cap_hint') }}</p>
  <form method="POST" action="{{ route('staff.payouts.store') }}">
    @csrf
    <div class="frow3">
      <div>
        <label class="f" for="payout-amount">{{ __('staff.amount') }} *</label>
        <input id="payout-amount" type="number" step="0.01" min="0.01" name="amount"
               value="{{ $suggestedCents > 0 ? \App\Models\StaffLedgerEntry::formatAmount($suggestedCents) : '' }}" required>
      </div>
      <div>
        <label class="f" for="payout-period-start">{{ __('staff.period_start') }}</label>
        <input id="payout-period-start" type="date" name="period_start">
      </div>
      <div>
        <label class="f" for="payout-period-end">{{ __('staff.period_end') }}</label>
        <input id="payout-period-end" type="date" name="period_end">
      </div>
    </div>
    <label class="f" for="payout-notes">{{ __('staff.notes') }}</label>
    <input id="payout-notes" type="text" name="notes" maxlength="1000" placeholder="{{ __('staff.payout_notes_placeholder') }}">
    <div style="margin-top:14px"><button class="btn orange" type="submit">{{ __('staff.submit_request') }}</button></div>
  </form>
</div>

<div class="card flush">
  <div class="card-pad">
    <div class="card-title"><h2>{{ __('staff.my_requests') }}</h2></div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.amount') }}</th>
          <th>{{ __('staff.period') }}</th>
          <th>{{ __('staff.table_status') }}</th>
          <th>{{ __('staff.method') }}</th>
          <th>{{ __('staff.requested') }}</th>
          <th class="actions">{{ __('staff.table_actions') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($mine as $payout)
        <tr>
          <td><b>{{ \App\Models\StaffLedgerEntry::formatCents($payout->amountCents()) }}</b></td>
          <td>{{ $payout->period_start?->format('M j') ?? '—' }} – {{ $payout->period_end?->format('M j') ?? '—' }}</td>
          <td>
            <span class="badge {{ $payout->status === 'paid' ? 'green' : ($payout->status === 'rejected' ? 'red' : ($payout->status === 'approved' ? 'amber' : '')) }}">{{ ucfirst($payout->status) }}</span>
            @if($payout->rejection_reason)<div class="small">{{ $payout->rejection_reason }}</div>@endif
          </td>
          <td>{{ $payout->method ? ucwords(str_replace('_', ' ', $payout->method)) : ($detail?->payment_method ? ucwords(str_replace('_', ' ', $detail->payment_method)) : '—') }}</td>
          <td>{{ $payout->created_at->format('M j, Y') }}</td>
          <td class="actions"><a class="btn sm light" href="{{ route('staff.payouts.paystub', $payout) }}">{{ __('staff.paystub') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="6">{{ __('staff.no_requests') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="card flush">
  <div class="card-pad">
    <div class="card-title"><h2>{{ __('staff.ledger_history') }}</h2></div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_date') }}</th>
          <th>{{ __('staff.table_type') }}</th>
          <th>{{ __('staff.table_amount') }}</th>
          <th>{{ __('staff.table_paid') }}</th>
          <th>{{ __('staff.table_status') }}</th>
          <th>{{ __('staff.table_details') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($entries as $entry)
        <tr>
          <td>{{ $entry->entry_date?->format('M j, Y') ?? $entry->created_at->format('M j, Y') }}</td>
          <td><span class="badge {{ $entry->type === 'debt' ? 'red' : ($entry->type === 'payout_hold' ? 'amber' : 'green') }}">{{ ucwords(str_replace('_', ' ', $entry->type)) }}</span></td>
          <td>{{ \App\Models\StaffLedgerEntry::formatCents($entry->amount_cents) }}</td>
          <td>{{ \App\Models\StaffLedgerEntry::formatCents($entry->paid_cents) }}</td>
          <td>{{ ucwords(str_replace('_', ' ', $entry->status)) }}</td>
          <td class="small">{{ $entry->description ?: '—' }}</td>
        </tr>
      @empty
        <tr><td colspan="6">{{ __('staff.no_entries') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

@if($canReview && $pending->isNotEmpty())
<div class="card" id="payout-review">
  <div class="card-title">
    <h2>{{ __('staff.payout_review_title') }}</h2>
    <span class="badge amber">{{ $pending->count() }}</span>
  </div>
  @foreach($pending as $payout)
    <article class="task-item">
      <div class="task-item-head">
        <b>{{ $payout->user?->name }}</b>
        <span class="badge">{{ \App\Models\StaffLedgerEntry::formatCents($payout->amountCents()) }}</span>
      </div>
      <div class="task-item-meta">
        <span>{{ $payout->period_start?->format('M j') ?? '—' }} – {{ $payout->period_end?->format('M j') ?? '—' }}</span>
        <span>{{ __('staff.requested') }} {{ $payout->created_at->format('M j, Y') }}</span>
        @if($payout->notes)<span>{{ $payout->notes }}</span>@endif
      </div>
      <form method="POST" action="{{ route('staff.payouts.review', $payout) }}" enctype="multipart/form-data" style="margin-top:12px">
        @csrf
        <div class="frow3">
          <div>
            <label class="f" for="payout-decision-{{ $payout->id }}">{{ __('staff.decision') }}</label>
            <select id="payout-decision-{{ $payout->id }}" name="decision">
              <option value="approved">{{ __('staff.approve') }}</option>
              <option value="paid">{{ __('staff.mark_paid') }}</option>
              <option value="rejected">{{ __('staff.reject') }}</option>
            </select>
          </div>
          <div>
            <label class="f" for="payout-reason-{{ $payout->id }}">{{ __('staff.rejection_reason_optional') }}</label>
            <input id="payout-reason-{{ $payout->id }}" type="text" name="rejection_reason" placeholder="{{ __('staff.rejection_reason') }}">
          </div>
          <div>
            <label class="f" for="payout-proof-{{ $payout->id }}">{{ __('staff.proof') }}</label>
            <input id="payout-proof-{{ $payout->id }}" type="file" name="proof" class="small" accept=".jpg,.jpeg,.png,.webp,.pdf">
          </div>
        </div>
        <div style="margin-top:12px"><button class="btn sm" type="submit">{{ __('staff.save') }}</button></div>
      </form>
    </article>
  @endforeach
</div>
@endif
@endsection
