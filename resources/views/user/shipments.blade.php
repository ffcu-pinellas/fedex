@extends('layouts.portal')
@section('title', __('ui.common.nav.my_shipments'))
@section('content')
@php $savedDraft = $savedDraft ?? null; @endphp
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

{{-- C11: saved draft notice + resume/discard; "Ship again" on every row. --}}
@if($savedDraft)
  <div class="flash-info" role="status" style="margin-bottom:14px;display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;justify-content:space-between" data-testid="shipments-draft-notice">
    <span>
      <strong>{{ __('ship.draft.available') }}</strong> {{ __('ship.draft.index_hint') }}
      <span class="small">({{ __('ship.draft.saved_at', ['time' => $savedDraft->updated_at?->diffForHumans() ?? '']) }})</span>
    </span>
    <span style="display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap">
      <a class="btn orange sm" href="{{ route('portal.ship.create', ['resume' => 1]) }}">{{ __('ship.draft.index_resume') }}</a>
      <form method="POST" action="{{ route('portal.ship.draft.destroy') }}" style="margin:0">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn light sm">{{ __('ship.draft.index_discard') }}</button>
      </form>
    </span>
  </div>
@endif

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
            <a class="btn sm light" href="{{ route('portal.ship.again', $s) }}" data-testid="ship-again-{{ $s->id }}" title="{{ __('ship.ship_again.link') }} — {{ $s->tracking_number }}">{{ __('ship.ship_again.link') }}</a>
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
