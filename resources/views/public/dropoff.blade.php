@extends('layouts.public')
@section('title', __('ui.public.dropoff.drop_off_packages_fedex'))
@section('content')
<div style="max-width:1000px;margin:0 auto;padding:10px 16px 24px;font-family:FedExSans,Arial,sans-serif">
  <div style="font-size:13px;color:#58595b;margin:6px 0 14px"><a href="/" style="color:#007ab7">FedEx Home</a> {{ __('ui.common.nav.drop_off_a_package') }}</div>
  <h1 style="font-size:30px;font-weight:500;margin:0 0 8px">{{ __('ui.public.dropoff.drop_off_packages') }}</h1>
  <p style="color:#58595b;max-width:700px">{{ __('ui.public.dropoff.pack_your_shipment_attach_the_label_securely_a') }}</p>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin:22px 0">
    <div class="card"><b style="color:#ff6200">1.</b> <b>{{ __('ui.public.dropoff.pack_it') }}</b><p class="small">{{ __('ui.public.dropoff.use_a_sturdy_box_cushion_contents_and_seal_all') }}</p></div>
    <div class="card"><b style="color:#ff6200">2.</b> <b>{{ __('ui.public.dropoff.label_it') }}</b><p class="small">{{ __('ui.public.dropoff.create_your_shipment_online_and_print_the_labe') }}</p></div>
    <div class="card"><b style="color:#ff6200">3.</b> <b>{{ __('ui.public.dropoff.drop_it_off') }}</b><p class="small">{{ __('ui.public.dropoff.bring_pre_labeled_packages_to_any_location_bel') }}</p></div>
    <div class="card"><b style="color:#ff6200">4.</b> <b>{{ __('ui.public.dropoff.track_it') }}</b><p class="small">{{ __('ui.public.dropoff.your_tracking_starts_with_the_first_scan') }} <a href="/portal/track" style="color:#007ab7">{{ __('ui.common.nav.track_a_package') }}</a></p></div>
  </div>

  <form method="GET" action="/en-us/shipping/drop-off-package.html" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;max-width:640px">
    @csrf
    <div style="flex:1;min-width:240px"><label class="f">{{ __('ui.public.dropoff.search_by_city_state_or_zip') }}</label><input type="text" name="q" value="{{ $q }}" placeholder="{{ __('ui.public.dropoff.e_g_memphis_or_38118') }}"></div>
    <button class="btn orange" type="submit">{{ __('ui.public.dropoff.find_locations') }}</button>
  </form>

  <h2 style="font-size:21px;font-weight:600;margin:26px 0 12px">FedEx locations ({{ $locations->count() }})</h2>
  @forelse($locations as $loc)
    <div style="border:1px solid #dfe0e8;border-radius:4px;background:#fff;padding:16px 20px;margin-bottom:12px">
      <b style="font-size:17px">{{ $loc->name }}</b> <span class="badge">{{ $loc->code }}</span>
      <div style="color:#58595b;margin-top:4px">{{ $loc->address }}<br>{{ $loc->city }}, {{ $loc->state }} {{ $loc->postal_code }} {{ $loc->country }}</div>
      @if($loc->phone)<div class="small" style="margin-top:4px">{{ $loc->phone }}</div>@endif
      @if($loc->hours)<div class="small" style="margin-top:2px">{{ $loc->hours }}</div>@endif
    </div>
  @empty
    <p>No locations match &ldquo;{{ $q }}&rdquo;. Try a nearby city or ZIP code.</p>
  @endforelse
  <p style="margin-top:18px"><a href="/portal/locations" style="color:#007ab7">{{ __('ui.public.dropoff.see_all_locations_hold_at_location_options') }}</a></p>
</div>
@endsection
