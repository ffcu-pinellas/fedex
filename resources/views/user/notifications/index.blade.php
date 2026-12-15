@extends('layouts.portal')
@section('title', __('ui.common.nav.notifications'))
@section('content')
@php
  $channels = [
    'in_app' => __('fedex.notify_in_app'),
    'email' => __('fedex.notify_email'),
    'sms' => __('fedex.notify_sms'),
  ];
  $events = [
    'shipment_created' => ['label' => __('fedex.notify_event_shipment_created'), 'cat' => __('fedex.notify_cat_shipment_created')],
    'status_change' => ['label' => __('fedex.notify_event_status_change'), 'cat' => __('fedex.notify_cat_status_change')],
    'out_for_delivery' => ['label' => __('fedex.notify_event_out_for_delivery'), 'cat' => __('fedex.notify_cat_out_for_delivery')],
    'delivered' => ['label' => __('fedex.notify_event_delivered'), 'cat' => __('fedex.notify_cat_delivered')],
    'exception' => ['label' => __('fedex.notify_event_exception'), 'cat' => __('fedex.notify_cat_exception')],
    'pod_uploaded' => ['label' => __('fedex.notify_event_pod_uploaded'), 'cat' => __('fedex.notify_cat_pod_uploaded')],
    'ticket_reply' => ['label' => __('fedex.notify_event_ticket_reply'), 'cat' => __('fedex.notify_cat_ticket_reply')],
  ];
@endphp
<div class="page-head">
  <div>
    <h1 class="page">{{ __('fedex.notifications_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.notify_subtitle', ['count' => $unread]) }}</p>
  </div>
  <div class="actions">
    @if($unread > 0)
      <form method="POST" action="{{ route('portal.notifications.read-all') }}">
        @csrf
        <button class="btn orange sm" type="submit">{{ __('fedex.mark_all_read') }}</button>
      </form>
    @endif
    <a class="btn light sm" href="#notification-preferences">{{ __('fedex.preferences') }}</a>
  </div>
</div>

<div class="card" style="margin-bottom:16px">
  <div class="card-pad">
    <form method="GET" action="{{ route('portal.notifications.index') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
      <div>
        <label class="f" for="notif-type">Type</label>
        <select id="notif-type" name="type">
          <option value="">All types</option>
          @foreach($types ?? [] as $t)<option value="{{ $t }}" {{ ($filterType ?? '') === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach
        </select>
      </div>
      <label style="display:flex;gap:6px;align-items:center;padding-bottom:8px"><input type="checkbox" name="unread" value="1" {{ ($filterUnread ?? false) ? 'checked' : '' }}> Unread only</label>
      <button class="btn light sm" type="submit">Filter</button>
      <a class="btn light sm" href="{{ route('portal.notifications.index') }}">Clear</a>
    </form>
    <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">
      <span class="small" style="align-self:center">Presets:</span>
      <a class="btn light sm {{ ($filterPreset ?? '') === 'important' ? 'orange' : '' }}" href="{{ route('portal.notifications.index', ['preset' => 'important']) }}">Only important</a>
      <a class="btn light sm {{ ($filterPreset ?? '') === 'quiet' ? 'orange' : '' }}" href="{{ route('portal.notifications.index', ['preset' => 'quiet']) }}">Quiet (delivery only)</a>
      <a class="btn light sm {{ ($filterPreset ?? '') === 'all' ? 'orange' : '' }}" href="{{ route('portal.notifications.index', ['preset' => 'all']) }}">Everything</a>
      <span class="small muted" style="align-self:center">Email digest:
        <strong>{{ ['immediate' => 'Immediate', 'daily' => 'Daily', 'weekly' => 'Weekly', 'off' => 'Off (held)'][$prefs['email_digest_frequency'] ?? 'immediate'] ?? 'Immediate' }}</strong>
        — change it in Preferences below. Security mail always sends immediately.</span>
    </div>
  </div>
</div>

<div class="card flush" id="notification-activity">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('fedex.notify_activity_title') }}</h2>
      @if($unread > 0)<span class="badge orange">{{ __('fedex.notify_unread_count', ['count' => $unread]) }}</span>@endif
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th style="width:28px"><span class="sr-only">{{ __('fedex.status') }}</span></th>
          <th>{{ __('fedex.notification') }}</th>
          <th>{{ __('fedex.when') }}</th>
          <th class="actions">{{ __('fedex.action') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($notifications as $n)
        <tr class="{{ $n->isRead() ? '' : 'unread-row' }}">
          <td>@if($n->isRead())<span class="muted" aria-hidden="true">—</span>@else<span class="status-dot orange" aria-hidden="true"></span><span class="sr-only">{{ __('fedex.notify_unread_count', ['count' => 1]) }}</span>@endif</td>
          <td>
            <span class="{{ $n->isRead() ? '' : 'unread-title' }}">{{ $n->title }}</span>
            @if($n->body)<br><span class="small">{{ $n->body }}</span>@endif
            @if($n->shipment_id || $n->tracking_number)
              <br><a class="small" href="{{ $n->shipment_id ? route('user.shipments.show', $n->shipment_id) : '/portal/track?number=' . rawurlencode((string) $n->tracking_number) }}">
                {{ __('ui.user.notifications.view_shipment') }} @if($n->tracking_number)<span class="mono">{{ $n->tracking_number }}</span>@endif
              </a>
            @endif
          </td>
          <td class="small" style="white-space:nowrap">{{ $n->created_at->format('M j, Y H:i') }}</td>
          <td class="actions">
            @unless($n->isRead())
              <form method="POST" action="{{ route('portal.notifications.read', $n) }}">
                @csrf
                <button class="btn sm light" type="submit">{{ __('fedex.mark_read') }}</button>
              </form>
            @else
              <span class="muted small">—</span>
            @endunless
          </td>
        </tr>
      @empty
        <tr>
          <td colspan="4">
            <div class="empty-state">
              <h3>{{ __('fedex.no_notifications') }}</h3>
              <p>{{ __('fedex.notify_empty_hint') }}</p>
            </div>
          </td>
        </tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $notifications->links() }}</div>

