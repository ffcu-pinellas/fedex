@extends('layouts.portal')
@section('title', $staffUser ? __('staff.edit_staff') : __('staff.create_staff'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ $staffUser ? __('staff.edit_staff') : __('staff.create_staff') }}</h1>
    <p class="subtitle">{{ $staffUser ? $staffUser->name . ' · ' . $staffUser->email : __('staff.create_staff_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ $staffUser ? route('admin.staff.show', $staffUser) : route('admin.staff.index') }}">{{ __('staff.back') }}</a>
  </div>
</div>
@include('admin.staff._nav')

<div class="card">
  <form method="POST" action="{{ $staffUser ? route('admin.staff.update', $staffUser) : route('admin.staff.store') }}">
    @csrf
    @if($staffUser) @method('PUT') @endif

    <div class="frow3">
      <div>
        <label class="f" for="form-user">{{ __('staff.staff_user') }} *</label>
        @if($staffUser)
          <input id="form-user" type="text" value="{{ $staffUser->name }} ({{ $staffUser->email }})" readonly>
          <input type="hidden" name="user_id" value="{{ $staffUser->id }}">
        @else
          <select id="form-user" name="user_id" required>
            <option value="">{{ __('staff.select_user') }}</option>
            @foreach($availableUsers as $candidate)
              <option value="{{ $candidate->id }}" {{ (int) old('user_id') === (int) $candidate->id ? 'selected' : '' }}>{{ $candidate->name }} — {{ $candidate->email }} ({{ ucwords(str_replace('_', ' ', $candidate->role)) }})</option>
            @endforeach
          </select>
          <span class="small">{{ __('staff.available_staff_hint') }}</span>
        @endif
      </div>
      <div>
        <label class="f" for="form-staff-id">{{ __('staff.staff_id') }}</label>
        <input id="form-staff-id" type="text" name="staff_id" maxlength="40" value="{{ old('staff_id', $detail?->staff_id) }}">
      </div>
      <div>
        <label class="f" for="form-position">{{ __('staff.position') }}</label>
        <select id="form-position" name="position_id">
          <option value="">{{ __('staff.none') }}</option>
          @foreach($positions as $position)
            <option value="{{ $position->id }}" {{ (int) old('position_id', $detail?->position_id) === (int) $position->id ? 'selected' : '' }}>{{ $position->name }}@if(! $position->is_active) ({{ __('staff.inactive') }})@endif</option>
          @endforeach
        </select>
        <label class="f" for="form-custom-position">{{ __('staff.custom_position') }}</label>
        <input id="form-custom-position" type="text" name="custom_position" maxlength="120" value="{{ old('custom_position') }}" placeholder="{{ __('staff.custom_position_placeholder') }}">
        <span class="small">{{ __('staff.custom_position_hint') }}</span>
      </div>
    </div>

    <div class="frow3">
      <div>
        <label class="f" for="form-department">{{ __('staff.department') }}</label>
        <input id="form-department" type="text" name="department" maxlength="120" value="{{ old('department', $detail?->department) }}">
      </div>
      <div>
        <label class="f" for="form-hired-at">{{ __('staff.hired_at') }}</label>
        <input id="form-hired-at" type="date" name="hired_at" value="{{ old('hired_at', $detail?->hired_at?->toDateString()) }}">
      </div>
      <div>
        <label class="f" for="form-rate">{{ __('staff.hourly_rate') }} ({{ __('staff.per_hour') }})</label>
        <input id="form-rate" type="number" step="0.01" min="0" name="hourly_rate" value="{{ old('hourly_rate', $detail?->hourly_rate) }}">
      </div>
    </div>

    <div class="frow3">
      <div>
        <label class="f" for="form-pay-schedule">{{ __('staff.pay_schedule') }} *</label>
        <select id="form-pay-schedule" name="pay_schedule" required>
          @foreach(\App\Models\StaffDetail::PAY_SCHEDULES as $schedule)
            <option value="{{ $schedule }}" {{ old('pay_schedule', $detail?->pay_schedule ?? 'biweekly') === $schedule ? 'selected' : '' }}>{{ ucfirst($schedule) }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="f" for="form-next-pay">{{ __('staff.next_pay_date') }}</label>
        <input id="form-next-pay" type="date" name="next_pay_date" value="{{ old('next_pay_date', $detail?->next_pay_date?->toDateString()) }}">
      </div>
      <div>
        <label class="f" for="form-payment-method">{{ __('staff.payment_method') }} *</label>
        <select id="form-payment-method" name="payment_method" required>
          @foreach(\App\Models\StaffDetail::PAYMENT_METHODS as $method)
            <option value="{{ $method }}" {{ old('payment_method', $detail?->payment_method ?? 'paycheck') === $method ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $method)) }}</option>
          @endforeach
        </select>
      </div>
    </div>

    <div class="frow3">
      <div>
        <label class="f" for="form-assigned-officer">{{ __('staff.assigned_officer') }}</label>
        <select id="form-assigned-officer" name="assigned_officer_id">
          <option value="">{{ __('staff.none') }}</option>
          @foreach($officers as $officer)
            <option value="{{ $officer->id }}" {{ (int) old('assigned_officer_id', $detail?->assigned_officer_id) === (int) $officer->id ? 'selected' : '' }}>{{ $officer->name }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="f" for="form-active">{{ __('staff.active') }}</label>
        <select id="form-active" name="is_active">
          <option value="1" {{ old('is_active', $detail?->is_active ?? true) ? 'selected' : '' }}>{{ __('staff.active') }}</option>
          <option value="0" {{ old('is_active', $detail?->is_active ?? true) ? '' : 'selected' }}>{{ __('staff.inactive') }}</option>
        </select>
      </div>
      @if($staffUser)
      <div>
        <label class="f" for="form-verified">{{ __('staff.payment_verified') }}</label>
        <select id="form-verified" name="payment_verified">
          <option value="1" {{ old('payment_verified', $detail?->payment_verified) ? 'selected' : '' }}>{{ __('staff.verified') }}</option>
          <option value="0" {{ old('payment_verified', $detail?->payment_verified) ? '' : 'selected' }}>{{ __('staff.not_verified') }}</option>
        </select>
      </div>
      @endif
    </div>

    <label class="f" for="form-notes">{{ __('staff.notes') }}</label>
    <textarea id="form-notes" name="notes" rows="3" maxlength="2000">{{ old('notes', $detail?->notes) }}</textarea>

    <div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap">
      <button class="btn orange" type="submit">{{ $staffUser ? __('staff.save_changes') : __('staff.create_staff') }}</button>
      <a class="btn light" href="{{ $staffUser ? route('admin.staff.show', $staffUser) : route('admin.staff.index') }}">{{ __('staff.cancel') }}</a>
    </div>
  </form>
</div>
@endsection
