@extends('layouts.portal')
@section('title', 'Claims')
@section('content')
<div class="card">
  <h2 style="margin-top:0">Claims</h2>
  <form method="GET" action="{{ route('admin.claims.index') }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
    <div><label class="f">Status</label>
      <select name="status"><option value="">All statuses</option>
        @foreach(\App\Models\Claim::STATUSES as $st)<option value="{{ $st }}" {{ $status === $st ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$st)) }}</option>@endforeach
      </select></div>
    <button class="btn">Filter</button>
  </form>
  <table>
    <thead><tr><th>Claim</th><th>Customer</th><th>Tracking</th><th>Type</th><th>Amount</th><th>Status</th><th>Filed</th></tr></thead>
    <tbody>
    @forelse($claims as $c)
      <tr>
        <td><a href="{{ route('admin.claims.show', $c) }}"><b>CL-{{ $c->id }}</b></a><br><span class="small">{{ $c->subject }}</span></td>
        <td>{{ $c->user->name ?? 'Guest' }}<br><span class="small">{{ $c->user->email ?? '' }}</span></td>
        <td>{{ $c->tracking_number ?: '—' }}</td>
        <td>{{ \App\Models\Claim::TYPES[$c->type] ?? $c->type }}</td>
        <td>{{ $c->amount ? '$' . number_format($c->amount, 2) : '—' }}</td>
        <td><span class="badge">{{ $c->statusLabel() }}</span></td>
        <td>{{ $c->created_at->format('M j, Y') }}</td>
      </tr>
    @empty<tr><td colspan="7">No claims found.</td></tr>@endforelse
    </tbody>
  </table>
  <div style="margin-top:14px">{{ $claims->links() }}</div>
</div>
@endsection
