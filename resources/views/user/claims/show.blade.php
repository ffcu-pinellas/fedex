@extends('layouts.portal')
@section('title', 'Claim CL-' . $claim->id)
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
@php
  $claimRef = 'CL-' . $claim->id;
  $ticketParams = array_filter([
      'claim' => $claimRef,
      'tracking' => $claim->tracking_number,
      'subject' => __('claims.help.subject_claim', ['ref' => $claimRef]),
  ], fn ($v) => $v !== null && $v !== '');
  $contactUrl = route('user.tickets.create', $ticketParams);
@endphp
<div class="claim-wrap claim-wrap-portal">
  <div class="page-head">
    <div>
      <a class="small" href="{{ route('user.claims.index') }}">← {{ __('claims.show.back_my') }}</a>
      <h1 class="page" style="margin-top:6px">CL-{{ $claim->id }}: {{ $claim->subject }}</h1>
      <p class="subtitle" style="margin-bottom:0">
        {{ $claim->typeLabel() }} ·
        <span class="badge {{ $claim->statusColor() }}">{{ __('claims.statuses.' . $claim->status) }}</span> ·
        {{ __('claims.show.filed', ['date' => $claim->created_at->format('M j, Y g:i A')]) }}
      </p>
    </div>
    <div class="actions">
      @if($claim->tracking_number)
        <a class="btn light" href="/portal/track?number={{ rawurlencode($claim->tracking_number) }}">{{ __('claims.show.track') }}</a>
      @endif
      <a class="btn light" href="{{ $contactUrl }}">{{ __('claims.show.contact_link') }}</a>
    </div>
  </div>

  <div class="claim-promise" role="note">
    <span class="claim-promise-dot" aria-hidden="true"></span>
    <div>
      <b>{{ __('claims.promise', ['hours' => $responseHours]) }}</b>
      <span>{{ __('claims.show.promise_note', ['hours' => $responseHours]) }}</span>
    </div>
  </div>

  @include('partials.progress-timeline', [
      'steps' => $claim->timeline(),
      'title' => __('claims.timeline.title'),
      'legend' => __('claims.timeline.legend'),
  ])

  <div class="claim-grid">
    <div class="claim-main">
      <div class="card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.show.details_heading') }}</h2>
        <dl class="kv">
          <div><dt>{{ __('claims.show.status') }}</dt><dd><span class="badge {{ $claim->statusColor() }}">{{ __('claims.statuses.' . $claim->status) }}</span></dd></div>
          <div><dt>{{ __('claims.show.type') }}</dt><dd>{{ $claim->typeLabel() }}</dd></div>
          @if($claim->tracking_number)
            <div><dt>{{ __('claims.show.tracking') }}</dt><dd><a class="mono" href="/portal/track?number={{ rawurlencode($claim->tracking_number) }}">{{ $claim->tracking_number }}</a></dd></div>
          @endif
          @if($claim->shipment?->service)
            <div><dt>{{ __('claims.show.service') }}</dt><dd>{{ $claim->shipment->service->name }}</dd></div>
          @endif
          <div><dt>{{ __('claims.show.amount') }}</dt><dd>{{ $claim->amount ? '$'.number_format((float) $claim->amount, 2) : '—' }}</dd></div>
          <div><dt>{{ __('claims.show.filed_label') }}</dt><dd>{{ $claim->created_at->format('M j, Y g:i A') }}</dd></div>
          @if($claim->decided_at)
            <div><dt>{{ __('claims.show.decided') }}</dt><dd>{{ $claim->decided_at->format('M j, Y g:i A') }}</dd></div>
          @endif
          @if($claim->paid_at)
            <div><dt>{{ __('claims.show.paid') }}</dt><dd>{{ $claim->paid_at->format('M j, Y') }}@if($claim->payment_reference) · {{ __('claims.show.payment_ref') }}: <span class="mono">{{ $claim->payment_reference }}</span>@endif</dd></div>
          @endif
          @if($claim->appealed_at)
            <div><dt>{{ __('claims.show.appealed_at') }}</dt><dd>{{ $claim->appealed_at->format('M j, Y g:i A') }}</dd></div>
          @endif
          @if($claim->appeal_resolved_at)
            <div><dt>{{ __('claims.show.appeal_resolved_at') }}</dt><dd>{{ $claim->appeal_resolved_at->format('M j, Y g:i A') }}</dd></div>
          @endif
        </dl>

        <h3 class="section-title">{{ __('claims.show.description_heading') }}</h3>
        <p style="white-space:pre-wrap;margin:0 0 6px">{{ $claim->description }}</p>
        @if($claim->resolution)
          <div class="notice" style="margin-top:16px"><b>{{ __('claims.show.resolution') }}</b><br>{!! nl2br(e($claim->resolution)) !!}</div>
        @endif

        @include('partials.claim-attachments', ['claim' => $claim, 'isStaff' => false, 'canManage' => $canManageEvidence])

        @if($canManageEvidence)
          <form method="POST" action="{{ route('user.claims.attachments.store', $claim) }}" enctype="multipart/form-data" class="evidence-upload-form">
            @csrf
            <h3 class="section-title">{{ __('claims.evidence.add_heading') }}</h3>
            <p class="small upload-hint">{{ __('claims.evidence.add_hint') }}</p>
            @include('partials.evidence-fields', ['idPrefix' => 'claim-upload', 'withKind' => true])
            <button class="btn orange" type="submit">{{ __('claims.evidence.upload_submit') }}</button>
          </form>
        @else
          <p class="small evidence-locked" style="margin-top:12px">{{ __('claims.evidence.locked_hint') }}</p>
        @endif
      </div>

      <div class="card">
        <div class="card-title">
          <h2 style="margin:0">{{ __('claims.show.conversation_heading') }}</h2>
          <span class="badge grey">{{ $claim->messages->count() }} {{ __('claims.show.messages') }}</span>
        </div>
        @include('partials.claim-thread', ['claim' => $claim, 'isStaff' => false])

        <form method="POST" action="{{ route('user.claims.reply', $claim) }}" class="claim-reply-form">
          @csrf
          <label class="f" for="claim-reply">{{ __('claims.show.reply_heading') }}</label>
          <textarea id="claim-reply" name="body" rows="4" required placeholder="{{ __('claims.show.reply_placeholder') }}">{{ old('body') }}</textarea>
          @error('body')<div class="form-error">{{ $message }}</div>@enderror
          <div class="claim-actions">
            <button class="btn orange" type="submit">{{ __('claims.show.reply_submit') }}</button>
          </div>
          <p class="small upload-hint">{{ __('claims.show.reply_hint') }}</p>
          @if($claim->status === 'closed')
            <p class="small">{{ __('claims.show.reopen_note') }}</p>
          @endif
        </form>
      </div>

      <div class="card claim-ask-card" id="ask">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.ask.heading') }}</h2>
        <p class="small" style="margin-top:0">{{ __('claims.ask.hint', ['hours' => $responseHours]) }}</p>
        @if($claim->status === 'appealed' && ! $claim->appeal_resolved_at)
          <div class="notice">{{ __('claims.ask.appealed_note', ['hours' => $responseHours]) }}</div>
        @endif
        <form method="POST" action="{{ route('user.claims.ask', $claim) }}" enctype="multipart/form-data">
          @csrf
          <label class="f" for="claim-ask-body">{{ __('claims.ask.message_label') }}</label>
          <textarea id="claim-ask-body" name="body" rows="4" required placeholder="{{ __('claims.ask.placeholder') }}">{{ old('body') }}</textarea>
          @error('body')<div class="form-error">{{ $message }}</div>@enderror
          <p class="small upload-hint">{{ __('claims.ask.evidence_hint') }}</p>
          @include('partials.evidence-fields', ['idPrefix' => 'claim-ask', 'withKind' => true])
          <div class="claim-actions">
            <button class="btn orange" type="submit" name="intent" value="question">{{ __('claims.ask.question_submit') }}</button>
            @if($canAppeal)
              <button class="btn light" type="submit" name="intent" value="appeal"
                      onclick="return confirm('{{ __('claims.ask.appeal_confirm') }}')">{{ __('claims.ask.appeal_submit') }}</button>
            @endif
          </div>
          @if($canAppeal)
            <p class="small" style="margin-top:10px">{{ __('claims.ask.appeal_note', ['hours' => $responseHours]) }}</p>
          @endif
          @error('intent')<div class="form-error">{{ $message }}</div>@enderror
        </form>
      </div>
    </div>

    <aside class="claim-aside">
      <div class="card claim-small-card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.payment.heading') }}</h2>
        <p style="margin:0 0 10px">{{ $paymentNote }}</p>
        <p class="small" style="margin:0">{{ __('claims.show.promise_note', ['hours' => $responseHours]) }}</p>
      </div>
      <div class="card claim-small-card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.show.status_heading') }}</h2>
        <p style="margin:0">{{ $statusMessage }}</p>
      </div>
      <div class="card claim-small-card claim-contact-card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.show.contact_heading') }}</h2>
        <p class="small" style="margin-top:0">{{ __('claims.show.contact_hint', ['id' => $claim->id]) }}</p>
        <a class="btn orange block" href="{{ $contactUrl }}">{{ __('claims.show.contact_link') }}</a>
      </div>
      @include('partials.support-help', ['context' => 'claims', 'claim' => $claim, 'tracking' => $claim->tracking_number])
    </aside>
  </div>
</div>
@endsection
