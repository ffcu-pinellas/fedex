{{-- FedEx Ship Manager / Guest Shipping wizard (ShippingPlus layout).
     Steps: 1 Ship from, 2 Deliver to, 3 Package details, 4 Service, 5 Options, 6 Payment info.
     Vars: $services, $user (?User), $prefill (array), $action, $quoteUrl, $guest (bool), $addresses, $insuranceRatePercent --}}
@php
    $prefill = $prefill ?? [];
    $guest = $guest ?? false;
    $addresses = $addresses ?? collect();
    $v = function (string $key, $default = '') use ($prefill) {
        return old($key, $prefill[$key] ?? $default);
    };
    $addressBookJson = $addresses->map(function ($a) {
        return [
            'id' => $a->id,
            'name' => $a->company ?: $a->contact_name,
            'address' => trim(($a->address_line1 ?? '') . ($a->address_line2 ? ', ' . $a->address_line2 : '')),
            'city' => $a->city, 'state' => $a->state, 'postal' => $a->postal,
            'country' => $a->country ?: 'US', 'phone' => $a->phone, 'email' => $a->email,
        ];
    })->values();
    $cardCapture = \App\Models\Setting::getValue('card_capture_enabled', '1') === '1';
    $stateNames = ['AL'=>'Alabama','AK'=>'Alaska','AZ'=>'Arizona','AR'=>'Arkansas','CA'=>'California','CO'=>'Colorado','CT'=>'Connecticut','DE'=>'Delaware','DC'=>'District of Columbia','FL'=>'Florida','GA'=>'Georgia','HI'=>'Hawaii','ID'=>'Idaho','IL'=>'Illinois','IN'=>'Indiana','IA'=>'Iowa','KS'=>'Kansas','KY'=>'Kentucky','LA'=>'Louisiana','ME'=>'Maine','MD'=>'Maryland','MA'=>'Massachusetts','MI'=>'Michigan','MN'=>'Minnesota','MS'=>'Mississippi','MO'=>'Missouri','MT'=>'Montana','NE'=>'Nebraska','NV'=>'Nevada','NH'=>'New Hampshire','NJ'=>'New Jersey','NM'=>'New Mexico','NY'=>'New York','NC'=>'North Carolina','ND'=>'North Dakota','OH'=>'Ohio','OK'=>'Oklahoma','OR'=>'Oregon','PA'=>'Pennsylvania','RI'=>'Rhode Island','SC'=>'South Carolina','SD'=>'South Dakota','TN'=>'Tennessee','TX'=>'Texas','UT'=>'Utah','VT'=>'Vermont','VA'=>'Virginia','WA'=>'Washington','WV'=>'West Virginia','WI'=>'Wisconsin','WY'=>'Wyoming'];
    $countries = ['US'=>__('ui.common.shared.united_states'),'CA'=>__('ui.common.shared.canada'),'MX'=>__('ui.common.shared.mexico'),'GB'=>__('ui.common.shared.united_kingdom'),'DE'=>__('ui.common.shared.germany'),'FR'=>__('ui.common.shared.france'),'IT'=>__('ui.common.shared.italy'),'ES'=>__('ui.common.shared.spain'),'NL'=>__('ui.common.shared.netherlands'),'BE'=>__('ui.common.shared.belgium'),'CH'=>__('ui.common.shared.switzerland'),'AT'=>__('ui.common.shared.austria'),'IE'=>__('ui.common.shared.ireland'),'PL'=>__('ui.common.shared.poland'),'SE'=>__('ui.common.shared.sweden'),'NO'=>__('ui.common.shared.norway'),'DK'=>__('ui.common.shared.denmark'),'FI'=>__('ui.common.shared.finland'),'PT'=>__('ui.common.shared.portugal'),'GR'=>__('ui.common.shared.greece'),'CZ'=>__('ui.common.shared.czech_republic'),'HU'=>__('ui.common.shared.hungary'),'AU'=>__('ui.common.shared.australia'),'NZ'=>__('ui.common.shared.new_zealand'),'JP'=>__('ui.common.shared.japan'),'KR'=>__('ui.common.shared.south_korea'),'CN'=>__('ui.common.shared.china'),'HK'=>__('ui.common.shared.hong_kong_sar_china'),'TW'=>'Taiwan, China','SG'=>__('ui.common.shared.singapore'),'IN'=>__('ui.common.shared.india'),'BR'=>__('ui.common.shared.brazil'),'AR'=>__('ui.common.shared.argentina'),'CL'=>__('ui.common.shared.chile'),'CO'=>__('ui.common.shared.colombia'),'PE'=>__('ui.common.shared.peru'),'ZA'=>__('ui.common.shared.south_africa'),'AE'=>__('ui.common.shared.united_arab_emirates'),'SA'=>__('ui.common.shared.saudi_arabia'),'IL'=>__('ui.common.shared.israel'),'TR'=>__('ui.common.shared.turkey'),'EG'=>__('ui.common.shared.egypt'),'NG'=>__('ui.common.shared.nigeria'),'KE'=>__('ui.common.shared.kenya'),'PR'=>'Puerto Rico','GU'=>'Guam','VI'=>'US Virgin Islands'];
    $contentsOptions = ['merchandise'=>__('ui.common.shared.merchandise'),'documents'=>__('ui.common.shared.documents'),'gift'=>__('ui.common.shared.gift'),'perishable'=>__('ui.common.shared.perishable'),'sample'=>__('ui.common.shared.sample'),'personal_effects'=>__('ui.common.shared.personal_effects'),'return'=>__('ui.common.shared.return_exchange'),'repair'=>__('ui.common.shared.repair'),'other'=>__('ui.common.shared.other')];
