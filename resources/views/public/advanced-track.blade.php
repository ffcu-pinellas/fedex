@extends('layouts.public')
@section('title', __('ui.public.advanced-track.advanced_shipment_tracking_fedex'))
@section('content')
<div style="max-width:1000px;margin:0 auto;padding:10px 16px 24px;font-family:FedExSans,Arial,sans-serif">
  <div style="font-size:13px;color:#58595b;margin:6px 0 14px"><a href="/portal/track" style="color:#007ab7">{{ __('ui.common.fields.tracking') }}</a> {{ __('ui.common.nav.advanced_shipment_tracking') }}</div>
  <h1 style="font-size:30px;font-weight:500;margin:0 0 8px">{{ __('ui.public.advanced-track.advanced_shipment_tracking') }}</h1>
  <p style="color:#58595b;max-width:680px">{{ __('ui.public.advanced-track.track_up_to_30_shipments_at_once_view_detailed') }}</p>

  <form method="GET" action="/en-us/tracking/advanced.html" style="max-width:640px;margin-top:18px">
    @csrf
    <label class="f" for="numbers" style="font-weight:600">{{ __('ui.public.advanced-track.tracking_numbers') }}</label>
    <textarea id="numbers" name="numbers" rows="6" placeholder="281397569145&#10;784512369852" style="width:100%;border:1px solid #767676;border-radius:2px;padding:12px 14px;font-size:16px;font-family:inherit">{{ $raw }}</textarea>
    <div style="margin-top:14px"><button class="btn orange" type="submit">{{ __('ui.common.actions.track') }}</button></div>
    <p class="small" style="margin-top:8px">{{ __('ui.public.advanced-track.separate_numbers_with_commas_spaces_or_new_lin') }}</p>
  </form>

  @if($searched)
    <h2 style="font-size:21px;font-weight:600;margin:28px 0 12px">Results ({{ count($results) }})</h2>
    @forelse($results as $r)
      <div style="border:1px solid #dfe0e8;border-radius:4px;background:#fff;padding:16px 20px;margin-bottom:12px">
        @if($r['shipment'])
          <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:baseline">
            <b style="font-size:18px">{{ $r['shipment']->tracking_number }}</b>
            <span style="color:var(--purple-dark,#4d148c);font-weight:700;text-transform:uppercase">{{ $r['shipment']->statusLabel() }}</span>
            <span style="color:#58595b">{{ $r['shipment']->service->name ?? '' }}</span>
            <span style="flex:1"></span>
            <a href="/portal/track?number={{ urlencode($r['shipment']->tracking_number) }}" style="color:#007ab7">{{ __('ui.public.advanced-track.view_details') }}</a>
          </div>
          <div style="color:#58595b;margin-top:6px">{{ $r['shipment']->routeSummary() }}@if($r['shipment']->estimated_delivery_at) · {{ __('ui.common.fields.estimated_delivery') }} {{ $r['shipment']->estimated_delivery_at->format('M j, Y') }}@endif</div>
        @else
          <b>{{ $r['input'] }}</b> <span style="color:#b9002b;font-weight:600">{{ __('ui.public.advanced-track.no_results_found') }}</span>
          <div class="small" style="margin-top:4px">{{ __('ui.public.advanced-track.check_the_number_and_try_again_tracking_detail') }}</div>
        @endif
      </div>
    @empty
      <p>{{ __('ui.public.advanced-track.enter_at_least_one_tracking_number') }}</p>
    @endforelse
  @endif

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-top:30px">
    <div class="card"><h3 style="margin-top:0;color:#4d148c">{{ __('ui.public.advanced-track.detailed_events') }}</h3><p class="small">{{ __('ui.public.advanced-track.see_every_scan_facility_and_delivery_attempt_f') }}</p></div>
    <div class="card"><h3 style="margin-top:0;color:#4d148c">{{ __('ui.public.advanced-track.email_updates') }}</h3><p class="small">{{ __('ui.public.advanced-track.subscribe_on_any_tracking_result_to_get_status') }}</p></div>
    <div class="card"><h3 style="margin-top:0;color:#4d148c">{{ __('ui.public.advanced-track.manage_delivery') }}</h3><p class="small">{{ __('ui.public.advanced-track.signed_in_customers_can_add_delivery_instructi') }}</p></div>
  </div>
</div>
@endsection
