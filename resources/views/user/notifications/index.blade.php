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
        <button class="btn light sm" type="submit">{{ __('fedex.mark_all_read') }}</button>
      </form>
    @endif
    <a class="btn orange sm" href="#notification-preferences">{{ __('fedex.notify_matrix_title') }}</a>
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

    <div class="pref-notes">
      <div class="notice info" style="margin:0">
        <p class="small" style="margin:0">{{ __('fedex.notify_sms_hint') }}</p>
        <p class="small" style="margin:6px 0 0">{{ __('fedex.notify_telegram_hidden') }}</p>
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

<div class="card">
  <h2>{{ __('fedex.notify_categories_title') }}</h2>
  <dl class="kv">
    @foreach($events as $event => $meta)
      <div><dt>{{ $meta['label'] }}</dt><dd>{{ $meta['cat'] }}</dd></div>
    @endforeach
  </dl>
</div>
@endsection
