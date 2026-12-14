@extends('layouts.portal')
@section('title', __('staff.payout_review_queue'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.payout_review_queue') }}</h1>
    <p class="subtitle">{{ __('staff.payouts_subtitle') }}</p>
  </div>
</div>
@include('admin.staff._nav')

<div class="grid">
  <div class="kpi orange">
    <span class="small" style="color:#fff2e2">{{ __('staff.pending_queue') }}</span>
    <b style="font-size:26px">{{ $counts['pending'] }}</b>
  </div>
  <div class="kpi">
    <span class="small" style="color:#e8dcf5">{{ __('staff.approved') }}</span>
    <b style="font-size:26px">{{ $counts['approved'] }}</b>
  </div>
  <div class="kpi green">
    <span class="small" style="color:#e5f6e8">{{ __('staff.paid') }}</span>
    <b style="font-size:26px">{{ $counts['paid'] }}</b>
  </div>
</div>

<div class="card">
  <div class="card-title">
    <h2>{{ __('staff.requests') }}</h2>
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      @foreach(['pending', 'approved', 'paid', 'rejected', ''] as $tab)
        <a class="btn sm {{ $status === $tab ? 'orange' : 'light' }}" href="{{ route('admin.staff.payouts', $tab === '' ? [] : ['status' => $tab]) }}">{{ $tab === '' ? __('staff.all') : ucfirst($tab) }}</a>
      @endforeach
    </div>
  </div>

  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_name') }}</th>
          <th>{{ __('staff.amount') }}</th>
          <th>{{ __('staff.period') }}</th>
          <th>{{ __('staff.method') }}</th>
          <th>{{ __('staff.table_status') }}</th>
          <th>{{ __('staff.requested') }}</th>
          <th>{{ __('staff.table_actions') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($payouts as $payout)
        <tr>
          <td><a href="{{ route('admin.staff.show', $payout->user_id) }}">{{ $payout->user?->name ?? '—' }}</a></td>
          <td><b>{{ \App\Models\StaffLedgerEntry::formatCents($payout->amountCents()) }}</b></td>
          <td>{{ $payout->period_start?->format('M j') ?? '—' }} – {{ $payout->period_end?->format('M j') ?? '—' }}</td>
          <td>{{ $payout->method ? ucwords(str_replace('_', ' ', $payout->method)) : '—' }}</td>
          <td>
            <span class="badge {{ $payout->status === 'paid' ? 'green' : ($payout->status === 'rejected' ? 'red' : 'amber') }}">{{ ucfirst($payout->status) }}</span>
            @if($payout->rejection_reason)<div class="small">{{ $payout->rejection_reason }}</div>@endif
          </td>
          <td>{{ $payout->created_at->format('M j, Y') }}</td>
          <td>
            @if(in_array($payout->status, ['pending', 'approved'], true))
              <form method="POST" action="{{ route('admin.staff.payouts.review', $payout) }}" enctype="multipart/form-data" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                @csrf
                <select name="decision" aria-label="{{ __('staff.decision') }}">
                  @if($payout->status === 'pending')
                    <option value="approved">{{ __('staff.approve') }}</option>
                    <option value="rejected">{{ __('staff.reject') }}</option>
                  @endif
                  @if($payout->status === 'approved')
                    <option value="paid">{{ __('staff.mark_paid') }}</option>
                  @endif
                </select>
                <select name="method" aria-label="{{ __('staff.method') }}">
                  <option value="paycheck">{{ __('staff.paycheck') }}</option>
                  <option value="direct_deposit">{{ __('staff.direct_deposit') }}</option>
                </select>
                <input type="text" name="rejection_reason" placeholder="{{ __('staff.rejection_reason') }}" style="min-width:150px">
                <input type="file" name="proof" class="small" accept=".jpg,.jpeg,.png,.webp,.pdf">
                <button class="btn sm" type="submit">{{ __('staff.save') }}</button>
              </form>
              <div class="small" style="margin-top:4px"><a href="{{ route('staff.payouts.paystub', $payout) }}">{{ __('staff.paystub') }}</a></div>
            @elseif($payout->proof_path)
              <span class="badge green">{{ __('staff.proof_uploaded') }}</span>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="7">{{ __('staff.no_requests') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div style="margin-top:14px">{{ $payouts->links() }}</div>
</div>
@endsection
