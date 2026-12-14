@extends('layouts.public')
@section('title', __('ui.public.office_services.browse_services_fedex_office'))
@section('content')
<div style="max-width:1100px;margin:0 auto;padding:10px 16px 24px;font-family:FedExSans,Arial,sans-serif">
  <div style="font-size:13px;color:#58595b;margin:6px 0 14px">{{ __('ui.common.nav.home_browse_services') }}</div>
  <h1 style="font-size:30px;font-weight:500;margin:0 0 8px">{{ __('ui.public.office_marketplace.browse_services') }}</h1>
  <p style="color:#58595b;max-width:720px">{{ __('ui.public.office_services.in_store_and_online_services_from_fedex_office') }}</p>

  @php
    $services = [
      {{ __('ui.public.office_services.online_notary_remote_online_notarization_for_d') }}
      {{ __('ui.public.office_services.passport_services_passport_photos_and_guidance') }}
      {{ __('ui.public.office_services.design_services_work_with_a_designer_on_logos') }}
      {{ __('ui.public.office_services.print_finishing_protection_binding_laminating') }}
      {{ __('ui.public.office_services.pack_ship_in_store_packing_services_and_fedex') }}
      {{ __('ui.public.office_services.ship_go_drop_pre_labeled_packages_and_go_recei') }}
      {{ __('ui.public.office_services.custom_printing_solutions_commercial_printing') }}
      {{ __('ui.public.office_services.fedex_office_onsite_solutions_onsite_print_and') }}
    ];
  @endphp
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px;margin:22px 0">
    @foreach($services as [$title, $desc])
    <div class="card">
      <h3 style="margin:0 0 8px;color:#4d148c">{{ $title }}</h3>
      <p class="small" style="margin:0 0 12px">{{ $desc }}</p>
      <a href="#quote" style="color:#007ab7;font-weight:600;text-decoration:none">{{ __('ui.public.office_services.get_started') }}</a>
    </div>
    @endforeach
  </div>

  <div id="quote" style="background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:22px;max-width:760px">
    <h2 style="margin-top:0;font-size:21px">{{ __('ui.public.office_services.request_a_service') }}</h2>
    <p class="small">{{ __('ui.public.office_services.tell_us_which_service_you_need_and_when_we_rep') }}</p>
    <form method="POST" action="{{ route('portal.support.ticket') }}">
      @csrf
      <input type="hidden" name="subject" value="{{ __('ui.public.office_services.office_service_request') }}">
      <div class="frow">
        <div><label class="f">{{ __('ui.public.office_print-products.your_name') }}</label><input type="text" name="name" required></div>
        <div><label class="f">{{ __('ui.common.fields.email') }}</label><input type="email" name="email" required></div>
      </div>
      <div class="frow">
        <div><label class="f">Service</label>
          <select name="product">
            @foreach($services as [$t, $d])<option>{{ $t }}</option>@endforeach
            <option>{{ __('ui.public.office_services.other_service') }}</option>
          </select></div>
        <div><label class="f">{{ __('ui.public.office_services.preferred_date') }}</label><input type="date" name="deadline"></div>
      </div>
      <label class="f">{{ __('ui.common.fields.details_2') }}</label>
      <textarea name="message" rows="4" required placeholder="{{ __('ui.public.office_services.what_do_you_need_done') }}"></textarea>
      <div style="margin-top:14px"><button class="btn orange" type="submit">{{ __('ui.common.actions.request_service') }}</button></div>
    </form>
  </div>
  <p style="margin-top:16px"><a href="/office/print-products" style="color:#007ab7">{{ __('ui.public.office_services.explore_print_products_design') }}</a> · <a href="/office" style="color:#007ab7">{{ __('ui.public.office_print-products.visit_marketplace') }}</a></p>
</div>
@endsection
