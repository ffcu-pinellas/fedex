@extends('layouts.public')
@section('title', __('claims.create.title') . ' | FedEx')
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
@php
  $selectedType = old('type', $type);
@endphp
<div class="claim-wrap">
  <div class="claim-head">
    <h1 class="page">{{ __('claims.create.title') }}</h1>
    <p class="subtitle">{{ __('claims.create.intro', ['hours' => $responseHours]) }}</p>
  </div>

  <div class="claim-promise" role="note">
    <span class="claim-promise-dot" aria-hidden="true"></span>
    <div>
      <b>{{ __('claims.promise', ['hours' => $responseHours]) }}</b>
      <span>{{ __('claims.create.promise_note') }}</span>
    </div>
  </div>

  <div class="claim-grid">
    <div class="card claim-card">
      <form method="POST" action="{{ route('portal.claims.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="frow">
          <div>
            <label class="f" for="claim-name">{{ __('claims.create.name_label') }}</label>
            <input id="claim-name" type="text" name="name" value="{{ old('name', $user->name ?? '') }}" autocomplete="name" required>
          </div>
          <div>
            <label class="f" for="claim-email">{{ __('claims.create.email_label') }}</label>
            <input id="claim-email" type="email" name="email" value="{{ old('email', $user->email ?? '') }}" autocomplete="email" required>
          </div>
        </div>
        <div class="frow">
          <div>
            <label class="f" for="claim-tracking">{{ __('claims.create.tracking_label') }}</label>
            <input id="claim-tracking" type="text" name="tracking_number" value="{{ old('tracking_number', $tracking) }}" inputmode="numeric" autocomplete="off">
            <p class="small upload-hint">{{ __('claims.create.tracking_hint') }}</p>
          </div>
          <div>
            <label class="f" for="claim-amount">{{ __('claims.create.amount_label') }}</label>
            <input id="claim-amount" type="number" step="0.01" min="0" name="amount" value="{{ old('amount') }}" inputmode="decimal">
          </div>
        </div>
        <label class="f" for="claim-type">{{ __('claims.create.type_label') }}</label>
        <select id="claim-type" name="type" required>
          @foreach(\App\Models\Claim::TYPES as $code => $label)
            <option value="{{ $code }}"@if($selectedType === $code) selected @endif>{{ __('claims.types.' . $code) }}</option>
          @endforeach
        </select>
        <label class="f" for="claim-subject">{{ __('claims.create.subject_label') }}</label>
        <input id="claim-subject" type="text" name="subject" value="{{ old('subject') }}" required placeholder="{{ __('claims.create.subject_placeholder') }}">
        <label class="f" for="claim-description">{{ __('claims.create.description_label') }}</label>
        <textarea id="claim-description" name="description" rows="6" required placeholder="{{ __('claims.create.description_placeholder') }}">{{ old('description') }}</textarea>

        <div class="evidence-form-block">
          <h2 class="section-title">{{ __('claims.create.evidence_heading') }}</h2>
          <p class="small upload-hint">{{ __('claims.create.evidence_hint') }}</p>
          @include('partials.evidence-fields', ['idPrefix' => 'claim-create', 'withKind' => true])
        </div>

        <div class="claim-actions">
          <button class="btn orange" type="submit">{{ __('claims.create.submit') }}</button>
          @auth
            <a class="btn light" href="{{ route('user.claims.index') }}">{{ __('claims.create.my_claims') }}</a>
          @else
            <a class="btn light" href="{{ route('portal.login') }}">{{ __('claims.create.sign_in') }}</a>
          @endauth
        </div>
        <p class="small claim-guest-note">{{ __('claims.create.guest_note') }}</p>
      </form>
    </div>

    <aside class="claim-aside">
      @if($tracking !== '')
        <div class="card claim-small-card">
          <p class="small" style="margin:0">{{ __('claims.create.tracking_note', ['tracking' => $tracking]) }}</p>
        </div>
      @endif
      <div class="card claim-small-card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.payment.heading') }}</h2>
        <p style="margin:0 0 10px">{{ $paymentNote }}</p>
        <p class="small" style="margin:0">{{ __('claims.create.response_note', ['hours' => $responseHours]) }}</p>
      </div>
      @include('partials.support-help', ['context' => 'claims', 'tracking' => $tracking !== '' ? $tracking : null])
    </aside>
  </div>
</div>
@endsection
