@extends('layouts.public')
@section('title', __('ui.public.office_print-products.all_print_products_fedex_office'))
@section('content')
<div style="max-width:1100px;margin:0 auto;padding:10px 16px 24px;font-family:FedExSans,Arial,sans-serif">
  <div style="font-size:13px;color:#58595b;margin:6px 0 14px">{{ __('ui.common.nav.home_all_print_products') }}</div>
  <h1 style="font-size:30px;font-weight:500;margin:0 0 8px">{{ __('ui.public.office_print-products.explore_all_print_products') }}</h1>
  <p style="color:#58595b;max-width:720px">{{ __('ui.public.office_print-products.view_the_wide_range_of_customizable_products_y') }}</p>

  @php
    $cats = [
      ['Banners, Signs & Posters', 'Fabric, indoor, outdoor & retractable banners; acrylic, metal and yard signs; mounted and photo posters.'],
      {{ __('ui.public.office_print-products.cards_invitations_photo_gifts_greeting_holiday') }}
      {{ __('ui.public.office_print-products.branded_merchandise_packaging_custom_apparel_p') }}
      {{ __('ui.public.office_print-products.business_marketing_essentials_business_cards_l') }}
      {{ __('ui.public.office_print-products.document_printing_copies_custom_documents_manu') }}
      {{ __('ui.public.office_print-products.shipping_office_supplies_envelopes_mailers_mai') }}
      {{ __('ui.public.office_print-products.design_ideas_templates_thousands_of_pre_made_d') }}
      {{ __('ui.public.office_print-products.specialty_prints_blueprints_and_architecture_c') }}
    ];
  @endphp
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px;margin:22px 0">
    @foreach($cats as [$title, $desc])
    <div class="card">
      <h3 style="margin:0 0 8px;color:#4d148c">{{ $title }}</h3>
      <p class="small" style="margin:0 0 12px">{{ $desc }}</p>
      <a href="#quote" style="color:#007ab7;font-weight:600;text-decoration:none">{{ __('ui.public.office_marketplace.shop_now') }}</a>
    </div>
    @endforeach
  </div>

  <div id="quote" style="background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:22px;max-width:760px">
    <h2 style="margin-top:0;font-size:21px">{{ __('ui.public.office_print-products.start_your_print_project') }}</h2>
    <p class="small">{{ __('ui.public.office_print-products.tell_us_what_you_need_our_print_team_replies_w') }}</p>
    <form method="POST" action="{{ route('portal.support.ticket') }}">
      @csrf
      <input type="hidden" name="subject" value="{{ __('ui.public.office_print-products.print_quote_request') }}">
      <div class="frow">
        <div><label class="f">{{ __('ui.public.office_print-products.your_name') }}</label><input type="text" name="name" required></div>
        <div><label class="f">{{ __('ui.common.fields.email') }}</label><input type="email" name="email" required></div>
      </div>
      <div class="frow">
        <div><label class="f">{{ __('ui.public.office_print-products.product') }}</label>
          <select name="product">
            @foreach($cats as [$t, $d])<option>{{ $t }}</option>@endforeach
            <option>{{ __('ui.public.office_print-products.other_print_product') }}</option>
          </select></div>
        <div><label class="f">{{ __('ui.public.office_print-products.quantity_deadline') }}</label><input type="text" name="deadline" placeholder="{{ __('ui.public.office_print-products.e_g_500_flyers_needed_friday') }}"></div>
      </div>
      <label class="f">{{ __('ui.public.office_print-products.project_details') }}</label>
      <textarea name="message" rows="4" required placeholder="{{ __('ui.public.office_print-products.size_paper_colors_finishing') }}"></textarea>
      <div style="margin-top:14px"><button class="btn orange" type="submit">{{ __('ui.public.office_print-products.request_a_quote') }}</button></div>
    </form>
  </div>
  <p style="margin-top:16px"><a href="/office/services" style="color:#007ab7">{{ __('ui.public.office_marketplace.browse_services') }}</a> · <a href="/office" style="color:#007ab7">{{ __('ui.public.office_print-products.visit_marketplace') }}</a></p>
</div>
@endsection
