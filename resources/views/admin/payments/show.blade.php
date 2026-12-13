@extends('layouts.portal')
@section('title', 'Payment #' . $payment->id)
@section('content')
<div class="card">
  <a href="{{ route('admin.payments.index') }}" class="small">← All payments</a>
  <h2 style="margin:8px 0 4px">Payment #{{ $payment->id }} — ${{ number_format($payment->amount, 2) }}</h2>
  <p class="small">Status: <span class="badge">{{ ucwords(str_replace('_',' ',$payment->status)) }}</span>
    @if($payment->processed_at) · Processed {{ $payment->processed_at->format('M j, Y g:i A') }}@endif</p>
  <table>
    <tr><th>Shipment</th><td>@if($payment->shipment)<a href="{{ route('admin.shipments.show', $payment->shipment) }}">{{ $payment->shipment->tracking_number }}</a>@else—@endif</td></tr>
    <tr><th>Customer</th><td>{{ $payment->user->name ?? 'Guest' }} ({{ $payment->user->email ?? $payment->guest_email ?? '—' }})</td></tr>
    <tr><th>Card</th><td>{{ $payment->brand }} •••• {{ $payment->last4 }} · Exp {{ $payment->exp_month }}/{{ substr((string)$payment->exp_year,-2) }}</td></tr>
    <tr><th>Name / ZIP</th><td>{{ $payment->cardholder_name ?? '—' }} · {{ $payment->billing_zip ?? '—' }}</td></tr>
    <tr><th>Captured</th><td>{{ $payment->created_at->format('M j, Y g:i A') }} · IP {{ $payment->ip ?? '—' }}</td></tr>
  </table>

  <h3 style="color:var(--purple-dark);margin-top:22px">Mark manual processing result</h3>
  <form method="POST" action="{{ route('admin.payments.update', $payment) }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
    @csrf
    <div><label class="f">Status</label>
      <select name="status">
        @foreach(['charged'=>'Charged (done manually)','failed'=>'Failed','rejected'=>'Rejected','pending_manual'=>'Still pending'] as $v => $l)<option value="{{ $v }}" {{ $payment->status === $v ? 'selected' : '' }}>{{ $l }}</option>@endforeach
      </select></div>
    <button class="btn orange">Save status</button>
  </form>

  @if(auth()->user()->isSuperAdmin())
  <h3 style="color:var(--purple-dark);margin-top:26px">Full card number (Super-Admin only)</h3>
  <p class="small">Revealing is recorded in the audit log. Charge the card in your payment provider, then mark it Charged above.</p>
  <button type="button" class="btn light" id="revealBtn">Reveal card number</button>
  <div id="cardReveal" style="display:none;margin-top:12px;border:1px solid #dfe0e8;border-radius:4px;padding:14px 16px;background:#f7f7fa;font-family:monospace;font-size:16px"></div>
  <script>
  document.getElementById('revealBtn').addEventListener('click', function () {
      fetch('{{ route('admin.payments.reveal', $payment) }}', { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          var box = document.getElementById('cardReveal');
          box.style.display = 'block';
          box.textContent = (j.brand || '') + '  ' + (j.number || '').replace(/(\d{4})(?=\d)/g, '$1 ') + '  ·  Exp ' + (j.exp || '') + '  ·  ' + (j.name || '') + '  ·  ZIP ' + (j.zip || '');
        })
        .catch(function () { alert('Could not reveal card number.'); });
  });
  </script>
  @else
  <p class="small" style="margin-top:18px">Full card numbers are visible to Super-Admins only.</p>
  @endif
</div>
@endsection
