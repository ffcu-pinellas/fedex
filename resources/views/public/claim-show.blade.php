@extends('layouts.public')
@section('title', __('claims.show.page_title', ['id' => $claim->id]))
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
@php
  $claimRef = 'CL-' . $claim->id;
  $contactBase = auth()->check() ? '/portal/user/tickets/new' : '/portal/support';
  $contactParams = array_filter([
      'claim' => $claimRef,
      'tracking' => $claim->tracking_number,
      'subject' => __('claims.help.subject_claim', ['ref' => $claimRef]),
  ], fn ($v) => $v !== null && $v !== '');
  $contactUrl = $contactBase . '?' . http_build_query($contactParams);
@endphp
<div class="claim-wrap">
  <div class="claim-head">
    <a class="small" href="/portal/support">← {{ __('claims.show.back') }}</a>
    <h1 class="page" style="margin-top:6px">{{ __('claims.show.heading', ['id' => $claim->id]) }}</h1>
    <p class="subtitle">
      {{ $claim->typeLabel() }} ·
      <span class="badge {{ $claim->statusColor() }}">{{ __('claims.statuses.' . $claim->status) }}</span> ·
      {{ __('claims.show.filed', ['date' => $claim->created_at->format('M j, Y g:i A')]) }}
      @if($claim->tracking_number)
        · {{ __('claims.show.tracking') }} <a href="/portal/track?number={{ rawurlencode($claim->tracking_number) }}" class="mono">{{ $claim->tracking_number }}</a>
      @endif
    </p>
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
        <h3 style="margin:0 0 10px;font-size:18px">{{ $claim->subject }}</h3>
        <p style="white-space:pre-wrap">{{ $claim->description }}</p>
        @if($claim->amount)
          <p><b>{{ __('claims.show.amount') }}:</b> ${{ number_format((float) $claim->amount, 2) }}</p>
        @endif
        @if($claim->resolution)
          <div class="notice"><b>{{ __('claims.show.resolution') }}</b><br>{!! nl2br(e($claim->resolution)) !!}</div>
        @endif
        @if($claim->paid_at)
          <div class="notice" style="margin-top:12px">
            <b>{{ __('claims.show.paid') }}:</b> {{ $claim->paid_at->format('M j, Y') }}
            @if($claim->payment_reference)
              · {{ __('claims.show.payment_ref') }}: <span class="mono">{{ $claim->payment_reference }}</span>
            @endif
          </div>
        @endif

        @include('partials.claim-attachments', ['claim' => $claim, 'isStaff' => false, 'canManage' => false])

        <h3 class="section-title">{{ __('claims.show.conversation_heading') }}</h3>
        @include('partials.claim-thread', ['claim' => $claim, 'isStaff' => false])
      </div>
    </div>

    <aside class="claim-aside">
      <div class="card claim-small-card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.payment.heading') }}</h2>
        <p style="margin:0 0 10px">{{ $paymentNote }}</p>
        <p class="small" style="margin:0">{{ __('claims.show.guest_note') }}</p>
      </div>
      <div class="card claim-small-card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.show.status_heading') }}</h2>
        <p style="margin:0">{{ $statusMessage }}</p>
      </div>
      <div class="card claim-small-card claim-contact-card">
        <h2 class="section-title" style="margin-top:0">{{ __('claims.show.contact_heading') }}</h2>
        <p class="small" style="margin-top:0">{{ __('claims.show.contact_hint', ['id' => $claim->id]) }}</p>
        <a class="btn orange block" href="{{ $contactUrl }}">{{ __('claims.show.contact_link') }}</a>
        @guest
          <p class="small" style="margin:10px 0 0"><a href="{{ route('portal.login') }}">{{ __('claims.show.sign_in') }}</a></p>
        @endguest
      </div>
      @include('partials.support-help', ['context' => 'claims', 'claim' => $claim, 'tracking' => $claim->tracking_number])
    </aside>
  </div>
</div>
@endsection
