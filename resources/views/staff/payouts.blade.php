@extends('layouts.portal')
@section('title', __('staff.pay_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.pay_title') }}</h1>
    <p class="subtitle">
      {{ __('staff.rate_label') }}:
      <b>{{ $detail ? \App\Models\StaffLedgerEntry::formatCents($detail->hourlyRateCents()) . __('staff.per_hour') : __('staff.rate_not_set') }}</b>
      · {{ __('staff.pay_schedule') }}: <b>{{ ucfirst(str_replace('_', ' ', $detail->pay_schedule ?? 'biweekly')) }}</b>
      · {{ __('staff.next_pay_date') }}: <b>{{ $detail?->next_pay_date?->format('M j, Y') ?? '—' }}</b>
    </p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.timesheet') }}">{{ __('staff.nav_timesheet') }}</a>
    <a class="btn light" href="{{ route('staff.profile') }}">{{ __('staff.nav_profile') }}</a>
  </div>
</div>

<div class="grid">
  <div class="kpi green">
    <span class="small" style="color:#e5f6e8">{{ __('staff.available_balance') }}</span>
    <b style="font-size:26px">{{ \App\Models\StaffLedgerEntry::formatCents($balance['available_cents']) }}</b>
    <span class="small" style="color:#e5f6e8">{{ __('staff.balance_raw', ['amount' => \App\Models\StaffLedgerEntry::formatCents($balance['balance_cents'])]) }}</span>
  </div>
  <div class="kpi">
    <span class="small" style="color:#e8dcf5">{{ __('staff.earned') }}</span>
    <b style="font-size:26px">{{ \App\Models\StaffLedgerEntry::formatCents($balance['earned_cents']) }}</b>
    <span class="small" style="color:#e8dcf5">{{ __('staff.clocked_earnings') }}</span>
  </div>
  <div class="kpi">
    <span class="small" style="color:#e8dcf5">{{ __('staff.credits') }}</span>
    <b style="font-size:26px">{{ \App\Models\StaffLedgerEntry::formatCents($balance['credits_cents']) }}</b>
    <span class="small" style="color:#e8dcf5">{{ __('staff.bonuses_reimbursements') }}</span>
  </div>
  <div class="kpi orange">
    <span class="small" style="color:#fff2e2">{{ __('staff.debts_holds') }}</span>
    <b style="font-size:26px">{{ \App\Models\StaffLedgerEntry::formatCents($balance['debts_cents'] + $balance['holds_cents']) }}</b>
    <span class="small" style="color:#fff2e2">{{ __('staff.debts') }} {{ \App\Models\StaffLedgerEntry::formatCents($balance['debts_cents']) }} · {{ __('staff.holds') }} {{ \App\Models\StaffLedgerEntry::formatCents($balance['holds_cents']) }}</span>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.request_payout') }}</h2></div>
  <p class="small">{{ __('staff.payout_cap_hint') }}</p>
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
    <div style="margin-top:12px"><button class="btn orange" type="submit">{{ __('staff.submit_request') }}</button></div>
  </form>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.my_requests') }}</h2></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.amount') }}</th>
          <th>{{ __('staff.period') }}</th>
          <th>{{ __('staff.table_status') }}</th>
          <th>{{ __('staff.method') }}</th>
          <th>{{ __('staff.requested') }}</th>
          <th>{{ __('staff.table_actions') }}</th>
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
          <td><a class="btn sm light" href="{{ route('staff.payouts.paystub', $payout) }}">{{ __('staff.paystub') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="6">{{ __('staff.no_requests') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.ledger_history') }}</h2></div>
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
<div class="card">
  <div class="card-title"><h2>{{ __('staff.pending_queue') }}</h2><span class="badge amber">{{ $pending->count() }}</span></div>
  @foreach($pending as $payout)
    <div style="border:1px solid var(--line);border-radius:8px;padding:14px 16px;margin-top:12px;display:flex;gap:12px;flex-wrap:wrap;align-items:center">
      <div style="flex:1;min-width:220px">
        <b>{{ $payout->user?->name }}</b> — {{ \App\Models\StaffLedgerEntry::formatCents($payout->amountCents()) }}
        <div class="small">
          {{ $payout->period_start?->format('M j') ?? '' }} – {{ $payout->period_end?->format('M j') ?? '' }}
          · {{ $payout->created_at->format('M j, Y') }}
          @if($payout->notes) · {{ $payout->notes }}@endif
        </div>
      </div>
      <form method="POST" action="{{ route('staff.payouts.review', $payout) }}" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        @csrf
        <select name="decision" aria-label="{{ __('staff.decision') }}">
          <option value="approved">{{ __('staff.approve') }}</option>
          <option value="paid">{{ __('staff.mark_paid') }}</option>
          <option value="rejected">{{ __('staff.reject') }}</option>
        </select>
        <input type="text" name="rejection_reason" placeholder="{{ __('staff.rejection_reason') }}" style="min-width:160px">
        <input type="file" name="proof" class="small" accept=".jpg,.jpeg,.png,.webp,.pdf">
        <button class="btn sm" type="submit">{{ __('staff.save') }}</button>
      </form>
    </div>
  @endforeach
</div>
@endif
@endsection