<div class="card" id="notification-preferences">
  <div class="card-title">
    <h2>{{ __('fedex.notify_matrix_title') }}</h2>
    <span class="badge blue">{{ __('fedex.channels') }}</span>
  </div>
  <p class="small" style="margin-top:0">{{ __('fedex.notify_matrix_help') }}</p>

  <form method="POST" action="{{ route('portal.notifications.prefs') }}">
    @csrf
    <div class="table-scroll">
      <table class="tbl pref-matrix">
        <thead>
          <tr>
            <th scope="col">{{ __('fedex.notify_event') }}</th>
            @foreach($channels as $key => $label)
              <th scope="col" class="center">{{ $label }}</th>
            @endforeach
          </tr>
        </thead>
        <tbody>
        @foreach($events as $event => $meta)
          <tr>
            <th scope="row">
              <span class="pref-event">{{ $meta['label'] }}</span>
              <span class="small pref-cat">{{ $meta['cat'] }}</span>
            </th>
            @foreach($channels as $key => $label)
              @php
                $cellKey = $event . '_' . $key;
                $default = $key === 'sms' ? (bool) ($prefs['sms'] ?? false) : (bool) ($prefs[$event] ?? true);
                $checked = (bool) ($prefs[$cellKey] ?? $default);
              @endphp
              <td class="center">
                <input type="checkbox" id="pref-{{ $cellKey }}" name="prefs[{{ $cellKey }}]" value="1" {{ $checked ? 'checked' : '' }} aria-label="{{ $meta['label'] }} — {{ $label }}">
                <label class="sr-only" for="pref-{{ $cellKey }}">{{ $meta['label'] }} — {{ $label }}</label>
              </td>
            @endforeach
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>

    <div style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin:14px 0">
      <div>
        <label class="f" for="email-digest-frequency">Email digest frequency</label>
        <select id="email-digest-frequency" name="email_digest_frequency">
          @foreach(['immediate' => 'Immediate (send as they happen)', 'daily' => 'Daily digest', 'weekly' => 'Weekly digest', 'off' => 'Off — hold email (in-app stays on)'] as $val => $label)
            <option value="{{ $val }}" {{ ($prefs['email_digest_frequency'] ?? 'immediate') === $val ? 'selected' : '' }}>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <span class="small muted">Digest email is released by the scheduled mail drain; security and verification mail always sends immediately.</span>
    </div>

    <div class="pref-notes">
      <div class="notice info" style="margin:0">
        <p class="small" style="margin:0">{{ __('fedex.notify_sms_hint') }}</p>
        @unless($smsConfigured)
          <p class="small" style="margin:6px 0 0">{{ __('fedex.notify_sms_not_configured') }}</p>
        @endunless
      </div>
      <div class="notice warn" style="margin:0">
        <p class="small" style="margin:0"><b>{{ __('fedex.notify_quiet_title') }}</b> {{ __('fedex.notify_quiet_hint') }}</p>
      </div>
    </div>

    <div class="btn-group" style="margin-top:16px">
      <button class="btn orange" type="submit">{{ __('ui.common.actions.save_preferences') }}</button>
    </div>
  </form>
</div>

<details class="card">
  <summary class="section-summary">{{ __('fedex.notify_categories_title') }}</summary>
  <dl class="kv" style="margin-top:14px">
    @foreach($events as $event => $meta)
      <div><dt>{{ $meta['label'] }}</dt><dd>{{ $meta['cat'] }}</dd></div>
    @endforeach
  </dl>
</details>
@endsection
