@extends('layouts.portal')
@section('title', __('ui.common.nav.notifications'))
@section('content')
<h1 class="page">{{ __('fedex.notifications_title') }}</h1>
<p class="subtitle">{{ $unread }} {{ __('ui.user.notifications.unread_choose_email_and_in_app_alerts_by_event') }}</p>

<form method="POST" action="{{ route('portal.notifications.read-all') }}" style="margin-bottom:12px">@csrf<button class="btn light sm">{{ __('fedex.mark_all_read') }}</button></form>

<div class="card" style="padding:0">
<table class="tbl">
    <tr><th></th><th>{{ __('fedex.notification') }}</th><th>{{ __('fedex.when') }}</th><th>{{ __('fedex.action') }}</th></tr>
    @forelse($notifications as $n)
    <tr style="{{ $n->isRead() ? '' : 'font-weight:600' }}">
        <td>{{ $n->isRead() ? '—' : '●' }}</td>
        <td>
            {{ $n->title }}
            @if($n->body)<br><span class="small">{{ $n->body }}</span>@endif
            @if($n->shipment_id)<br><a class="small" href="{{ route('user.shipments.show', $n->shipment_id) }}">{{ __('ui.user.notifications.view_shipment') }} {{ $n->tracking_number }}</a>@endif
        </td>
        <td>{{ $n->created_at->format('M j, H:i') }}</td>
        <td>@unless($n->isRead())<form method="POST" action="{{ route('portal.notifications.read', $n) }}">@csrf<button class="btn sm light">{{ __('fedex.mark_read') }}</button></form>@endunless</td>
    </tr>
    @empty<tr><td colspan="4">{{ __('fedex.no_notifications') }}</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $notifications->links() }}</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('fedex.preferences') }}</h2>
    <form method="POST" action="{{ route('portal.notifications.prefs') }}">
        @csrf
        @php
            $channels = ['in_app' => __('ui.user.notifications.in_app_notifications'), 'email' => 'Email'];
            $events = ['shipment_created' => __('ui.common.shared.shipment_created'), 'status_change' => __('ui.user.notifications.status_changes'), 'out_for_delivery' => __('ui.common.status.out_for_delivery'), 'delivered' => 'Delivered', 'exception' => __('ui.common.status.exceptions'), 'ticket_reply' => __('ui.user.notifications.support_replies'), 'pod_uploaded' => __('ui.common.shared.proof_of_delivery')];
        @endphp
        <h3>{{ __('fedex.channels') }}</h3>
        @foreach($channels as $key => $label)
        <label style="display:block;margin:6px 0"><input type="checkbox" name="prefs[{{ $key }}]" value="1" {{ ($prefs[$key] ?? false) ? 'checked' : '' }}> {{ $label }}</label>
        @endforeach
        <h3>{{ __('fedex.events') }}</h3>
        @foreach($events as $key => $label)
        <label style="display:block;margin:6px 0"><input type="checkbox" name="prefs[{{ $key }}]" value="1" {{ ($prefs[$key] ?? true) ? 'checked' : '' }}> {{ $label }}</label>
        @endforeach
        <button class="btn orange" style="margin-top:14px">{{ __('ui.common.actions.save_preferences') }}</button>
    </form>
</div>
@endsection
