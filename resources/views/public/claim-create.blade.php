@extends('layouts.public')
@section('title', __('ui.public.claim-create.file_a_claim_fedex'))
@section('content')
<div style="max-width:820px;margin:0 auto;padding:10px 16px 24px;font-family:FedExSans,Arial,sans-serif">
  <h1 style="font-size:30px;font-weight:500;margin:0 0 8px">{{ __('ui.public.claim-create.file_a_claim') }}</h1>
  <p style="color:#58595b">{{ __('ui.public.claim-create.tell_us_what_happened_with_your_shipment_delay') }}</p>
  
  <div class="card">
    <form method="POST" action="{{ route('portal.claims.store') }}">
      @csrf
      <div class="frow">
        <div><label class="f">{{ __('ui.common.fields.full_name') }}</label><input type="text" name="name" value="{{ old('name', $user->name ?? '') }}" required></div>
        <div><label class="f">{{ __('ui.common.fields.email') }}</label><input type="email" name="email" value="{{ old('email', $user->email ?? '') }}" required></div>
      </div>
      <div class="frow">
        <div><label class="f">{{ __('ui.common.fields.tracking_number_2') }}</label><input type="text" name="tracking_number" value="{{ old('tracking_number', $tracking) }}"></div>
        <div><label class="f">Claim amount ($) — if known</label><input type="number" step="0.01" min="0" name="amount" value="{{ old('amount') }}"></div>
      </div>
      <label class="f">{{ __('ui.public.claim-create.what_happened') }}</label>
      <select name="type" required>
        @foreach(\App\Models\Claim::TYPES as $code => $label)<option value="{{ $code }}" {{ old('type') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
      </select>
      <label class="f">{{ __('ui.common.fields.subject') }}</label>
      <input type="text" name="subject" value="{{ old('subject') }}" required placeholder="{{ __('ui.public.claim-create.e_g_package_arrived_damaged') }}">
      <label class="f">{{ __('ui.common.fields.details') }}</label>
      <textarea name="description" rows="6" required placeholder="{{ __('ui.public.claim-create.when_did_it_happen_what_was_in_the_package_and') }}">{{ old('description') }}</textarea>
      <div style="margin-top:16px"><button class="btn orange" type="submit">{{ __('ui.common.actions.submit_claim') }}</button></div>
    </form>
  </div>
  @auth<p style="margin-top:16px"><a href="{{ route('user.claims.index') }}" style="color:#007ab7">{{ __('ui.public.claim-create.view_your_claims_in_your_account') }}</a></p>@endauth
</div>
@endsection
