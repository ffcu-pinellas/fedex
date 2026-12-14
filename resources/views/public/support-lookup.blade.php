@extends('layouts.public')
@section('title', __('ui.public.support-lookup.check_your_support_ticket_fedex'))
@section('hero')
<div class="public-hero"><h1>{{ __('ui.public.support-lookup.check_up_on_your_support_ticket') }}</h1></div>
@endsection
@section('content')
<div class="card">
  <form method="GET" action="/portal/support/lookup" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
    <div style="flex:1;min-width:260px">
      <label class="f">{{ __('ui.public.support-lookup.enter_your_support_ticket_or_tracking_number') }}</label>
      <input type="text" name="t" value="{{ $q }}" placeholder="{{ __('ui.public.support-lookup.e_g_c_42_or_281397569145') }}">
    </div>
    <button class="btn orange" type="submit">{{ __('ui.public.support-lookup.check_now') }}</button>
  </form>

  @if($q !== '')
    @if($found)
      <h2 style="color:var(--purple-dark);margin-top:24px">{{ $title }} <span class="badge">{{ $status }}</span></h2>
      @foreach($lines as $line)<p>{{ $line }}</p>@endforeach
      @if($kind === 'tracking' && $shipment)
        <p><a class="btn" href="/portal/track?number={{ urlencode($shipment->tracking_number) }}">{{ __('ui.public.support-lookup.see_full_tracking_details') }}</a></p>
        <div class="timeline">
          @forelse($shipment->events as $e)
          <div class="ev"><div class="what">{{ $e->typeLabel() }}</div><div class="when">{{ $e->event_at->format('M j, Y g:i A') }} · {{ $e->locationLabel() }}</div>@if($e->remark_visible)<div>{{ $e->remark_visible }}</div>@endif</div>
          @empty<p class="small">{{ __('ui.public.support-lookup.label_created_waiting_for_first_scan') }}</p>@endforelse
        </div>
      @endif
      @if($ticket)
        <h3>{{ __('ui.common.shared.conversation') }}</h3>
        @forelse($ticket->messages as $msg)
          <div style="border:1px solid #dfe0e8;border-radius:4px;padding:12px 14px;margin-bottom:10px">
            <div class="small">{{ ucfirst($msg->sender_role ?? 'Customer') }} · {{ $msg->created_at->format('M j, Y g:i A') }}</div>
            <div>{{ $msg->body }}</div>
          </div>
        @empty<p class="small">{{ __('ui.public.claim-show.no_messages_yet') }}</p>@endforelse
      @endif
    @else
      <div class="flash-err" style="margin-top:20px">{{ $message }}</div>
      {{-- Lookup failure: contact support immediately without hunting for another page. --}}
      @php
        $lookupQ = trim((string) $q);
        $lookupIsTicket = (bool) preg_match('/^C-?\d+$/i', $lookupQ);
        $lookupIsTracking = ! $lookupIsTicket && preg_match('/^[0-9A-Za-z-]{6,40}$/', $lookupQ) && preg_match('/\d/', $lookupQ);
        $lookupSubject = $lookupIsTicket
            ? __('support.contact.subject_ticket', ['ref' => preg_match('/^C-/i', $lookupQ) ? strtoupper($lookupQ) : 'C-' . $lookupQ])
            : ($lookupIsTracking
                ? __('support.contact.subject_tracking', ['tracking' => $lookupQ])
                : __('support.contact.subject_default', ['query' => $lookupQ]));
      @endphp
      @include('public.partials.support-contact-form', [
          'prefill' => [
              'name' => auth()->user()?->name ?? '',
              'email' => auth()->user()?->email ?? '',
              'subject' => $lookupSubject,
              'tracking_number' => $lookupIsTracking ? $lookupQ : '',
          ],
          'fromLookup' => true,
          'query' => $lookupQ,
          'idPrefix' => 'lookup-contact',
      ])
    @endif
  @endif
  <p style="margin-top:18px"><a href="/portal/support">{{ __('ui.common.nav.contact_customer_support') }}</a></p>
</div>
@endsection
