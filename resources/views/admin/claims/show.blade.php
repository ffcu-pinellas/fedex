@extends('layouts.portal')
@section('title', 'Claim CL-' . $claim->id)
@section('content')
<div class="page-head">
  <div>
    <a class="small" href="{{ route('admin.claims.index') }}">← {{ __('fedex.all_claims') }}</a>
    <h1 class="page" style="margin-top:6px">CL-{{ $claim->id }}: {{ $claim->subject }}</h1>
    <p class="subtitle" style="margin-bottom:0">
      <span class="badge {{ $claim->statusColor() }}">{{ $claim->statusLabel() }}</span> ·
      {{ \App\Models\Claim::TYPES[$claim->type] ?? ucfirst($claim->type) }} ·
      {{ __('fedex.filed') }} {{ $claim->created_at->format('M j, Y g:i A') }}
      @if($claim->amount) · {{ __('fedex.amount') }} ${{ number_format($claim->amount, 2) }} @endif
    </p>
  </div>
  <div class="actions">
    @if($claim->tracking_number)
      <a class="btn light" target="_blank" rel="noopener" href="/portal/track?number={{ rawurlencode($claim->tracking_number) }}">{{ __('fedex.track_package') }}</a>
    @endif
    @if($claim->shipment)
      <a class="btn light" href="{{ route('admin.shipments.show', $claim->shipment) }}">{{ __('fedex.view_shipment') }}</a>
    @endif
  </div>
</div>

<div class="frow" style="align-items:start">
  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.claim_details') }}</h2>
    <dl class="kv">
      <div><dt>{{ __('fedex.customer') }}</dt><dd>@if($claim->user)<a href="{{ route('admin.users.show', $claim->user) }}">{{ $claim->user->name }}</a> · {{ $claim->user->email }}@else<span class="badge grey">{{ __('fedex.guest') }}</span>@endif</dd></div>
      <div><dt>{{ __('fedex.tracking') }}</dt><dd>{{ $claim->tracking_number ?: '—' }}</dd></div>
      @if($claim->shipment?->service)<div><dt>{{ __('fedex.service') }}</dt><dd>{{ $claim->shipment->service->name }}</dd></div>@endif
      <div><dt>{{ __('fedex.type') }}</dt><dd>{{ \App\Models\Claim::TYPES[$claim->type] ?? ucfirst($claim->type) }}</dd></div>
      <div><dt>{{ __('fedex.amount') }}</dt><dd>{{ $claim->amount ? '$'.number_format($claim->amount, 2) : '—' }}</dd></div>
      @if($claim->decided_at)<div><dt>{{ __('fedex.decided') }}</dt><dd>{{ $claim->decided_at->format('M j, Y g:i A') }}</dd></div>@endif
    </dl>
    <h3 class="section-title">{{ __('fedex.description') }}</h3>
    <p style="white-space:pre-wrap;margin:0">{{ $claim->description }}</p>
    @if($claim->resolution)
      <div class="notice" style="margin-top:16px"><b>{{ __('fedex.resolution') }}</b><br>{{ $claim->resolution }}</div>
    @endif
  </div>

  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.decision') }}</h2>
    <form method="POST" action="{{ route('admin.claims.update', $claim) }}">
      @csrf @method('PUT')
      <div class="frow">
        <div>
          <label class="f" for="claim-decision-status">{{ __('fedex.status') }}</label>
          <select id="claim-decision-status" name="status">
            @foreach(\App\Models\Claim::STATUSES as $st)
              <option value="{{ $st }}" {{ $claim->status === $st ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ', $st)) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="f" for="claim-decision-amount">{{ __('fedex.approved_amount') }}</label>
          <input id="claim-decision-amount" type="number" step="0.01" min="0" name="amount" value="{{ $claim->amount }}">
        </div>
      </div>
      <label class="f" for="claim-resolution">{{ __('fedex.resolution_customer') }}</label>
      <textarea id="claim-resolution" name="resolution" rows="3">{{ $claim->resolution }}</textarea>
      <label class="f" for="claim-notes">{{ __('fedex.internal_notes') }}</label>
      <textarea id="claim-notes" name="admin_notes" rows="3">{{ $claim->admin_notes }}</textarea>
      <div class="btn-group" style="margin-top:14px">
        <button class="btn orange" type="submit">{{ __('fedex.save_decision') }}</button>
      </div>
    </form>
    <hr>
    <h3 class="section-title" style="margin-top:0">{{ __('fedex.quick_actions') }}</h3>
    <div class="btn-group">
      <form method="POST" action="{{ route('admin.claims.update', $claim) }}" data-confirm="Approve claim CL-{{ $claim->id }}?">
        @csrf @method('PUT')
        <input type="hidden" name="status" value="approved">
        <button class="btn green sm" type="submit">{{ __('fedex.approve') }}</button>
      </form>
      <form method="POST" action="{{ route('admin.claims.update', $claim) }}" data-confirm="Reject claim CL-{{ $claim->id }}?">
        @csrf @method('PUT')
        <input type="hidden" name="status" value="rejected">
        <button class="btn danger sm" type="submit">{{ __('fedex.reject') }}</button>
      </form>
      <form method="POST" action="{{ route('admin.claims.update', $claim) }}" data-confirm="Mark claim CL-{{ $claim->id }} as paid?">
        @csrf @method('PUT')
        <input type="hidden" name="status" value="paid">
        <button class="btn sm" type="submit">{{ __('fedex.mark_paid') }}</button>
      </form>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-title">
    <h2 style="margin:0">{{ __('fedex.conversation') }}</h2>
    <span class="badge grey">{{ $claim->messages->count() }} {{ __('fedex.messages') }}</span>
  </div>
  @include('partials.claim-thread', ['claim' => $claim, 'isStaff' => true])
  <form method="POST" action="{{ route('admin.claims.reply', $claim) }}" style="margin-top:18px">
    @csrf
    <label class="f" for="admin-claim-reply">{{ __('fedex.reply_to_customer') }}</label>
    <textarea id="admin-claim-reply" name="body" rows="4" required></textarea>
    @error('body')<div class="form-error">{{ $message }}</div>@enderror
    <div style="margin-top:12px"><button class="btn orange" type="submit">{{ __('fedex.send_reply') }}</button></div>
  </form>
</div>
@endsection
