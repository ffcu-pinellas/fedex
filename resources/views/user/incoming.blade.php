@extends('layouts.portal')
@section('title', __('ui.common.nav.incoming_shipments'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/delivery.css?v=20261214a">
@endpush
@section('content')
@php
  $cal = $calendar ?? null;
  $user = auth()->user();
  $pickupLocations = $cal && $cal['hold_locations']->isNotEmpty() ? $cal['hold_locations'] : collect($locations ?? [])->take(3);
@endphp
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.incoming_shipments') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.incoming_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="/portal/track">{{ __('fedex.track_package') }}</a>
    <a class="btn light sm" href="/portal/locations">{{ __('fedex.locations') }}</a>
  </div>
</div>

@if($cal)
  {{-- Hold reminder banner: starts in N days / ends in Y days / collect by … --}}
  <div class="hold-banner state-{{ $cal['banner']['state'] }}" role="status" id="hold-banner">
    <div class="hold-banner-icon" aria-hidden="true">
      @if($cal['banner']['state'] === 'active')
        <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 11h18M9 15h6"/></svg>
      @elseif($cal['banner']['state'] === 'upcoming')
        <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
      @elseif($cal['banner']['state'] === 'ended')
        <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3 8-8"/><path d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9"/></svg>
      @else
        <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7l9-4 9 4-9 4-9-4z"/><path d="M3 7v10l9 4 9-4V7"/><path d="M12 11v10"/></svg>
      @endif
    </div>
    <div class="hold-banner-body">
      <strong class="hold-banner-title">{{ $cal['banner']['title'] }}</strong>
      @foreach($cal['banner']['lines'] as $line)
        <div class="hold-banner-line">{{ $line }}</div>
      @endforeach
      @if($cal['banner']['state'] !== 'none' && $cal['banner']['state'] !== 'ended')
        <div class="hold-banner-meta">
          {{ __('delivery.calendar.banner.hold_range', ['start' => $cal['hold_start']->format('M j'), 'end' => $cal['hold_end']->format('M j, Y')]) }}
        </div>
      @endif
    </div>
    <div class="hold-banner-actions">
      <a class="btn orange sm" href="#set-hold">{{ __('delivery.calendar.set_or_extend') }}</a>
      <a class="btn light sm" href="/portal/account">{{ __('delivery.calendar.open_account') }}</a>
    </div>
  </div>

  <div class="cal-layout">
    {{-- Month calendar: expected deliveries + vacation/hold shading --}}
    <div class="card cal-card">
      <div class="cal-head">
        <div>
          <h2 style="margin:0">{{ $cal['month']->format('F Y') }}</h2>
          <p class="small" style="margin:2px 0 0">{{ __('delivery.calendar.legend_hint') }}</p>
        </div>
        <div class="cal-nav">
          <a class="btn light sm" href="{{ route('user.incoming', ['month' => $cal['prev']]) }}" rel="prev" aria-label="{{ __('delivery.calendar.prev') }}">‹ <span class="cal-nav-text">{{ __('delivery.calendar.prev') }}</span></a>
          @if(! $cal['is_current'])
            <a class="btn light sm" href="{{ route('user.incoming') }}">{{ __('delivery.calendar.this_month') }}</a>
          @endif
          <a class="btn light sm" href="{{ route('user.incoming', ['month' => $cal['next']]) }}" rel="next" aria-label="{{ __('delivery.calendar.next') }}"><span class="cal-nav-text">{{ __('delivery.calendar.next') }}</span> ›</a>
        </div>
      </div>

      <div class="cal-legend">
        <span class="cal-legend-item"><span class="cal-key cal-key-delivery"></span> {{ __('delivery.calendar.legend_delivery') }}</span>
        <span class="cal-legend-item"><span class="cal-key cal-key-hold"></span> {{ __('delivery.calendar.legend_hold') }}</span>
        <span class="cal-legend-item"><span class="cal-key cal-key-today"></span> {{ __('delivery.calendar.legend_today') }}</span>
      </div>

      <div class="cal-scroll">
        <div class="cal-grid" role="grid" aria-label="{{ __('delivery.calendar.grid_label', ['month' => $cal['month']->format('F Y')]) }}">
          @foreach($cal['weekdays'] as $wd)
            <div class="cal-wd" role="columnheader">{{ $wd }}</div>
          @endforeach
          @foreach($cal['weeks'] as $week)
            @foreach($week as $day)
              <div class="cal-day{{ $day['in_month'] ? '' : ' is-outside' }}{{ $day['is_today'] ? ' is-today' : '' }}{{ $day['in_hold'] ? ' is-hold' : '' }}{{ $day['is_past'] ? ' is-past' : '' }}"
                   role="gridcell"
                   @if($day['in_hold']) aria-label="{{ $day['date']->format('M j') }} — {{ __('delivery.calendar.hold_tag') }}" @endif>
                <div class="cal-date">
                  <span class="cal-daynum">{{ $day['date']->day }}</span>
                  @if($day['is_today'])<span class="cal-today">{{ __('delivery.calendar.today') }}</span>@endif
                  @if($day['in_hold'])<span class="cal-tag hold">{{ __('delivery.calendar.hold_tag') }}</span>@endif
                </div>
                @foreach($day['deliveries'] as $d)
                  <a class="cal-chip{{ $d['is_delivered'] ? ' is-delivered' : ($d['on_hold'] ? ' is-hold' : '') }}"
                     href="/portal/track?number={{ rawurlencode($d['tracking']) }}"
                     title="{{ $d['tracking'] }} — {{ $d['status_label'] }}@if($d['hold_location']) · {{ $d['hold_location'] }}@endif">
                    <span class="cal-chip-dot" aria-hidden="true"></span>
                    <span class="cal-chip-text">{{ __('delivery.calendar.eta_chip', ['short' => $d['short']]) }}</span>
                  </a>
                @endforeach
              </div>
            @endforeach
          @endforeach
        </div>
      </div>

      @if($cal['unscheduled']->isNotEmpty())
        <p class="small cal-note">{{ __('delivery.calendar.unscheduled', ['count' => $cal['unscheduled']->count()]) }}</p>
      @endif
    </div>

    {{-- Hold details: pickup location + hours, instructions, set/extend hold --}}
    <div class="card cal-side" id="set-hold">
      <h2 style="margin-top:0">{{ __('delivery.calendar.hold_title') }}</h2>
      @if($cal['has_hold'])
        <p class="small" style="margin-top:0">{{ __('delivery.calendar.hold_range', ['start' => $cal['hold_start']->format('M j, Y'), 'end' => $cal['hold_end']->format('M j, Y')]) }}</p>
        @if($cal['collect_by'])
          <p class="cal-collect"><b>{{ __('delivery.calendar.collect_by') }}</b> {{ $cal['collect_by']->format('M j, Y') }}</p>
        @endif
      @else
        <p class="small" style="margin-top:0">{{ __('delivery.calendar.no_hold_side') }}</p>
      @endif

      <h3 class="section-title">{{ __('delivery.calendar.pickup_title') }}</h3>
      @forelse($pickupLocations as $loc)
        <div class="cal-location">
          <b>{{ $loc->name }}</b>
          <div class="small">{{ $loc->address }}@if($loc->address) · @endif{{ $loc->displayAddress() }}</div>
          <div class="small"><b>{{ __('delivery.plan.hours') }}:</b> {{ $loc->hours ?: __('delivery.calendar.hours_unknown') }}</div>
          @if($loc->phone)<div class="small">{{ $loc->phone }}</div>@endif
        </div>
      @empty
        <p class="small">{{ __('delivery.calendar.no_locations') }}</p>
      @endforelse
      @if($cal['hold_locations']->isEmpty())
        <p class="small cal-note">{{ __('delivery.calendar.pickup_generic_hint') }} <a href="/portal/locations">{{ __('delivery.calendar.all_locations') }}</a></p>
      @else
        <p class="small cal-note"><a href="/portal/locations">{{ __('delivery.calendar.all_locations') }}</a></p>
      @endif

      <h3 class="section-title">{{ __('delivery.calendar.instructions_title') }}</h3>
      <p class="small cal-instructions">{{ $cal['hold_instructions'] }}</p>
      <ul class="small cal-tips">
        <li>{{ __('delivery.calendar.tip_id') }}</li>
        <li>{{ __('delivery.calendar.tip_during', ['days' => $cal['hold_days']]) }}</li>
        <li>{{ __('delivery.calendar.tip_change') }}</li>
      </ul>

      <details class="cal-hold-form" @if($cal['banner']['state'] === 'none' || $errors->has('vacation_end') || $errors->has('vacation_start')) open @endif>
        <summary class="btn light sm">{{ __('delivery.calendar.set_or_extend') }}</summary>
        <form method="POST" action="{{ route('portal.account.delivery') }}" class="cal-hold-form-body">
          @csrf
          <input type="hidden" name="delivery_instructions" value="{{ $user->delivery_instructions }}">
          <input type="hidden" name="remote_sign_default" value="{{ $user->remote_sign_default ? '1' : '0' }}">
          <div class="frow2">
            <div>
              <label class="f" for="incoming-vacation-start">{{ __('fedex.vacation_start') }}</label>
              <input id="incoming-vacation-start" type="date" name="vacation_start" value="{{ old('vacation_start', optional($cal['hold_start'])->format('Y-m-d')) }}">
            </div>
            <div>
              <label class="f" for="incoming-vacation-end">{{ __('fedex.vacation_end') }}</label>
              <input id="incoming-vacation-end" type="date" name="vacation_end" value="{{ old('vacation_end', optional($cal['hold_end'])->format('Y-m-d')) }}">
            </div>
          </div>
          @error('vacation_start')<div class="form-error">{{ $message }}</div>@enderror
          @error('vacation_end')<div class="form-error">{{ $message }}</div>@enderror
          <p class="field-note">{{ __('delivery.calendar.hold_form_hint') }}</p>
          <div class="btn-group">
            <button class="btn orange sm" type="submit">{{ __('delivery.calendar.save_hold') }}</button>
            <a class="btn light sm" href="/portal/account">{{ __('delivery.calendar.open_account') }}</a>
          </div>
        </form>
      </details>
    </div>
  </div>
@endif

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('fedex.tracking') }}</th>
          <th>{{ __('fedex.from') }}</th>
          <th>{{ __('fedex.service') }}</th>
          <th>{{ __('fedex.status') }}</th>
          <th>{{ __('delivery.calendar.table_expected') }}</th>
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
          <td class="small">
            @if($s->status === 'delivered' && $s->delivered_at)
              {{ __('delivery.calendar.table_delivered') }} {{ $s->delivered_at->format('M j, Y') }}
            @elseif($s->estimated_delivery_at)
              {{ $s->estimated_delivery_at->format('M j, Y') }}
            @else
              —
            @endif
            @if($s->holdLocation)
              <br><span class="small">{{ __('delivery.calendar.table_held_at') }} {{ $s->holdLocation->name }}</span>
              @if($s->holdLocation->hours)<br><span class="small">{{ __('delivery.plan.hours') }}: {{ $s->holdLocation->hours }}</span>@endif
            @endif
          </td>
          <td class="small">{{ $s->created_at->format('M j, Y') }}</td>
          <td class="actions"><a class="btn sm light" href="/portal/track?number={{ rawurlencode($s->tracking_number) }}">{{ __('fedex.tracking') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="7">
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
