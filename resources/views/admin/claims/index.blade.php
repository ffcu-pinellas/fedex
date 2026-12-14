@extends('layouts.portal')
@section('title', __('ui.common.nav.claims'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.claims_manage') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.claims_manage_sub') }}</p>
  </div>
</div>

<div class="grid">
  <div class="kpi orange">
    <span class="lbl">{{ __('fedex.claims_open') }}</span>
    <span class="num">{{ $counts['open'] }}</span>
  </div>
  <div class="kpi">
    <span class="lbl">{{ __('fedex.claims_in_review') }}</span>
    <span class="num">{{ $counts['in_review'] }}</span>
  </div>
  <div class="kpi green">
    <span class="lbl">{{ __('fedex.claims_approved') }}</span>
    <span class="num">{{ $counts['approved'] }}</span>
  </div>
  <div class="kpi blue">
    <span class="lbl">{{ __('fedex.claims_paid') }}</span>
    <span class="num">{{ $counts['paid'] }}</span>
  </div>
</div>

<form class="filters" method="GET" action="{{ route('admin.claims.index') }}">
  <div>
    <label class="f" for="claim-status">{{ __('fedex.status') }}</label>
    <select id="claim-status" name="status">
      <option value="">{{ __('fedex.all_statuses') }}</option>
      @foreach(\App\Models\Claim::STATUSES as $st)
        <option value="{{ $st }}" {{ $status === $st ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ', $st)) }}</option>
      @endforeach
    </select>
  </div>
  <button class="btn" type="submit">{{ __('fedex.filter') }}</button>
  @if($status !== '')
    <a class="btn light" href="{{ route('admin.claims.index') }}">{{ __('fedex.clear') }}</a>
  @endif
</form>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('fedex.claim') }}</th>
          <th>{{ __('fedex.customer') }}</th>
          <th>{{ __('fedex.tracking') }}</th>
          <th>{{ __('fedex.type') }}</th>
          <th>{{ __('fedex.amount') }}</th>
          <th>{{ __('fedex.status') }}</th>
          <th>{{ __('fedex.filed') }}</th>
          <th class="actions">{{ __('fedex.action') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($claims as $c)
        <tr>
          <td>
            <a href="{{ route('admin.claims.show', $c) }}"><b>CL-{{ $c->id }}</b></a><br>
            <span class="small">{{ \Illuminate\Support\Str::limit($c->subject, 55) }}</span>
          </td>
          <td>
            @if($c->user)
              <a href="{{ route('admin.users.show', $c->user) }}">{{ $c->user->name }}</a><br>
              <span class="small">{{ $c->user->email }}</span>
            @else
              <span class="badge grey">{{ __('fedex.guest') }}</span>
            @endif
          </td>
          <td>
            @if($c->tracking_number)
              <a href="/portal/track?number={{ rawurlencode($c->tracking_number) }}" target="_blank" rel="noopener" class="mono">{{ $c->tracking_number }}</a>
            @else
              <span class="muted">—</span>
            @endif
          </td>
          <td>{{ \App\Models\Claim::TYPES[$c->type] ?? ucfirst($c->type) }}</td>
          <td>{{ $c->amount ? '$'.number_format($c->amount, 2) : '—' }}</td>
          <td><span class="badge {{ $c->statusColor() }}">{{ $c->statusLabel() }}</span></td>
          <td class="small">{{ $c->created_at->format('M j, Y') }}<br>{{ $c->created_at->diffForHumans() }}</td>
          <td class="actions">
            <a class="btn sm" href="{{ route('admin.claims.show', $c) }}">{{ __('fedex.review') }}</a>
          </td>
        </tr>
      @empty
        <tr><td colspan="8">
          <div class="empty-state">
            <h3>{{ __('fedex.no_claims') }}</h3>
            <p>{{ __('fedex.no_claims_admin_hint') }}</p>
          </div>
        </td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $claims->links() }}</div>
@endsection
