@extends('layouts.portal')
@section('title', __('ui.common.nav.incoming_shipments'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.incoming_shipments') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.incoming_subtitle') }}</p>
  </div>
</div>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('fedex.tracking') }}</th>
          <th>{{ __('fedex.from') }}</th>
          <th>{{ __('fedex.service') }}</th>
          <th>{{ __('fedex.status') }}</th>
          <th>{{ __('fedex.created') }}</th>
          <th class="actions"></th>
        </tr>
      </thead>
      <tbody>
      @forelse($shipments as $s)
        <tr>
          <td><b class="mono">{{ $s->tracking_number }}</b></td>
          <td>{{ $s->sender_name }}<br><span class="small">{{ trim($s->sender_city . ', ' . $s->sender_state, ', ') }}</span></td>
          <td>{{ $s->service?->name ?? '—' }}</td>
          <td><span class="badge {{ $s->statusColor() }}">{{ $s->statusLabel() }}</span></td>
          <td class="small">{{ $s->created_at->format('M j, Y') }}</td>
          <td class="actions"><a class="btn sm light" href="/portal/track?number={{ rawurlencode($s->tracking_number) }}">{{ __('fedex.tracking') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="6">
          <div class="empty-state">
            <h3>{{ __('fedex.nothing_incoming') }}</h3>
            <p>{{ __('fedex.incoming_empty_hint') }} {{ auth()->user()->email }}.</p>
          </div>
        </td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $shipments->links() }}</div>
@endsection
