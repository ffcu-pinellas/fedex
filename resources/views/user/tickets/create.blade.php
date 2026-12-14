@extends('layouts.portal')
@section('title', __('claims.tickets.new_title'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
<div class="claim-wrap claim-wrap-portal">
  <div class="page-head">
    <div>
      <a class="small" href="{{ route('user.tickets.index') }}">← {{ __('claims.tickets.back') }}</a>
      <h1 class="page" style="margin-top:6px">{{ __('claims.tickets.new_title') }}</h1>
      <p class="subtitle" style="margin-bottom:0">{{ __('claims.tickets.intro', ['hours' => $responseHours]) }}</p>
    </div>
  </div>

  <div class="claim-promise" role="note">
    <span class="claim-promise-dot" aria-hidden="true"></span>
    <div>
      <b>{{ __('claims.promise', ['hours' => $responseHours]) }}</b>
      <span>{{ __('claims.tickets.promise_note') }}</span>
    </div>
  </div>

  <div class="card" style="max-width:860px">
    <p class="small" style="margin-top:0">
      {{ __('claims.tickets.signed_in_as', ['name' => $name, 'email' => $email]) }}
    </p>
    @if($claimReference)
      <p class="claim-ref-line"><span class="badge amber">{{ __('claims.tickets.claim_label') }}</span> <b>{{ $claimReference }}</b></p>
    @endif
    @if($tracking !== '')
      <p class="claim-ref-line"><span class="badge blue">{{ __('claims.tickets.tracking_label_short') }}</span> <b class="mono">{{ $tracking }}</b></p>
    @endif

    <form method="POST" action="{{ route('user.tickets.store') }}" enctype="multipart/form-data">
      @csrf
      @if($claimReference)
        <input type="hidden" name="claim_reference" value="{{ $claimReference }}">
      @endif
      <label class="f" for="ticket-subject">{{ __('claims.tickets.subject_label') }}</label>
      <input id="ticket-subject" type="text" name="subject" value="{{ old('subject', $subject) }}" placeholder="{{ __('claims.tickets.subject_placeholder') }}" required>

      <div class="frow">
        <div>
          <label class="f" for="ticket-tracking">{{ __('claims.tickets.tracking_label') }}</label>
          <input id="ticket-tracking" type="text" name="tracking_number" value="{{ old('tracking_number', $tracking) }}" placeholder="12-digit tracking number" inputmode="numeric" autocomplete="off">
        </div>
        <div>
          <label class="f" for="ticket-priority">{{ __('claims.tickets.priority_label') }}</label>
          <select id="ticket-priority" name="priority">
            <option value="normal" {{ old('priority') === 'normal' ? 'selected' : '' }}>{{ __('claims.tickets.priorities.normal') }}</option>
            <option value="low" {{ old('priority') === 'low' ? 'selected' : '' }}>{{ __('claims.tickets.priorities.low') }}</option>
            <option value="high" {{ old('priority') === 'high' ? 'selected' : '' }}>{{ __('claims.tickets.priorities.high') }}</option>
            <option value="urgent" {{ old('priority') === 'urgent' ? 'selected' : '' }}>{{ __('claims.tickets.priorities.urgent') }}</option>
          </select>
        </div>
      </div>

      <label class="f" for="ticket-message">{{ __('claims.tickets.message_label') }}</label>
      <textarea id="ticket-message" name="message" rows="6" placeholder="{{ __('claims.tickets.message_placeholder') }}" required>{{ old('message') }}</textarea>

      <div class="evidence-form-block">
        <h2 class="section-title">{{ __('claims.tickets.evidence_heading') }}</h2>
        <p class="small upload-hint">{{ __('claims.tickets.evidence_hint') }}</p>
        @include('partials.evidence-fields', ['idPrefix' => 'ticket-create', 'withKind' => false])
      </div>

      <div class="claim-actions">
        <button class="btn orange" type="submit">{{ __('claims.tickets.submit') }}</button>
        <a class="btn light" href="{{ route('user.tickets.index') }}">{{ __('claims.tickets.back') }}</a>
      </div>
      <p class="small" style="margin-top:10px">{!! __('claims.tickets.support_link') !!}</p>
    </form>
  </div>
</div>
@endsection
