@extends('layouts.portal')
@section('title', 'Claim CL-' . $claim->id)
@section('content')
@php
  $stage = match ($claim->status) {
      'open' => 1,
      'in_review' => 2,
      'approved', 'rejected' => 3,
      'paid', 'closed' => 4,
      default => 1,
  };
  $steps = [1 => __('ui.common.status.filed'), 2 => __('ui.common.status.in_review'), 3 => __('ui.common.status.decision'), 4 => __('ui.common.status.closed')];
@endphp
<div class="page-head">
  <div>
    <a class="small" href="{{ route('user.claims.index') }}">← {{ __('fedex.my_claims') }}</a>
    <h1 class="page" style="margin-top:6px">CL-{{ $claim->id }}: {{ $claim->subject }}</h1>
    <p class="subtitle" style="margin-bottom:0">
      {{ \App\Models\Claim::TYPES[$claim->type] ?? ucfirst($claim->type) }} ·
      <span class="badge {{ $claim->statusColor() }}">{{ $claim->statusLabel() }}</span> ·
      {{ __('fedex.filed') }} {{ $claim->created_at->format('M j, Y g:i A') }}
    </p>
  </div>
  @if($claim->tracking_number)
    <div class="actions">
      <a class="btn light" href="/portal/track?number={{ rawurlencode($claim->tracking_number) }}">{{ __('fedex.track_package') }}</a>
    </div>
  @endif
</div>

<ol class="steps" aria-label="{{ __('ui.user.claims.claim_progress') }}">
  @foreach($steps as $n => $label)
    <li class="step {{ $stage > $n ? 'done' : ($stage === $n ? 'active' : '') }}">
      <span class="dot">{{ $n }}</span>{{ $label }}
    </li>
  @endforeach
</ol>

<div class="frow" style="align-items:start">
  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.claim_details') ?? 'Claim details' }}</h2>
    <dl class="kv">
      <div><dt>{{ __('fedex.status') }}</dt><dd><span class="badge {{ $claim->statusColor() }}">{{ $claim->statusLabel() }}</span></dd></div>
      <div><dt>{{ __('fedex.type') }}</dt><dd>{{ \App\Models\Claim::TYPES[$claim->type] ?? ucfirst($claim->type) }}</dd></div>
      @if($claim->tracking_number)
      <div><dt>{{ __('fedex.tracking') }}</dt><dd><a class="mono" href="/portal/track?number={{ rawurlencode($claim->tracking_number) }}">{{ $claim->tracking_number }}</a></dd></div>
      @endif
      @if($claim->shipment?->service)
      <div><dt>{{ __('fedex.service') }}</dt><dd>{{ $claim->shipment->service->name }}</dd></div>
      @endif
      <div><dt>{{ __('fedex.amount') }}</dt><dd>{{ $claim->amount ? '$'.number_format($claim->amount, 2) : '—' }}</dd></div>
      <div><dt>{{ __('fedex.filed') }}</dt><dd>{{ $claim->created_at->format('M j, Y g:i A') }}</dd></div>
      @if($claim->decided_at)
      <div><dt>{{ __('fedex.decided') ?? 'Decision date' }}</dt><dd>{{ $claim->decided_at->format('M j, Y g:i A') }}</dd></div>
      @endif
    </dl>
    <h3 class="section-title">{{ __('fedex.description') ?? 'What you told us' }}</h3>
    <p style="white-space:pre-wrap;margin:0">{{ $claim->description }}</p>
    @if($claim->resolution)
      <div class="notice" style="margin-top:18px"><b>{{ __('fedex.resolution') }}</b><br>{{ $claim->resolution }}</div>
    @endif
  </div>

  <div class="card">
    <div class="card-title">
      <h2 style="margin:0">{{ __('fedex.conversation') }}</h2>
      <span class="badge grey">{{ $claim->messages_count ?? $claim->messages->count() }} {{ __('fedex.messages') ?? 'messages' }}</span>
    </div>
    @include('partials.claim-thread', ['claim' => $claim, 'isStaff' => false])
    <form method="POST" action="{{ route('user.claims.reply', $claim) }}" style="margin-top:16px">
      @csrf
      <label class="f" for="claim-reply">{{ __('fedex.add_reply') ?? 'Add a reply' }}</label>
      <textarea id="claim-reply" name="body" rows="4" required placeholder="{{ __('fedex.reply_placeholder') ?? 'Share more details or upload information with our team…' }}"></textarea>
      @error('body')<div class="form-error">{{ $message }}</div>@enderror
      <div style="margin-top:12px"><button class="btn orange" type="submit">{{ __('fedex.send_reply') ?? 'Send reply' }}</button></div>
    </form>
    @if(in_array($claim->status, ['closed'], true))
      <p class="small" style="margin-top:10px">{{ __('fedex.claim_reopen_note') ?? 'Sending a reply re-opens this claim for review.' }}</p>
    @endif
  </div>
</div>
@endsection
