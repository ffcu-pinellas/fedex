@extends('layouts.portal')
@section('title', __('ui.user.tickets.new_support_ticket'))
@section('content')
<h1 class="page">{{ __('ui.user.tickets.new_support_ticket') }}</h1>
<p class="subtitle">{{ __('ui.user.tickets.tell_us_what_happened_our_support_team_replies') }}</p>

<div class="card" style="max-width:760px">
<form method="POST" action="{{ route('user.tickets.store') }}">
    @csrf
    <label class="f">{{ __('ui.common.fields.subject') }}</label>
    <input type="text" name="subject" value="{{ old('subject') }}" placeholder="{{ __('ui.user.tickets.e_g_missing_package_damaged_box_wrong_delivery') }}" required>

    <label class="f">{{ __('ui.user.tickets.tracking_number_if_this_is_about_a_shipment') }}</label>
    <input type="text" name="tracking_number" value="{{ old('tracking_number', $tracking) }}" placeholder="12-digit tracking number">

    <label class="f">{{ __('ui.common.fields.priority') }}</label>
    <select name="priority">
        <option value="normal" {{ old('priority') === 'normal' ? 'selected' : '' }}>{{ __('ui.common.status.normal') }}</option>
        <option value="low" {{ old('priority') === 'low' ? 'selected' : '' }}>{{ __('ui.common.status.low') }}</option>
        <option value="high" {{ old('priority') === 'high' ? 'selected' : '' }}>{{ __('ui.common.status.high') }}</option>
        <option value="urgent" {{ old('priority') === 'urgent' ? 'selected' : '' }}>{{ __('ui.common.status.urgent') }}</option>
    </select>

    <label class="f">{{ __('ui.common.fields.message') }}</label>
    <textarea name="message" rows="6" placeholder="{{ __('ui.user.tickets.describe_the_problem_what_you_expected_and_any') }}" required>{{ old('message') }}</textarea>

    <div style="display:flex;gap:10px;margin-top:18px;flex-wrap:wrap">
        <button class="btn orange" type="submit">{{ __('ui.common.actions.send_to_support') }}</button>
        <a class="btn light" href="{{ route('user.tickets.index') }}">{{ __('ui.user.tickets.back_to_my_tickets') }}</a>
    </div>
</form>
</div>
@endsection
