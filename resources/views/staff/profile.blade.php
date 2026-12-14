@extends('layouts.portal')
@section('title', __('staff.profile_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.profile_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('staff.profile_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.payouts') }}">{{ __('staff.nav_pay') }}</a>
  </div>
</div>
@include('staff._nav')

<div class="frow" style="align-items:start">
  <div class="card">
    <div class="card-title"><h2>{{ __('staff.employment') }}</h2></div>
    <dl class="kv">
      <div><dt>{{ __('staff.staff_id') }}</dt><dd>{{ $detail?->staff_id ?? '—' }}</dd></div>
      <div><dt>{{ __('staff.position') }}</dt><dd>{{ $detail?->position?->name ?? '—' }}</dd></div>
      <div><dt>{{ __('staff.department') }}</dt><dd>{{ $detail?->department ?? '—' }}</dd></div>
      <div><dt>{{ __('staff.hired_at') }}</dt><dd>{{ $detail?->hired_at?->format('M j, Y') ?? '—' }}</dd></div>
      <div><dt>{{ __('staff.hourly_rate') }}</dt><dd>{{ $detail ? \App\Models\StaffLedgerEntry::formatCents($detail->hourlyRateCents()) . __('staff.per_hour') : '—' }} <span class="small">({{ __('staff.rate_locked') }})</span></dd></div>
      <div><dt>{{ __('staff.assigned_officer') }}</dt><dd>{{ $detail?->assignedOfficer?->name ?? '—' }}</dd></div>
    </dl>
  </div>

  <div class="card">
    <div class="card-title"><h2>{{ __('staff.payment_details') }}</h2></div>
    <p class="small" style="margin-top:0">{{ __('staff.payment_privacy') }}</p>
    <dl class="kv">
      <div><dt>{{ __('staff.payment_method') }}</dt><dd>{{ $detail?->payment_method ? ucwords(str_replace('_', ' ', $detail->payment_method)) : '—' }}</dd></div>
      <div><dt>{{ __('staff.bank_name') }}</dt><dd>{{ $detail?->bank_name ?? '—' }}</dd></div>
      <div><dt>{{ __('staff.account_number') }}</dt><dd>{{ $detail?->maskedAccountNumber() ?? '—' }}</dd></div>
      <div><dt>{{ __('staff.routing_number') }}</dt><dd>{{ $detail?->bank_routing_number ? '••••' : '—' }}</dd></div>
      <div><dt>{{ __('staff.payment_verified') }}</dt><dd>@if($detail?->payment_verified)<span class="badge green">{{ __('staff.verified') }}</span>@else<span class="badge amber">{{ __('staff.not_verified') }}</span>@endif</dd></div>
    </dl>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.update_payment_details') }}</h2></div>
  <p class="small" style="margin-top:0">{{ __('staff.payment_form_hint') }}</p>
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
        <p class="field-note">{{ __('staff.account_reentry_hint') }}</p>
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
    <p class="field-note">{{ __('staff.rate_immutable_note') }}</p>
    <div style="margin-top:16px"><button class="btn orange" type="submit">{{ __('staff.save_changes') }}</button></div>
  </form>
</div>
@endsection
