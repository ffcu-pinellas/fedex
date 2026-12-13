@extends('layouts.portal')
@section('title', 'Pay & Payouts')
@section('content')
<div class="card">
  <h2 style="margin-top:0">Pay</h2>
  <p class="small">Your hourly rate on file: <b>{{ $user->hourly_rate ? '$' . number_format($user->hourly_rate, 2) . '/hr' : 'Not set (ask an administrator)' }}</b>
    · Suggested payout for hours clocked this week: <b>${{ number_format($suggested, 2) }}</b></p>

  <form method="POST" action="{{ route('staff.payouts.store') }}" style="border:1px solid #dfe0e8;border-radius:4px;padding:18px;margin-top:16px">
    @csrf
    <h3 style="margin-top:0;color:var(--purple-dark)">Request a payout</h3>
    <div class="frow3">
      <div><label class="f">Amount *</label><input type="number" step="0.01" min="0.01" name="amount" value="{{ $suggested ?: '' }}" required></div>
      <div><label class="f">Period start</label><input type="date" name="period_start"></div>
      <div><label class="f">Period end</label><input type="date" name="period_end"></div>
    </div>
    <label class="f">Notes</label>
    <input type="text" name="notes" placeholder="Optional note for payroll">
    <div style="margin-top:12px"><button class="btn orange">Submit request</button></div>
  </form>

  <h3 style="color:var(--purple-dark);margin-top:24px">My payout requests</h3>
  <table>
    <thead><tr><th>Amount</th><th>Period</th><th>Status</th><th>Requested</th></tr></thead>
    <tbody>
    @forelse($mine as $p)
      <tr><td><b>${{ number_format($p->amount, 2) }}</b></td><td>{{ $p->period_start?->format('M j') ?? '—' }} – {{ $p->period_end?->format('M j') ?? '—' }}</td><td><span class="badge">{{ ucfirst($p->status) }}</span></td><td>{{ $p->created_at->format('M j, Y') }}</td></tr>
    @empty<tr><td colspan="4">No requests yet.</td></tr>@endforelse
    </tbody>
  </table>

  @if($pending->isNotEmpty())
  <h3 style="color:var(--purple-dark);margin-top:26px">Pending team requests (admin review)</h3>
  @foreach($pending as $p)
    <div style="border:1px solid #dfe0e8;border-radius:4px;padding:14px 16px;margin-top:12px;display:flex;gap:12px;flex-wrap:wrap;align-items:center">
      <div style="flex:1;min-width:220px"><b>{{ $p->user->name }}</b> — ${{ number_format($p->amount, 2) }}<div class="small">{{ $p->period_start?->format('M j') ?? '' }} – {{ $p->period_end?->format('M j') ?? '' }} · {{ $p->created_at->format('M j, Y') }}@if($p->notes) · {{ $p->notes }}@endif</div></div>
      <form method="POST" action="{{ route('staff.payouts.review', $p) }}" style="display:flex;gap:8px;align-items:center">
        @csrf
        <select name="status"><option value="approved">Approved</option><option value="paid">Paid</option><option value="rejected">Rejected</option></select>
        <button class="btn">Save</button>
      </form>
    </div>
  @endforeach
  @endif
</div>
@endsection
