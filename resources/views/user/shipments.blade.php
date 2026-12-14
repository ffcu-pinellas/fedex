@extends('layouts.portal')
@section('title', __('ui.common.nav.my_shipments'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.my_shipments') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.my_shipments_hint') }}</p>
  </div>
  <div class="actions">
    <a class="btn orange" href="{{ route('portal.ship.create') }}">{{ __('fedex.rate_ship_package') }}</a>
    <a class="btn light" href="/portal/track">{{ __('fedex.tracking') }}</a>
  </div>
</div>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('fedex.tracking') }}</th>
          <th>{{ __('fedex.service') }}</th>
          <th>{{ __('fedex.route') }}</th>
          <th>{{ __('fedex.recipient') }}</th>
          <th>{{ __('fedex.status') }}</th>
          <th>{{ __('fedex.est_delivery') }}</th>
          <th class="actions"></th>
        </tr>
      </thead>
      <tbody>
      @forelse($shipments as $s)
        <tr>
          <td><b class="mono">{{ $s->tracking_number }}</b></td>
          <td>{{ $s->service->name ?? '—' }}</td>
          <td>{{ $s->routeSummary() }}</td>
          <td>{{ $s->recipient_name }}</td>
          <td><span class="badge {{ $s->statusColor() }}">{{ $s->statusLabel() }}</span></td>
          <td>{{ $s->estimated_delivery_at?->format('M j, Y') ?? '—' }}</td>
          <td class="actions">
            @if($s->pod_photo_path || $s->pod_signature_path)
              <a class="pod-link" href="{{ route('user.shipments.show', $s) }}#pod" title="{{ __('fedex.proof_of_delivery') }} — {{ __('fedex.view') }}">
                @if($s->pod_photo_path)
                  <img class="pod-thumb-xs" src="{{ route('user.shipments.pod', [$s, 'photo']) }}" alt="{{ __('fedex.pod_photo_alt', ['tracking' => $s->tracking_number]) }}" loading="lazy">
                @else
                  <span class="badge green">{{ __('fedex.proof_of_delivery') }}</span>
                @endif
              </a>
            @endif
            <a class="btn sm light" href="{{ route('user.shipments.show', $s) }}">{{ __('fedex.view') }}</a>
          </td>
        </tr>
      @empty
        <tr><td colspan="7">
          <div class="empty-state">
            <h3>{{ __('fedex.no_shipments') }}</h3>
            <p>{{ __('fedex.create_first') }}.</p>
            <a class="btn orange" href="{{ route('portal.ship.create') }}">{{ __('fedex.rate_ship_package') }}</a>
          </div>
        </td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