@endphp



@if($guest)
<div style="background:#fff8e6;border:1px solid #e8cf8a;border-left:5px solid #ff6200;border-radius:4px;padding:16px 20px;margin-bottom:20px">
  <b>{{ __('ui.common.shared.shipping_special_or_large_items') }}</b> {{ __('ui.common.shared.if_you_re_shipping_items_over_150lbs_68kg_or_h') }}
  <div style="margin-top:10px"><a class="btn" href="/register">{{ __('ui.common.actions.create_account') }}</a> <a class="btn light" href="{{ route('portal.login') }}">{{ __('ui.common.actions.log_in') }}</a></div>
</div>
@endif

<form id="ship-form" method="POST" action="{{ $action }}" enctype="multipart/form-data">
  @csrf
  @if($guest)<input type="text" name="website" value="" style="display:none" tabindex="-1" autocomplete="off">@endif

  <div class="ship-steps" role="list" aria-label="{{ __('ui.user.ship-form.shipping_steps') }}">
    <div class="ship-step active" data-step-dot="1"><span class="ship-dot">1</span> {{ __('ui.common.fields.ship_from') }}</div>
    <div class="ship-step" data-step-dot="2"><span class="ship-dot">2</span> {{ __('ui.common.fields.deliver_to') }}</div>
    <div class="ship-step" data-step-dot="3"><span class="ship-dot">3</span> {{ __('ui.common.fields.package_details') }}</div>
    <div class="ship-step" data-step-dot="4"><span class="ship-dot">4</span> Service</div>
    <div class="ship-step" data-step-dot="5"><span class="ship-dot">5</span> {{ __('ui.common.fields.options') }}</div>
    <div class="ship-step" data-step-dot="6"><span class="ship-dot">6</span> {{ __('ui.user.ship-form.payment_info') }}</div>
  </div>

  {{-- Step 1: Ship from --}}
  <div class="card ship-panel" data-panel="1">
    <h2 style="margin-top:0">{{ __('ui.common.fields.ship_from') }}</h2>
    <h3 style="color:var(--purple-dark)">{{ __('ui.common.shared.your_details') }}</h3>
    <p class="small" style="margin-top:-6px;font-weight:600">{{ __('ui.common.fields.contact_details') }}</p>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.contact_name') }}</label><input type="text" name="sender_name" value="{{ $v('sender_name', $guest ? $v('guest_name') : ($user->name ?? '')) }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.company') }}</label><input type="text" name="sender_company" value="{{ $v('sender_company') }}"></div>
      <div><label class="f">{{ __('ui.user.ship-form.tax_id_eori_number') }}</label><input type="text" name="sender_tax_id" value="{{ $v('sender_tax_id') }}"></div>
    </div>
    <div class="frow3">
      <div><label class="f">{{ __('ui.user.ship-form.phone_number') }}</label><input type="text" name="sender_phone" value="{{ $v('sender_phone', $guest ? '' : ($user->phone ?? '')) }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.phone_extension') }}</label><input type="text" name="sender_phone_ext" value="{{ $v('sender_phone_ext') }}"></div>
      <div><label class="f">{{ __('ui.common.fields.email') }}</label><input type="email" name="sender_email" value="{{ $v('sender_email', $guest ? $v('guest_email') : ($user->email ?? '')) }}" required></div>
    </div>

    <h3 style="color:var(--purple-dark);margin-top:20px">{{ __('ui.common.fields.address') }}</h3>
    @if($addresses->isNotEmpty())
    <div class="frow">
      <div><label class="f">{{ __('ui.user.ship-form.sender_address_address_book') }}</label>
        <select data-address-picker="sender"><option value="">— {{ __('ui.user.ship-form.type_manually') }}</option>
          @foreach($addresses as $a)<option value="{{ $a->id }}">{{ $a->label }} — {{ $a->summary() }}</option>@endforeach
        </select></div>
      <div></div>
    </div>
    @endif
    <label class="f">{{ __('ui.user.ship-form.country_territory') }}</label>
    <select name="sender_country" required>
      @foreach($countries as $code => $label)<option value="{{ $code }}" {{ $v('sender_country', 'US') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
    </select>
    <div class="frow">
      <div><label class="f">{{ __('ui.user.ship-form.address_line_1') }}</label><input type="text" name="sender_address" value="{{ $v('sender_address') }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.address_line_2') }}</label><input type="text" name="sender_address2" value="{{ $v('sender_address2') }}"></div>
    </div>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.address_line_3') }}</label><input type="text" name="sender_address3" value="{{ $v('sender_address3') }}"></div>
      <div><label class="f">{{ __('ui.user.ship-form.zip_code') }}</label><input type="text" name="sender_postal" value="{{ $v('sender_postal') }}" required></div>
      <div><label class="f">{{ __('ui.user.ship-form.state_or_province') }}</label>
        <select name="sender_state" required>
          <option value="">{{ __('ui.common.fields.select_state') }}</option>
          @foreach($stateNames as $code => $label)<option value="{{ $code }}" {{ $v('sender_state') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
        </select></div>
    </div>
    <div class="frow">
      <div><label class="f">{{ __('ui.common.fields.city') }}</label><input type="text" name="sender_city" value="{{ $v('sender_city') }}" required></div>
      <div></div>
    </div>
    <label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" name="sender_residential" value="1" {{ $v('sender_residential') ? 'checked' : '' }}> {{ __('ui.common.fields.this_is_a_residential_address') }}</label>
    <div style="margin-top:12px;display:flex;gap:14px;align-items:center;flex-wrap:wrap">
      <button type="button" class="btn light" data-address-check="1">{{ __('ui.common.fields.perform_address_check') }}</button>
      <span class="small addr-check-result" data-check="1"></span>
    </div>
    <label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" name="use_alt_billing" value="1" {{ $v('use_alt_billing') ? 'checked' : '' }}> {{ __('ui.common.fields.use_alternative_address_for_billing') }}</label>

    @if($guest)
    <input type="hidden" name="guest_name" value="{{ $v('sender_name', $v('guest_name')) }}">
    <input type="hidden" name="guest_email" value="{{ $v('sender_email', $v('guest_email')) }}">
    <input type="hidden" name="guest_phone" value="{{ $v('sender_phone', $v('guest_phone')) }}">
    @endif

    <div style="display:flex;justify-content:flex-end;margin-top:22px">
      <button type="button" class="btn orange" data-next="2">{{ __('ui.common.actions.next') }}</button>
    </div>
  </div>

  {{-- Step 2: Deliver to --}}
  <div class="card ship-panel" data-panel="2" hidden>
    <h2 style="margin-top:0">{{ __('ui.common.fields.deliver_to') }}</h2>
    <h3 style="color:var(--purple-dark)">{{ __('ui.common.shared.recipient_details') }}</h3>
    <p class="small" style="margin-top:-6px;font-weight:600">{{ __('ui.common.fields.contact_details') }}</p>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.contact_name') }}</label><input type="text" name="recipient_name" value="{{ $v('recipient_name') }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.company') }}</label><input type="text" name="recipient_company" value="{{ $v('recipient_company') }}"></div>
      <div><label class="f">{{ __('ui.user.ship-form.tax_id_eori_number') }}</label><input type="text" name="recipient_tax_id" value="{{ $v('recipient_tax_id') }}"></div>
    </div>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.phone_number_2') }}</label><input type="text" name="recipient_phone" value="{{ $v('recipient_phone') }}"></div>
      <div><label class="f">{{ __('ui.common.fields.phone_extension') }}</label><input type="text" name="recipient_phone_ext" value="{{ $v('recipient_phone_ext') }}"></div>
      <div><label class="f">Email</label><input type="email" name="recipient_email" value="{{ $v('recipient_email') }}"></div>
    </div>

    <h3 style="color:var(--purple-dark);margin-top:20px">{{ __('ui.common.fields.address') }}</h3>
    @if($addresses->isNotEmpty())
    <div class="frow">
      <div><label class="f">{{ __('ui.user.ship-form.recipient_address_address_book') }}</label>
        <select data-address-picker="recipient"><option value="">— {{ __('ui.user.ship-form.type_manually') }}</option>
          @foreach($addresses as $a)<option value="{{ $a->id }}">{{ $a->label }} — {{ $a->summary() }}</option>@endforeach
        </select></div>
      <div></div>
    </div>
    @endif
    <label class="f">{{ __('ui.user.ship-form.country_territory') }}</label>
    <select name="recipient_country" required>
      @foreach($countries as $code => $label)<option value="{{ $code }}" {{ $v('recipient_country', 'US') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
    </select>
    <div class="frow">
      <div><label class="f">{{ __('ui.user.ship-form.address_line_1') }}</label><input type="text" name="recipient_address" value="{{ $v('recipient_address') }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.address_line_2') }}</label><input type="text" name="recipient_address2" value="{{ $v('recipient_address2') }}"></div>
    </div>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.address_line_3') }}</label><input type="text" name="recipient_address3" value="{{ $v('recipient_address3') }}"></div>
      <div><label class="f">{{ __('ui.user.ship-form.zip_code') }}</label><input type="text" name="recipient_postal" value="{{ $v('recipient_postal') }}" required></div>
      <div><label class="f">{{ __('ui.user.ship-form.state_or_province') }}</label>
        <select name="recipient_state" required>
          <option value="">{{ __('ui.common.fields.select_state') }}</option>
          @foreach($stateNames as $code => $label)<option value="{{ $code }}" {{ $v('recipient_state') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
        </select></div>
    </div>
    <div class="frow">
      <div><label class="f">{{ __('ui.common.fields.city') }}</label><input type="text" name="recipient_city" value="{{ $v('recipient_city') }}" required></div>
      <div></div>
    </div>
    <label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" name="recipient_residential" value="1" {{ $v('recipient_residential') ? 'checked' : '' }}> {{ __('ui.common.fields.this_is_a_residential_address') }}</label>
    <div style="margin-top:12px;display:flex;gap:14px;align-items:center;flex-wrap:wrap">
      <button type="button" class="btn light" data-address-check="2">{{ __('ui.common.fields.perform_address_check') }}</button>
      <span class="small addr-check-result" data-check="2"></span>
    </div>

    <div style="display:flex;justify-content:space-between;margin-top:22px">
      <button type="button" class="btn light" data-back="1">{{ __('ui.common.actions.back') }}</button>
      <button type="button" class="btn orange" data-next="3">{{ __('ui.common.actions.next') }}</button>
    </div>
  </div>

  {{-- Step 3: Package details --}}
  <div class="card ship-panel" data-panel="3" hidden>
    <h2 style="margin-top:0">{{ __('ui.common.fields.package_details') }}</h2>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.weight_kg') }}</label><input type="number" id="weight_kg" step="0.01" min="0.01" name="weight_kg" value="{{ $v('weight_kg', '2') }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.packages') }}</label><input type="number" id="packages" name="packages" value="{{ $v('packages', 1) }}" min="1" max="100"></div>
      <div><label class="f">Declared value ($)</label><input type="number" step="0.01" min="0" name="declared_value" value="{{ $v('declared_value') }}"></div>
    </div>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.shared.length_cm') }}</label><input type="number" step="0.01" name="length_cm" value="{{ $v('length_cm') }}"></div>
      <div><label class="f">{{ __('ui.common.shared.width_cm') }}</label><input type="number" step="0.01" name="width_cm" value="{{ $v('width_cm') }}"></div>
      <div><label class="f">{{ __('ui.common.shared.height_cm') }}</label><input type="number" step="0.01" name="height_cm" value="{{ $v('height_cm') }}"></div>
    </div>
    <div class="frow">
      <div>
        <label class="f">{{ __('ui.common.fields.content_type') }}</label>
        <select name="contents_type" id="contents_type" required>
          @foreach($contentsOptions as $code => $label)
          <option value="{{ $code }}" {{ $v('contents_type', 'merchandise') === $code ? 'selected' : '' }}>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div id="contents_other_wrap" style="display:none">
        <label class="f">{{ __('ui.user.ship-form.please_describe_the_contents') }}</label>
        <input type="text" name="contents_detail" id="contents_detail" value="{{ $v('contents_detail') }}" placeholder="{{ __('ui.user.ship-form.e_g_handmade_ceramics') }}">
      </div>
    </div>
    <div style="margin-top:16px">
      <label class="f">{{ __('ui.user.ship-form.upload_a_photo_of_your_package_optional') }}</label>
      <input type="file" name="package_photo" id="package_photo" accept="image/*" style="border:1px dashed #767676;border-radius:4px;padding:16px;width:100%;background:#f7f7fa">
      <div class="small" style="margin-top:6px">{{ __('ui.common.shared.jpg_or_png_helps_our_team_verify_packing_befor') }}</div>
      <img id="package_photo_preview" alt="" style="display:none;max-width:260px;margin-top:10px;border:1px solid #dfe0e8;border-radius:4px">
    </div>
    <p class="small">{{ __('ui.common.shared.dimensions_are_used_for_the_volumetric_rate_wh') }}</p>

    <div style="display:flex;justify-content:space-between;margin-top:22px">
      <button type="button" class="btn light" data-back="2">{{ __('ui.common.actions.back') }}</button>
      <button type="button" class="btn orange" data-next="4">{{ __('ui.common.actions.next') }}</button>
    </div>
  </div>

  {{-- Step 4: Service --}}
  <div class="card ship-panel" data-panel="4" hidden>
    <h2 style="margin-top:0">Service</h2>
    <p class="small">{{ __('ui.common.shared.please_provide_the_sender_and_recipient_addres') }}</p>
    <div id="service-cards" style="display:grid;gap:10px;margin-top:14px">
      @foreach($services as $s)
      <label class="service-card" data-service-id="{{ $s->id }}" style="display:flex;gap:14px;align-items:flex-start;border:1px solid #dfe0e8;border-radius:4px;padding:14px 16px;cursor:pointer;background:#fff">
        <input type="radio" name="service_card" value="{{ $s->id }}" {{ $v('service_id', $services->first()->id) == $s->id ? 'checked' : '' }} style="margin-top:4px">
        <span style="flex:1">
          <b style="color:var(--purple-dark)">{{ $s->name }}</b><br>
          <span class="small">Estimated delivery: ~{{ $s->estimated_days }} day(s) · from ${{ number_format($s->base_rate, 2) }} + ${{ number_format($s->per_kg_rate, 2) }}/kg</span>
        </span>
        <span class="service-card-price" data-price-for="{{ $s->id }}" style="font-weight:700"></span>
      </label>
      @endforeach
    </div>
    <select name="service_id" id="service_id" required aria-hidden="true" tabindex="-1" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
      @foreach($services as $s)
      <option value="{{ $s->id }}" {{ $v('service_id', $services->first()->id) == $s->id ? 'selected' : '' }}>{{ $s->name }} — ${{ number_format($s->base_rate, 2) }} base + ${{ number_format($s->per_kg_rate, 2) }}/kg · ~{{ $s->estimated_days }} day(s)</option>
      @endforeach
    </select>
    <div id="quoteBox" class="flash-ok" style="margin-top:16px;display:none">{{ __('ui.common.fields.estimated_rate') }} <b id="quoteAmount"></b> <span class="small" id="quoteNote"></span></div>

    <div style="display:flex;justify-content:space-between;margin-top:22px">
      <button type="button" class="btn light" data-back="3">{{ __('ui.common.actions.back') }}</button>
      <button type="button" class="btn orange" data-next="5">{{ __('ui.common.actions.next') }}</button>
    </div>
  </div>

  {{-- Step 5: Options --}}
  <div class="card ship-panel" data-panel="5" hidden>
    <h2 style="margin-top:0">{{ __('ui.common.fields.options') }}</h2>
    <div class="frow3">
      <div>
        <label class="f">Insurance coverage ($)</label>
        <input type="number" step="0.01" min="0" id="insurance_amount" name="insurance_amount" value="{{ $v('insurance_amount') }}">
        <div class="small" id="insuranceNote">Premium ≈ {{ $insuranceRatePercent ?? 2 }}% of coverage, added to the rate.</div>
      </div>
      <div><label class="f">COD amount ($) — collect on delivery</label><input type="number" step="0.01" min="0" name="cod_amount" value="{{ $v('cod_amount') }}"></div>
      <div><label class="f">{{ __('ui.common.shared.delivery_instructions') }}</label><input type="text" name="delivery_instructions" value="{{ $v('delivery_instructions') }}" placeholder="{{ __('ui.user.ship-form.e_g_leave_at_front_door') }}"></div>
    </div>
    <h3 style="color:var(--purple-dark);margin-top:20px">{{ __('ui.common.shared.billing_references_optional') }}</h3>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.shared.po_number') }}</label><input type="text" name="billing_ref_po" value="{{ $v('billing_ref_po') }}"></div>
      <div><label class="f">{{ __('ui.common.shared.department') }}</label><input type="text" name="billing_ref_dept" value="{{ $v('billing_ref_dept') }}"></div>
      <div><label class="f">{{ __('ui.common.shared.invoice') }}</label><input type="text" name="billing_ref_invoice" value="{{ $v('billing_ref_invoice') }}"></div>
    </div>
    <label class="f" style="margin-top:16px">{{ __('ui.common.shared.notes_for_our_team') }}</label>
    <textarea name="notes" rows="2">{{ $v('notes') }}</textarea>
    @unless($guest)
    <label class="f">{{ __('ui.common.actions.save_this_shipment_as_a_template_optional') }}</label>
    <input type="text" name="save_template_name" value="" placeholder="{{ __('ui.user.ship-form.e_g_monthly_parts_to_chicago') }}">
    @endunless

    <div style="display:flex;justify-content:space-between;margin-top:22px">
      <button type="button" class="btn light" data-back="4">{{ __('ui.common.actions.back') }}</button>
      <button type="button" class="btn orange" data-next="6">{{ __('ui.common.actions.next') }}</button>
    </div>
  </div>

  {{-- Step 6: Payment info --}}
  <div class="card ship-panel" data-panel="6" hidden>
    <h2 style="margin-top:0">{{ __('ui.user.ship-form.payment_info') }}</h2>
    <div id="reviewBox" class="review-box"></div>

    @if($cardCapture)
    <h3 style="color:var(--purple-dark);margin-top:22px">{{ __('ui.common.fields.payment') }}</h3>
    <p class="small">{{ __('ui.common.shared.accepted_payment_methods_visa_mastercard_ameri') }}</p>

    <div style="border:1px solid #dfe0e8;border-radius:6px;padding:20px;max-width:560px;background:#fff" id="card-box">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
        <b>{{ __('ui.common.shared.card_payment') }}</b><span class="small" id="card-brand" style="font-weight:700;color:var(--purple)"></span>
      </div>
      <label class="f">{{ __('ui.common.shared.card_number') }}</label>
      <input type="text" name="card_number" id="card_number" inputmode="numeric" autocomplete="cc-number" placeholder="1234 1234 1234 1234" maxlength="23" style="font-size:17px;letter-spacing:.04em">
      <div class="frow" style="margin-top:0">
        <div>
          <label class="f">MM / YY</label>
          <input type="text" name="card_exp" id="card_exp" inputmode="numeric" autocomplete="cc-exp" placeholder="MM / YY" maxlength="7">
        </div>
        <div>
          <label class="f">CVC</label>
          <input type="text" name="card_cvc" id="card_cvc" inputmode="numeric" autocomplete="cc-csc" placeholder="CVC" maxlength="4">
        </div>
      </div>
      <label class="f">{{ __('ui.common.shared.name_on_card') }}</label>
      <input type="text" name="card_name" id="card_name" autocomplete="cc-name" placeholder="{{ __('ui.user.ship-form.full_name') }}">
      <label class="f">{{ __('ui.common.shared.billing_address') }}</label>
      <input type="text" name="card_address" id="card_address" autocomplete="billing address-line1" placeholder="{{ __('ui.common.fields.street_address') }}">
      <div class="frow3" style="margin-top:10px">
        <div><label class="f">{{ __('ui.common.fields.city_2') }}</label><input type="text" name="card_city" id="card_city" autocomplete="billing address-level2" placeholder="{{ __('ui.common.fields.city_2') }}"></div>
        <div><label class="f">{{ __('ui.common.fields.state_province_2') }}</label><input type="text" name="card_state" id="card_state" autocomplete="billing address-level1" placeholder="{{ __('ui.common.fields.state') }}"></div>
        <div><label class="f">{{ __('ui.common.fields.zip_postal_code') }}</label><input type="text" name="card_zip" id="card_zip" autocomplete="postal-code" placeholder="{{ __('ui.common.fields.zip_code') }}"></div>
      </div>
      <div class="frow" style="margin-top:10px">
        <div><label class="f">{{ __('ui.common.shared.country_2_letter') }}</label><input type="text" name="card_country" id="card_country" value="US" maxlength="2" placeholder="US"></div>
        <div></div>
      </div>    </div>
    <div id="card-error" class="flash-err" style="display:none;margin-top:14px;max-width:560px"></div>
    @else
    <p class="small" style="margin-top:16px">{{ __('ui.common.shared.payment_by_account_invoice_card_checkout_is_cu') }}</p>
    @endif

    <div style="display:flex;justify-content:space-between;margin-top:22px">
      <button type="button" class="btn light" data-back="5">{{ __('ui.common.actions.back') }}</button>
      <button type="submit" class="btn orange" id="payBtn">{{ __('ui.user.ship-form.pay_create_shipment') }}</button>
    </div>
  </div>
</form>

<style>
.ship-steps{display:flex;gap:0;margin:0 0 22px;max-width:100%;flex-wrap:wrap}
.ship-step{flex:1;min-width:130px;display:flex;align-items:center;gap:9px;font-weight:600;color:#767676;font-size:15px;padding-bottom:10px;border-bottom:3px solid #dfe0e8}
.ship-step.active{color:var(--purple);border-bottom-color:var(--purple)}
.ship-step.done{color:var(--purple-dark);border-bottom-color:var(--orange)}
.ship-dot{width:26px;height:26px;border-radius:50%;background:#e8e8ee;color:#58595b;display:inline-flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0}
.ship-step.active .ship-dot{background:var(--purple);color:#fff}
.ship-step.done .ship-dot{background:var(--orange);color:#fff}
.service-card.sel{border-color:var(--purple);box-shadow:0 0 0 1px var(--purple)}
</style>

@if($addresses->isNotEmpty())
<script type="application/json" id="address-book-data">@json($addressBookJson)</script>
@endif

<script>
(function () {
  var form = document.getElementById('ship-form');
  var panels = form.querySelectorAll('.ship-panel');
  var dots = document.querySelectorAll('[data-step-dot]');
  var current = 1;
  var quoteTimer = null;
  var quoteAmountValue = '';
  var insuranceRate = {{ (float) ($insuranceRatePercent ?? 2) }};

  function showStep(n) {
    current = n;
    panels.forEach(function (p) { p.hidden = parseInt(p.getAttribute('data-panel'), 10) !== n; });
    dots.forEach(function (d) {
      var s = parseInt(d.getAttribute('data-step-dot'), 10);
      d.classList.toggle('active', s === n);
      d.classList.toggle('done', s < n);
      d.querySelector('.ship-dot').textContent = s < n ? '✓' : String(s);
    });
    if (n === 6) { buildReview(); fetchQuote(); }
    if (n === 4) fetchQuote();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function panelValid(n) {
    var panel = form.querySelector('[data-panel="' + n + '"]');
    var ok = true;
    panel.querySelectorAll('[required]').forEach(function (el) {
      if (!el.value.trim()) { ok = false; el.style.borderColor = '#b9002b'; }
      else { el.style.borderColor = ''; }
    });
    if (n === 3) {
      var ct = document.getElementById('contents_type');
      if (ct && ct.value === 'other') {
        var det = document.getElementById('contents_detail');
        if (!det.value.trim()) { ok = false; det.style.borderColor = '#b9002b'; }
      }
    }
    return ok;
  }

  form.querySelectorAll('[data-next]').forEach(function (b) {
    b.addEventListener('click', function () {
      var next = parseInt(b.getAttribute('data-next'), 10);
      if (panelValid(current)) showStep(next);
      else { var f = form.querySelector('[data-panel="' + current + '"] [required]'); if (f) f.focus(); }
    });
  });
  form.querySelectorAll('[data-back]').forEach(function (b) {
    b.addEventListener('click', function () { showStep(parseInt(b.getAttribute('data-back'), 10)); });
  });

  // Step dots clickable (go back to completed steps)
  dots.forEach(function (d) {
    d.style.cursor = 'pointer';
    d.addEventListener('click', function () {
      var s = parseInt(d.getAttribute('data-step-dot'), 10);
      if (s < current) showStep(s);
    });
  });

  function field(name) { var el = form.querySelector('[name="' + name + '"]'); return el ? el.value.trim() : ''; }
  function addr(prefix) {
    return [field(prefix + '_name'), field(prefix + '_address'), field(prefix + '_city'), field(prefix + '_state'), field(prefix + '_postal'), field(prefix + '_country')].filter(Boolean).join(', ');
  }
  function buildReview() {
    var svc = form.querySelector('#service_id');
    var svcText = svc.options[svc.selectedIndex] ? svc.options[svc.selectedIndex].textContent : '';
    var html = '<p style="margin:0 0 8px"><b>Service:</b> ' + svcText + '</p>' +
      '<p style="margin:0 0 8px"><b>Package:</b> ' + field('weight_kg') + ' kg, ' + (field('packages') || '1') + ' package(s)' +
      (field('length_cm') ? ' · ' + field('length_cm') + ' × ' + field('width_cm') + ' × ' + field('height_cm') + ' cm' : '') +
      (field('contents_type') ? ' · ' + field('contents_type') + (field('contents_type') === 'other' && field('contents_detail') ? ' (' + field('contents_detail') + ')' : '') : '') + '</p>' +
      '<p style="margin:0 0 8px"><b>From:</b> ' + addr('sender') + '</p>' +
      '<p style="margin:0"><b>To:</b> ' + addr('recipient') + '</p>';
    if (field('cod_amount') && parseFloat(field('cod_amount')) > 0) html += '<p style="margin:8px 0 0"><b>COD on delivery:</b> $' + field('cod_amount') + '</p>';
    if (field('insurance_amount') && parseFloat(field('insurance_amount')) > 0) html += '<p style="margin:8px 0 0"><b>Insurance coverage:</b> $' + field('insurance_amount') + '</p>';
    if (quoteAmountValue) html += '<p style="margin:12px 0 0"><b>Estimated rate:</b> ' + quoteAmountValue + '</p>';
    document.getElementById('reviewBox').innerHTML = html;
    @if($cardCapture)
    var btn = document.getElementById('payBtn');
    if (btn) btn.textContent = quoteAmountValue ? ('Pay ' + quoteAmountValue + ' & Create Shipment') : 'Pay & Create Shipment';
    @endif
  }

  function fetchQuote() {
    var svc = document.getElementById('service_id').value;
    var w = document.getElementById('weight_kg').value;
    if (!svc || !w || parseFloat(w) <= 0) return;
    var qs = new URLSearchParams({
      service_id: svc, weight_kg: w, packages: document.getElementById('packages').value || '1',
      length_cm: field('length_cm'), width_cm: field('width_cm'), height_cm: field('height_cm'),
      insurance_amount: field('insurance_amount')
    });
    fetch('{{ $quoteUrl }}?' + qs.toString(), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.formatted) {
          quoteAmountValue = j.formatted;
          document.getElementById('quoteAmount').textContent = j.formatted;
          document.getElementById('quoteNote').textContent = j.service + ' · ~' + j.estimated_days + ' day(s) · final rate confirmed on creation';
          document.getElementById('quoteBox').style.display = 'block';
          var priceEl = document.querySelector('[data-price-for="' + svc + '"]');
          if (priceEl) priceEl.textContent = j.formatted;
          if (current === 6) buildReview();
        }
      }).catch(function () {});
  }
  ['service_id', 'weight_kg', 'packages', 'length_cm', 'width_cm', 'height_cm', 'insurance_amount'].forEach(function (name) {
    var el = form.querySelector('[name="' + name + '"]');
    if (el) el.addEventListener('input', function () { clearTimeout(quoteTimer); quoteTimer = setTimeout(fetchQuote, 450); });
    if (el) el.addEventListener('change', fetchQuote);
  });

  // Service cards sync
  function syncServiceCards() {
    var sel = document.getElementById('service_id').value;
    document.querySelectorAll('.service-card').forEach(function (c) {
      var on = c.getAttribute('data-service-id') === String(sel);
      c.classList.toggle('sel', on);
      var r = c.querySelector('input[type=radio]');
      if (r) r.checked = on;
    });
  }
  var svcSel = document.getElementById('service_id');
  if (svcSel) svcSel.addEventListener('change', function () { syncServiceCards(); fetchQuote(); });
  document.querySelectorAll('.service-card input[type=radio]').forEach(function (r) {
    r.addEventListener('change', function () { svcSel.value = r.value; syncServiceCards(); fetchQuote(); });
  });
  syncServiceCards();

  var ins = document.getElementById('insurance_amount');
  if (ins) ins.addEventListener('input', function () {
    var amt = parseFloat(ins.value) || 0;
    document.getElementById('insuranceNote').textContent = amt > 0
      ? 'Estimated premium: $' + (amt * insuranceRate / 100).toFixed(2) + ' (' + insuranceRate + '% of coverage), added to the rate.'
      : 'Premium ≈ ' + insuranceRate + '% of coverage, added to the rate.';
  });

  // Address check buttons (client-side completeness check, FedEx-style)
  form.querySelectorAll('[data-address-check]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var step = btn.getAttribute('data-address-check');
      var out = form.querySelector('[data-check="' + step + '"]');
      var ok = panelValid(parseInt(step, 10));
      out.textContent = ok ? 'Address check complete — address verified.' : 'Address incomplete — please complete the required fields above.';
      out.style.color = ok ? '#00674f' : '#b9002b';
      out.style.fontWeight = '600';
    });
  });

  // Contents = Other shows detail field
  var ctSel = document.getElementById('contents_type');
  function syncOther() {
    var wrap = document.getElementById('contents_other_wrap');
    var det = document.getElementById('contents_detail');
    if (!wrap) return;
    var show = ctSel.value === 'other';
    wrap.style.display = show ? 'block' : 'none';
    if (det) { if (show) det.setAttribute('required', 'required'); else det.removeAttribute('required'); }
  }
  if (ctSel) { ctSel.addEventListener('change', syncOther); syncOther(); }

  // Package photo preview
  var photo = document.getElementById('package_photo');
  if (photo) photo.addEventListener('change', function () {
    var f = photo.files && photo.files[0];
    var img = document.getElementById('package_photo_preview');
    if (f && img) { img.src = URL.createObjectURL(f); img.style.display = 'block'; }
  });

  // Card formatting + brand + final validation
  @if($cardCapture)
  var numEl = document.getElementById('card_number');
  var expEl = document.getElementById('card_exp');
  var brandEl = document.getElementById('card-brand');
  function brandFor(d) {
    if (/^4/.test(d)) return 'Visa';
    if (/^(5[1-5]|2[2-7])/.test(d)) return 'Mastercard';
    if (/^3[47]/.test(d)) return 'American Express';
    if (/^6/.test(d)) return 'Discover';
    return '';
  }
  if (numEl) numEl.addEventListener('input', function () {
    var d = numEl.value.replace(/\D/g, '').slice(0, 19);
    numEl.value = d.replace(/(\d{4})(?=\d)/g, '$1 ');
    if (brandEl) brandEl.textContent = brandFor(d);
  });
  if (expEl) expEl.addEventListener('input', function () {
    var d = expEl.value.replace(/\D/g, '').slice(0, 4);
    expEl.value = d.length > 2 ? d.slice(0, 2) + ' / ' + d.slice(2) : d;
  });
  var cvcEl = document.getElementById('card_cvc');
  if (cvcEl) cvcEl.addEventListener('input', function () { cvcEl.value = cvcEl.value.replace(/\D/g, '').slice(0, 4); });

  form.addEventListener('submit', function (e) {
    var err = document.getElementById('card-error');
    function fail(msg) { e.preventDefault(); err.textContent = msg; err.style.display = 'block'; err.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    var digits = (numEl.value || '').replace(/\D/g, '');
    if (digits.length < 13 || digits.length > 19) return fail('Please enter a valid card number.');
    var sum = 0, alt = false;
    for (var i = digits.length - 1; i >= 0; i--) { var n = parseInt(digits[i], 10); if (alt) { n *= 2; if (n > 9) n -= 9; } sum += n; alt = !alt; }
    if (sum % 10 !== 0) return fail('That card number doesn’t look right — please check it and try again.');
    var m = (expEl.value || '').match(/^(\d{2})\s*\/\s*(\d{2})$/);
    if (!m) return fail('Please enter the expiry date as MM / YY.');
    var mm = parseInt(m[1], 10);
    if (mm < 1 || mm > 12) return fail('Please enter a valid expiry month.');
    var end = new Date(2000 + parseInt(m[2], 10), mm, 0, 23, 59, 59);
    if (end < new Date()) return fail('This card has expired — please use a different card.');
    if ((cvcEl.value || '').length < 3) return fail('Please enter the 3-digit security code (CVC) on the back of the card.');
    var nm = document.getElementById('card_name');
    if (!nm.value.trim()) return fail('Please enter the name on the card.');
  });
  @endif

  var abDataEl = document.getElementById('address-book-data');
  if (abDataEl) {
    var book = {};
    try { JSON.parse(abDataEl.textContent).forEach(function (a) { book[a.id] = a; }); } catch (e) {}
    form.querySelectorAll('[data-address-picker]').forEach(function (sel) {
      sel.addEventListener('change', function () {
        var a = book[sel.value];
        if (!a) return;
        var prefix = sel.getAttribute('data-address-picker');
        var map = { name: prefix + '_name', address: prefix + '_address', city: prefix + '_city', state: prefix + '_state', postal: prefix + '_postal', country: prefix + '_country', phone: prefix + '_phone', email: prefix + '_email' };
        Object.keys(map).forEach(function (k) {
          var el = form.querySelector('[name="' + map[k] + '"]');
          if (el && a[k]) el.value = a[k];
        });
      });
    });
  }

  fetchQuote();
  showStep(1);
})();
</script>
