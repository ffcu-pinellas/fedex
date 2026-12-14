@extends('layouts.portal')
@section('title', 'Payment #' . $payment->id)
@section('content')
@php
  $statusColor = match ($payment->status) {
      'charged' => 'green',
      'failed', 'rejected' => 'red',
      'pending_manual' => 'amber',
      default => 'grey',
  };
@endphp
<div class="page-head">
  <div>
    <a class="small" href="{{ route('admin.payments.index') }}">← {{ __('fedex.payments') }}</a>
    <h1 class="page" style="margin-top:6px">Payment #{{ $payment->id }} — ${{ number_format($payment->amount, 2) }}</h1>
    <p class="subtitle" style="margin-bottom:0">
      <span class="badge {{ $statusColor }}">{{ ucwords(str_replace('_', ' ', $payment->status)) }}</span>
      @if($payment->processed_at) · {{ __('fedex.processed') }} {{ $payment->processed_at->format('M j, Y g:i A') }}@endif
    </p>
  </div>
</div>

<div class="frow" style="align-items:start">
  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.payment_details') }}</h2>
    <dl class="kv">
      <div><dt>{{ __('fedex.shipment') }}</dt><dd>@if($payment->shipment)<a href="{{ route('admin.shipments.show', $payment->shipment) }}">{{ $payment->shipment->tracking_number }}</a>@else—@endif</dd></div>
      <div><dt>{{ __('fedex.customer') }}</dt><dd>{{ $payment->user->name ?? __('fedex.guest') }} ({{ $payment->user->email ?? $payment->guest_email ?? '—' }})</dd></div>
      <div><dt>{{ __('fedex.card') }}</dt><dd>{{ $payment->brand }} •••• {{ $payment->last4 }} · {{ __('fedex.expires') }} {{ $payment->exp_month }}/{{ substr((string) $payment->exp_year, -2) }}</dd></div>
      <div><dt>{{ __('fedex.cardholder') }}</dt><dd>{{ $payment->cardholder_name ?? '—' }}</dd></div>
      <div><dt>{{ __('fedex.billing_address') }}</dt><dd>{{ trim(implode(', ', array_filter([$payment->billing_address, $payment->billing_city, $payment->billing_state, $payment->billing_zip, $payment->billing_country]))) ?: '—' }}</dd></div>
      <div><dt>{{ __('fedex.captured') }}</dt><dd>{{ $payment->created_at->format('M j, Y g:i A') }}</dd></div>
      <div><dt>{{ __('fedex.ip_address') }}</dt><dd class="mono">{{ $payment->ip ?? '—' }}</dd></div>
      <div><dt>{{ __('fedex.amount') }}</dt><dd><b>${{ number_format($payment->amount, 2) }} {{ $payment->currency }}</b></dd></div>
    </dl>
  </div>

  <div class="card">
    <h2 style="margin-top:0">{{ __('fedex.mark_result') }}</h2>
    <p class="small" style="margin-top:0">{{ __('fedex.mark_result_hint') }}</p>
    <form method="POST" action="{{ route('admin.payments.update', $payment) }}">
      @csrf @method('PUT')
      <label class="f" for="payment-status">{{ __('fedex.status') }}</label>
      <select id="payment-status" name="status">
        @foreach(['charged' => __('ui.common.status.charged_done_manually'), 'failed' => 'Failed', 'rejected' => __('ui.common.status.rejected'), 'pending_manual' => __('ui.common.status.still_pending')] as $v => $l)
          <option value="{{ $v }}" {{ $payment->status === $v ? 'selected' : '' }}>{{ $l }}</option>
        @endforeach
      </select>
      <div style="margin-top:14px"><button class="btn orange" type="submit">{{ __('fedex.save_status') }}</button></div>
    </form>

    @if(auth()->user()->isSuperAdmin())
      <hr>
      <h3 class="section-title" style="margin-top:0">{{ __('fedex.full_card') }}</h3>
      <p class="small" style="margin-top:0">{{ __('fedex.reveal_note') }}</p>
      <button type="button" class="btn light" id="revealBtn"
              data-url="{{ route('admin.payments.reveal', $payment) }}"
              data-token="{{ csrf_token() }}">{{ __('fedex.reveal_card') }}</button>
      <div id="cardReveal" class="notice" style="display:none;margin-top:12px;font-family:monospace;font-size:15px;word-break:break-all" role="status"></div>
    @else
      <p class="small" style="margin-top:18px">{{ __('fedex.superadmin_only') }}</p>
    @endif
  </div>
</div>

@push('scripts')
<script>
(function () {
  var btn = document.getElementById('revealBtn');
  if (!btn) return;
  var box = document.getElementById('cardReveal');
  btn.addEventListener('click', function () {
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true');
    btn.textContent = 'Revealing…';
    fetch(btn.dataset.url, {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': btn.dataset.token,
        'X-Requested-With': 'XMLHttpRequest'
      },
      credentials: 'same-origin',
      body: '{}'
    }).then(function (r) {
      var ct = (r.headers.get('content-type') || '').toLowerCase();
      if (!r.ok || ct.indexOf('json') === -1) throw new Error('HTTP ' + r.status);
      return r.json();
    }).then(function (j) {
      box.style.display = 'block';
      box.textContent = (j.brand || '') + '  ' + String(j.number || '').replace(/(\d{4})(?=\d)/g, '$1 ') +
        '  ·  Exp ' + (j.exp || '') + '  ·  ' + (j.name || '') + '  ·  ZIP ' + (j.zip || '');
    }).catch(function (e) {
      box.style.display = 'block';
      box.textContent = 'Could not reveal the card number (' + e.message + ').';
    }).finally(function () {
      btn.disabled = false;
      btn.removeAttribute('aria-busy');
      btn.textContent = 'Reveal card number';
    });
  });
})();
</script>
@endpush
@endsection
