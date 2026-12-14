@extends('layouts.portal')
@section('title', __('staff.profile_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.profile_title') }}</h1>
    <p class="subtitle">{{ __('staff.profile_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.dashboard') }}">{{ __('staff.nav_dashboard') }}</a>
    <a class="btn light" href="{{ route('staff.payouts') }}">{{ __('staff.nav_pay') }}</a>
  </div>
</div>

<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr))">
  <div class="card">
    <div class="card-title"><h2>{{ __('staff.employment') }}</h2></div>
    <div class="table-scroll">
      <table class="tbl">
        <tbody>
          <tr><th style="width:180px">{{ __('staff.staff_id') }}</th><td>{{ $detail?->staff_id ?? '—' }}</td></tr>
          <tr><th>{{ __('staff.position') }}</th><td>{{ $detail?->position?->name ?? '—' }}</td></tr>
          <tr><th>{{ __('staff.department') }}</th><td>{{ $detail?->department ?? '—' }}</td></tr>
          <tr><th>{{ __('staff.hired_at') }}</th><td>{{ $detail?->hired_at?->format('M j, Y') ?? '—' }}</td></tr>
          <tr><th>{{ __('staff.hourly_rate') }}</th><td>{{ $detail ? \App\Models\StaffLedgerEntry::formatCents($detail->hourlyRateCents()) . __('staff.per_hour') : '—' }} <span class="small">({{ __('staff.rate_locked') }})</span></td></tr>
          <tr><th>{{ __('staff.assigned_officer') }}</th><td>{{ $detail?->assignedOfficer?->name ?? '—' }}</td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-title"><h2>{{ __('staff.payment_details') }}</h2></div>
    <p class="small">{{ __('staff.payment_privacy') }}</p>
    <div class="table-scroll">
      <table class="tbl">
        <tbody>
          <tr><th style="width:180px">{{ __('staff.payment_method') }}</th><td>{{ $detail?->payment_method ? ucwords(str_replace('_', ' ', $detail->payment_method)) : '—' }}</td></tr>
          <tr><th>{{ __('staff.bank_name') }}</th><td>{{ $detail?->bank_name ?? '—' }}</td></tr>
          <tr><th>{{ __('staff.account_number') }}</th><td>{{ $detail?->maskedAccountNumber() ?? '—' }}</td></tr>
          <tr><th>{{ __('staff.routing_number') }}</th><td>{{ $detail?->bank_routing_number ? '••••' : '—' }}</td></tr>
          <tr><th>{{ __('staff.payment_verified') }}</th><td>{!! $detail?->payment_verified ? '<span class="badge green">' . __('staff.verified') . '</span>' : '<span class="badge amber">' . __('staff.not_verified') . '</span>' !!}</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.update_payment_details') }}</h2></div>
  <form method="POST" action="{{ route('staff.profile.update') }}">
    @csrf
    <div class="frow3">
      <div>
        <label class="f" for="profile-payment-method">{{ __('staff.payment_method') }} *</label>
        <select id="profile-payment-method" name="payment_method" required>
          @foreach($paymentMethods as $method)
            <option value="{{ $method }}" {{ ($detail?->payment_method ?? 'paycheck') === $method ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $method)) }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="f" for="profile-pay-schedule">{{ __('staff.pay_schedule') }} *</label>
        <select id="profile-pay-schedule" name="pay_schedule" required>
          @foreach($paySchedules as $schedule)
            <option value="{{ $schedule }}" {{ ($detail?->pay_schedule ?? 'biweekly') === $schedule ? 'selected' : '' }}>{{ ucfirst($schedule) }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="f" for="profile-bank-name">{{ __('staff.bank_name') }}</label>
        <input id="profile-bank-name" type="text" name="bank_name" maxlength="120" value="{{ $detail?->bank_name }}">
      </div>
    </div>
    <div class="frow3">
      <div>
        <label class="f" for="profile-account">{{ __('staff.account_number') }}</label>
        <input id="profile-account" type="text" name="bank_account_number" maxlength="40" autocomplete="off"
               placeholder="{{ $detail?->maskedAccountNumber() ?? __('staff.enter_new_account') }}">
        <span class="small">{{ __('staff.account_reentry_hint') }}</span>
      </div>
      <div>
        <label class="f" for="profile-routing">{{ __('staff.routing_number') }}</label>
        <input id="profile-routing" type="text" name="bank_routing_number" maxlength="20" autocomplete="off" placeholder="••••">
      </div>
      <div>
        <label class="f" for="profile-check-payable">{{ __('staff.check_payable_to') }}</label>
        <input id="profile-check-payable" type="text" name="check_payable_to" maxlength="160" value="{{ $detail?->check_payable_to }}">
      </div>
    </div>
    <label class="f" for="profile-check-address">{{ __('staff.check_address') }}</label>
    <input id="profile-check-address" type="text" name="check_address" maxlength="500" value="{{ $detail?->check_address }}">
    <p class="small">{{ __('staff.rate_immutable_note') }}</p>
    <div style="margin-top:12px"><button class="btn orange" type="submit">{{ __('staff.save') }}</button></div>
  </form>
</div>
@endsection
