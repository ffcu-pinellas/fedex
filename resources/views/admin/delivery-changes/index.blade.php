@extends('layouts.portal')
@section('title', __('delivery.admin.title'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/delivery.css?v=20261214a">
@endpush
@section('content')
@php
  $checkedOptions = session()->hasOldInput() ? (array) old('options', []) : $settings['enabled_options'];
@endphp
<div class="page-head">
  <div>
    <h1 class="page">{{ __('delivery.admin.title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('delivery.admin.subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="{{ route('admin.dashboard') }}">{{ __('fedex.dashboard') }}</a>
    @if($canManageSettings)
      <a class="btn light sm" href="#delivery-settings">{{ __('delivery.admin.settings_title') }}</a>
    @endif
  </div>
</div>

<nav class="status-tabs" aria-label="{{ __('delivery.admin.title') }}">
  @foreach($filters as $f)
    <a class="status-tab{{ $filter === $f ? ' active' : '' }}"
       href="{{ route('admin.delivery-changes.index', array_filter(['status' => $f, 'q' => $search, 'type' => $typeFilter])) }}"
       @if($filter === $f) aria-current="page" @endif>
      {{ __('delivery.admin.tabs.' . $f) }} <span class="count">{{ $counts[$f] ?? 0 }}</span>
    </a>
  @endforeach
</nav>

<form class="filters" method="GET" action="{{ route('admin.delivery-changes.index') }}">
  <input type="hidden" name="status" value="{{ $filter }}">
  <div>
    <label class="f" for="dc-q">{{ __('delivery.admin.search_label') }}</label>
    <input id="dc-q" type="search" name="q" value="{{ $search }}" placeholder="{{ __('delivery.admin.search_placeholder') }}">
  </div>
  <div>
    <label class="f" for="dc-type">{{ __('delivery.admin.type_label') }}</label>
    <select id="dc-type" name="type">
      <option value="">{{ __('delivery.admin.all_types') }}</option>
      @foreach($types as $t)
        <option value="{{ $t }}" {{ $typeFilter === $t ? 'selected' : '' }}>{{ __('delivery.types.' . $t) }}</option>
      @endforeach
    </select>
  </div>
  <button class="btn sm" type="submit">{{ __('delivery.admin.filter') }}</button>
  @if($search !== '' || $typeFilter !== '')
    <a class="btn light sm" href="{{ route('admin.delivery-changes.index', ['status' => $filter]) }}">{{ __('delivery.admin.clear') }}</a>
  @endif
</form>

@if($changes->isEmpty())
  <div class="card">
    <div class="empty-state">
      <h3>{{ __('delivery.admin.empty_title') }}</h3>
      <p>{{ __('delivery.admin.empty_hint') }}</p>
      @if($filter !== 'all')
        <a class="btn light" href="{{ route('admin.delivery-changes.index', ['status' => 'all']) }}">{{ __('delivery.admin.tabs.all') }}</a>
      @endif
    </div>
  </div>
@else
  <div class="card flush">
    <div class="table-scroll">
      <table class="tbl dc-table">
        <thead>
          <tr>
            <th>{{ __('delivery.admin.col_request') }}</th>
            <th>{{ __('delivery.admin.col_customer') }}</th>
            <th>{{ __('delivery.admin.col_shipment') }}</th>
            <th>{{ __('delivery.admin.col_option') }}</th>
            <th>{{ __('delivery.admin.col_fee') }}</th>
            <th>{{ __('delivery.admin.col_status') }}</th>
            <th class="actions">{{ __('delivery.admin.col_actions') }}</th>
          </tr>
        </thead>
        <tbody>
        @foreach($changes as $c)
          @php $shipment = $c->shipment; @endphp
          <tr class="{{ $c->isPending() ? 'dc-row-pending' : '' }}">
            <td>
              <b>#{{ $c->id }}</b><br>
              <span class="small">{{ $c->created_at->format('M j, Y g:i A') }}</span><br>
              <span class="badge {{ $c->statusColor() }}">{{ $c->statusLabel() }}</span>
            </td>
            <td>
              {{ $c->user?->name ?? '—' }}<br>
              <span class="small">{{ $c->user?->email ?? '—' }}</span>
            </td>
            <td>
              @if($shipment)
                <a href="{{ route('admin.shipments.show', $shipment) }}"><b class="mono">{{ $shipment->tracking_number }}</b></a><br>
                <span class="small">{{ $shipment->recipient_name }} · {{ $shipment->statusLabel() }}</span>
              @else
                <span class="muted">—</span>
              @endif
            </td>
            <td class="dc-option-cell">
              <b>{{ $c->typeLabel() }}</b><br>
              <span class="small">{{ $c->summary() }}</span>
              @if($c->note)<br><span class="small muted">{{ __('delivery.your_note') }} {{ \Illuminate\Support\Str::limit($c->note, 120) }}</span>@endif
              @if($c->admin_note)<br><span class="small">{{ __('delivery.team_note') }} {{ \Illuminate\Support\Str::limit($c->admin_note, 120) }}</span>@endif
            </td>
            <td>${{ number_format((float) $c->fee, 2) }}</td>
            <td>
              <span class="badge {{ $c->statusColor() }}">{{ $c->statusLabel() }}</span>
              @if($c->reviewed_at)
                <br><span class="small">{{ $c->reviewer?->name ?? '—' }} · {{ $c->reviewed_at->format('M j, g:i A') }}</span>
              @endif
              @if($c->applied_at)
                <br><span class="small">{{ __('delivery.admin.applied') }} {{ $c->applied_at->format('M j, g:i A') }}</span>
              @endif
            </td>
            <td class="actions">
              @if($c->isPending())
                <details class="dc-review">
                  <summary class="btn sm orange">{{ __('delivery.admin.review') }}</summary>
                  <div class="dc-review-body">
                    <form method="POST" action="{{ route('admin.delivery-changes.approve', $c) }}">
                      @csrf
                      <label class="f" for="dc-fee-{{ $c->id }}">{{ __('delivery.admin.fee_label') }}</label>
                      <input id="dc-fee-{{ $c->id }}" type="number" name="fee" step="0.01" min="0" value="{{ number_format((float) $c->fee, 2, '.', '') }}">
                      <label class="f" for="dc-approve-note-{{ $c->id }}">{{ __('delivery.admin.note_optional') }}</label>
                      <input id="dc-approve-note-{{ $c->id }}" type="text" name="admin_note" maxlength="1000" placeholder="{{ __('delivery.admin.approve_note_placeholder') }}">
                      <button class="btn sm green" type="submit">{{ __('delivery.admin.approve') }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.delivery-changes.decline', $c) }}" class="dc-decline-form">
                      @csrf
                      <label class="f" for="dc-decline-note-{{ $c->id }}">{{ __('delivery.admin.decline_note_label') }}</label>
                      <input id="dc-decline-note-{{ $c->id }}" type="text" name="admin_note" maxlength="1000" placeholder="{{ __('delivery.admin.decline_note_placeholder') }}">
                      <button class="btn sm danger" type="submit">{{ __('delivery.admin.decline') }}</button>
                    </form>
                    <a class="btn sm light" href="{{ route('admin.delivery-changes.show', $c) }}">{{ __('delivery.admin.open_detail') }}</a>
                  </div>
                </details>
              @else
                <a class="btn sm light" href="{{ route('admin.delivery-changes.show', $c) }}">{{ __('delivery.admin.view') }}</a>
              @endif
            </td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
  </div>
  <div class="pager">{{ $changes->links() }}</div>
@endif

{{-- Settings panel: enabled options, fees, auto-approve, cutoff note, hold instructions --}}
@if($canManageSettings)
  <details class="card dc-settings" id="delivery-settings" @if($errors->any()) open @endif>
    <summary class="dc-settings-summary">
      <h3 style="display:inline;margin:0;color:var(--purple-dark)">{{ __('delivery.admin.settings_title') }}</h3>
      <span class="small">{{ __('delivery.admin.settings_subtitle') }}</span>
    </summary>
    <form method="POST" action="{{ route('admin.delivery-changes.settings') }}" style="margin-top:14px">
      @csrf
      <div class="dc-settings-grid">
        <div class="dc-setting">
          <label class="check-row" for="dc-set-enabled">
            <input type="hidden" name="enabled" value="0">
            <input id="dc-set-enabled" type="checkbox" name="enabled" value="1" {{ old('enabled', $settings['enabled']) ? 'checked' : '' }}>
            <span>{{ __('delivery.admin.set_enabled') }}</span>
          </label>
          <p class="field-note">{{ __('delivery.admin.set_enabled_hint') }}</p>
        </div>
        <div class="dc-setting">
          <label class="check-row" for="dc-set-require">
            <input type="hidden" name="require_approval" value="0">
            <input id="dc-set-require" type="checkbox" name="require_approval" value="1" {{ old('require_approval', $settings['require_approval']) ? 'checked' : '' }}>
            <span>{{ __('delivery.admin.set_require_approval') }}</span>
          </label>
          <p class="field-note">{{ __('delivery.admin.set_require_approval_hint') }}</p>
        </div>
      </div>

      <fieldset class="dc-setting">
        <legend class="f">{{ __('delivery.admin.set_options') }}</legend>
        <div class="dc-check-grid">
          @foreach($types as $t)
            <label class="check-row" for="dc-opt-{{ $t }}">
              <input id="dc-opt-{{ $t }}" type="checkbox" name="options[]" value="{{ $t }}" {{ in_array($t, $checkedOptions, true) ? 'checked' : '' }}>
              <span>{{ __('delivery.types.' . $t) }}</span>
            </label>
          @endforeach
        </div>
        <p class="field-note">{{ __('delivery.admin.set_options_hint') }}</p>
      </fieldset>

      <div class="frow">
        <div>
          <label class="f" for="dc-set-fee">{{ __('delivery.admin.set_default_fee') }}</label>
          <input id="dc-set-fee" type="number" name="fee" step="0.01" min="0" value="{{ old('fee', number_format((float) $settings['fee'], 2, '.', '')) }}">
          <p class="field-note">{{ __('delivery.admin.set_default_fee_hint') }}</p>
        </div>
        <div>
          <label class="f" for="dc-set-hold-days">{{ __('delivery.admin.set_hold_days') }}</label>
          <input id="dc-set-hold-days" type="number" name="hold_days" min="1" max="60" value="{{ old('hold_days', $holdDays) }}">
          <p class="field-note">{{ __('delivery.admin.set_hold_days_hint') }}</p>
        </div>
      </div>

      <fieldset class="dc-setting">
        <legend class="f">{{ __('delivery.admin.set_fee_overrides') }}</legend>
        <div class="dc-fee-grid">
          @foreach($types as $t)
            <div>
              <label class="f" for="dc-fee-override-{{ $t }}">{{ __('delivery.types.' . $t) }}</label>
              <input id="dc-fee-override-{{ $t }}" type="number" step="0.01" min="0" name="fees[{{ $t }}]"
                     value="{{ old('fees.' . $t, array_key_exists($t, $settings['fees']) ? number_format((float) $settings['fees'][$t], 2, '.', '') : '') }}"
                     placeholder="{{ __('delivery.admin.fee_override_placeholder') }}">
            </div>
          @endforeach
        </div>
        <p class="field-note">{{ __('delivery.admin.set_fee_overrides_hint') }}</p>
      </fieldset>

      <label class="f" for="dc-set-cutoff">{{ __('delivery.admin.set_cutoff_note') }}</label>
      <textarea id="dc-set-cutoff" name="cutoff_note" rows="2" maxlength="500">{{ old('cutoff_note', $settings['cutoff_note']) }}</textarea>
      <p class="field-note">{{ __('delivery.admin.set_cutoff_hint') }}</p>

      <label class="f" for="dc-set-hold-instructions">{{ __('delivery.admin.set_hold_instructions') }}</label>
      <textarea id="dc-set-hold-instructions" name="hold_instructions" rows="3" maxlength="1000">{{ old('hold_instructions', $settings['hold_instructions']) }}</textarea>
      <p class="field-note">{{ __('delivery.admin.set_hold_instructions_hint') }}</p>

      <div class="btn-group" style="margin-top:12px">
        <button class="btn orange sm" type="submit">{{ __('delivery.admin.save_settings') }}</button>
      </div>
    </form>
  </details>
@endif
@endsection
