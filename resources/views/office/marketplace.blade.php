@extends('layouts.public')
@section('title', __('ui.public.office_marketplace.fedex_office_marketplace_2'))
@section('content')
<div style="font-family:FedExSans,Arial,sans-serif">
  <div style="background:linear-gradient(135deg,#4d148c,#2b0b59);color:#fff;padding:44px 22px">
    <div style="max-width:1100px;margin:0 auto">
      <div style="font-size:13px;opacity:.85;margin-bottom:10px">{{ __('ui.public.office_marketplace.fedex_office_marketplace') }}</div>
      <h1 style="font-size:36px;font-weight:600;margin:0 0 10px">{{ __('ui.public.office_marketplace.print_pack_ship_all_in_one_place') }}</h1>
      <p style="max-width:620px;margin:0 0 20px;opacity:.92">{{ __('ui.public.office_marketplace.design_and_print_products_online_browse_in_sto') }}</p>
      <a href="/office/print-products" class="btn orange" style="display:inline-block;text-decoration:none;margin-right:10px">{{ __('ui.public.office_marketplace.explore_print_products') }}</a>
      <a href="/office/services" class="btn" style="display:inline-block;text-decoration:none;background:#fff;color:#4d148c">{{ __('ui.public.office_marketplace.browse_services') }}</a>
    </div>
  </div>

  <div style="max-width:1100px;margin:0 auto;padding:24px 16px">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px">
      <div class="card" style="border-top:4px solid #ff6200"><h3 style="margin-top:0;color:#4d148c">Save $20 on a print order of $100 or more</h3><p class="small">{{ __('ui.public.office_marketplace.use_code') }} <b>TIE201</b> {{ __('ui.public.office_marketplace.at_checkout_details_apply_to_print_products') }}</p></div>
      <div class="card" style="border-top:4px solid #ff6200"><h3 style="margin-top:0;color:#4d148c">Save $30 on a print order of $150 or more</h3><p class="small">{{ __('ui.public.office_marketplace.use_code') }} <b>TIE315</b> {{ __('ui.public.office_marketplace.at_checkout_details_apply_to_print_products') }}</p></div>
      <div class="card" style="border-top:4px solid #ff6200"><h3 style="margin-top:0;color:#4d148c">{{ __('ui.public.office_marketplace.see_products_up_close') }}</h3><p class="small">{{ __('ui.public.office_marketplace.get_the_print_sample_kit_and_feel_the_paper_fi') }}</p><a href="/office/print-products#quote" style="color:#007ab7;font-weight:600">{{ __('ui.public.office_marketplace.get_kit') }}</a></div>
    </div>

    <h2 style="font-size:24px;font-weight:600;margin:32px 0 14px">{{ __('ui.public.office_marketplace.shop_by_category') }}</h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
      @foreach([['Banners, Signs & Posters','/office/print-products'],['Cards, Invitations & Photo Gifts','/office/print-products'],['Branded Merchandise & Packaging','/office/print-products'],['Business Cards & Marketing','/office/print-products'],['Pack & Ship Services','/office/services'],['Shipping Supplies','/office/print-products']] as [$t,$u])
      <a href="{{ $u }}" style="text-decoration:none"><div class="card" style="height:100%"><b style="color:#4d148c">{{ $t }}</b><div class="small" style="margin-top:6px">{{ __('ui.public.office_marketplace.shop_now') }}</div></div></a>
      @endforeach
    </div>

    <div style="background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:22px;margin-top:30px;display:flex;gap:20px;flex-wrap:wrap;align-items:center">
      <div style="flex:1;min-width:260px"><b style="font-size:18px">{{ __('ui.public.office_marketplace.become_a_print_preferred_member') }}</b><p class="small" style="margin:6px 0 0">{{ __('ui.public.office_marketplace.start_saving_on_every_print_order_and_get_offe') }}</p></div>
      <a href="/office/print-products#quote" class="btn orange" style="text-decoration:none">{{ __('ui.public.office_marketplace.apply_now') }}</a>
    </div>
    <p style="margin-top:18px"><a href="/portal/locations" style="color:#007ab7">{{ __('ui.public.office_marketplace.find_a_fedex_office_location') }}</a> · <a href="/portal/support" style="color:#007ab7">{{ __('ui.common.nav.customer_support_2') }}</a></p>
  </div>
</div>
@endsection
