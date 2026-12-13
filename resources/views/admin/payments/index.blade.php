@extends('layouts.portal')
@section('title', 'Payments')
@section('content')
<div class="card">
  <h2 style="margin-top:0">Card payments captured (manual processing)</h2>
  <p class="small">Cards are captured at checkout and charged manually by you. Full card numbers are encrypted and only visible to a Super-Admin on the payment page (every reveal is audited). Telegram/email never contain card numbers.</p>
  <p><b>Pending manual total:</b> ${{ number_format($pendingTotal, 2) }}</p>
  <form method="GET" action="{{ route('admin.payments.index') }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
    <div><label class="f">Status</label>
      <select name="status"><option value="">All statuses</option>
        @foreach(['pending_manual' => 'Pending manual charge', 'charged' => 'Charged', 'failed' => 'Failed', 'rejected' => 'Rejected'] as $v => $l)<option value="{{ $v }}" {{ $status === $v ? 'selected' : '' }}>{{ $l }}</option>@endforeach
      </select></div>
    <button class="btn">Filter</button>
  </form>
  <table>
    <thead><tr><th>#</th><th>Shipment</th><th>Customer</th><th>Card</th><th>Amount</th><th>Status</th><th>Captured</th></tr></thead>
    <tbody>
    @forelse($payments as $p)
      <tr>
        <td><a href="{{ route('admin.payments.show', $p) }}"><b>#{{ $p->id }}</b></a></td>
        <td>@if($p->shipment)<a href="{{ route('admin.shipments.show', $p->shipment) }}">{{ $p->shipment->tracking_number }}</a>@else—@endif</td>
        <td>{{ $p->user->name ?? $p->guest_email ?? 'Guest' }}</td>
        <td>{{ $p->brand }} •••• {{ $p->last4 }}<br><span class="small">Exp {{ $p->exp_month }}/{{ substr((string)$p->exp_year,-2) }}</span></td>
        <td><b>${{ number_format($p->amount, 2) }}</b></td>
        <td><span class="badge">{{ ucwords(str_replace('_',' ',$p->status)) }}</span></td>
        <td>{{ $p->created_at->format('M j, g:i A') }}</td>
      </tr>
    @empty<tr><td colspan="7">No captured payments yet.</td></tr>@endforelse
    </tbody>
  </table>
  <div style="margin-top:14px">{{ $payments->links() }}</div>
</div>
@endsection
