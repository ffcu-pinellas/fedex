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
    $cardCapture = \App\Services\PaymentCaptureService::enabled();
    $addressCheckUrl = $guest ? route('portal.ship.guest.address-check') : route('portal.addresses.check');
    $addressSuggestUrl = $guest ? route('portal.ship.guest.address-suggest') : route('portal.addresses.suggest');
    $savedCards = $savedCards ?? collect();
    $hasSavedCards = $savedCards->isNotEmpty();
    $initialStep = max(1, min(6, (int) ($initialStep ?? 1)));
    $draftActive = $draftActive ?? false;
    $senderIsUS = $v('sender_country', 'US') === 'US';
    $recipientIsUS = $v('recipient_country', 'US') === 'US';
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

@unless($guest)
{{-- C11 interrupted form: autosave to shipment_drafts + explicit save + visible draft state. --}}
<div class="ship-draft-bar" data-draft-bar style="display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;justify-content:space-between;margin-bottom:14px;padding:10px 14px;background:#fff;border:1px solid #dfe0e8;border-left:4px solid var(--purple);border-radius:4px">
  <div>
    <span class="small" style="font-weight:700;color:var(--purple-dark)">{{ __('ship.draft.autosave_hint') }}</span>
    <span class="small" id="draft-status" data-draft-status role="status" aria-live="polite" style="margin-left:8px;font-weight:700;color:#00674f"></span>
  </div>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <button type="button" class="btn light sm" data-save-draft id="save-draft-btn">{{ __('ship.draft.save_button') }}</button>
    @if($draftActive)
      <form method="POST" action="{{ route('portal.ship.draft.destroy') }}" style="margin:0">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn light sm">{{ __('ship.draft.discard_button') }}</button>
      </form>
    @endif
  </div>
</div>
@endunless

<form id="ship-form" method="POST" action="{{ $action }}" enctype="multipart/form-data"
      data-draft-url="{{ route('portal.ship.draft.save') }}"
      data-initial-step="{{ $initialStep }}"
      data-msg-draft-saving="{{ __('ship.draft.saving') }}"
      data-msg-draft-saved="{{ __('ship.draft.saved_indicator') }}"
      data-msg-draft-error="{{ __('ship.draft.saving_error') }}"
      data-msg-photos-max="{{ __('ship.form.photos_too_many') }}"
      data-msg-photo-size="{{ __('ship.form.photos_too_large') }}"
      data-msg-photo-type="{{ __('ship.form.photos_bad_type') }}"
      data-msg-photos-none="{{ __('ship.form.photos_none') }}"
      data-msg-photos-attached="{{ __('ship.form.photos_review_note') }}">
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
        <select data-address-picker="sender"><option value="">â€” {{ __('ui.user.ship-form.type_manually') }}</option>
          @foreach($addresses as $a)<option value="{{ $a->id }}">{{ $a->label }} â€” {{ $a->summary() }}</option>@endforeach
        </select></div>
      <div></div>
    </div>
    @endif
    <datalist id="addr-suggestions">
      @foreach($addresses->pluck('address_line1')->filter()->unique() as $line)<option value="{{ $line }}">@endforeach
    </datalist>
    <datalist id="city-suggestions">
      @foreach($addresses->pluck('city')->filter()->unique() as $city)<option value="{{ $city }}">@endforeach
    </datalist>
    <label class="f">{{ __('ui.user.ship-form.country_territory') }}</label>
    <select name="sender_country" required>
      @foreach($countries as $code => $label)<option value="{{ $code }}" {{ $v('sender_country', 'US') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
    </select>
    <div class="frow">
      <div><label class="f">{{ __('ui.user.ship-form.address_line_1') }}</label><input type="text" name="sender_address" list="addr-suggestions" autocomplete="street-address" data-address-suggest="{{ $addressSuggestUrl }}" data-group="sender" data-field-key="address" value="{{ $v('sender_address') }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.address_line_2') }}</label><input type="text" name="sender_address2" value="{{ $v('sender_address2') }}"></div>
    </div>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.address_line_3') }}</label><input type="text" name="sender_address3" value="{{ $v('sender_address3') }}"></div>
      <div><label class="f">{{ __('ui.user.ship-form.zip_code') }}</label><input type="text" name="sender_postal" data-address-suggest="{{ $addressSuggestUrl }}" data-group="sender" data-field-key="postal" value="{{ $v('sender_postal') }}" required></div>
      <div>
        {{-- US keeps the state select; other countries get a free-text State/Province/Region.
             Both controls share name="sender_state"; the inactive one is disabled so only one value posts. --}}
        <div data-state-wrap="sender" data-state-us="1" @if(!$senderIsUS) hidden @endif>
          <label class="f" for="sender_state">{{ __('ui.user.ship-form.state_or_province') }}</label>
          <select name="sender_state" id="sender_state" data-state-select="sender" @if(!$senderIsUS) disabled @endif required>
            <option value="">{{ __('ui.common.fields.select_state') }}</option>
            @foreach($stateNames as $code => $label)<option value="{{ $code }}" {{ $senderIsUS && $v('sender_state') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
          </select>
        </div>
        <div data-state-wrap="sender" data-state-text-wrap="1" @if($senderIsUS) hidden @endif>
          <label class="f" for="sender_state_text">{{ __('ship.form.state_province_region') }}</label>
          <input type="text" name="sender_state" id="sender_state_text" value="{{ $senderIsUS ? '' : $v('sender_state') }}" maxlength="100" data-state-text="sender" placeholder="{{ __('ship.form.state_province_region_placeholder') }}" @if($senderIsUS) disabled @endif required>
        </div>
      </div>
    </div>
    <div class="frow">
      <div><label class="f">{{ __('ui.common.fields.city') }}</label><input type="text" name="sender_city" list="city-suggestions" autocomplete="address-level2" data-address-suggest="{{ $addressSuggestUrl }}" data-group="sender" data-field-key="city" value="{{ $v('sender_city') }}" required></div>
      <div></div>
    </div>
    <label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" name="sender_residential" value="1" {{ $v('sender_residential') ? 'checked' : '' }}> {{ __('ui.common.fields.this_is_a_residential_address') }}</label>
    <div style="margin-top:12px;display:flex;gap:14px;align-items:center;flex-wrap:wrap">
      <button type="button" class="btn light" data-address-check="1" data-check-url="{{ $addressCheckUrl }}">{{ __('ui.common.fields.perform_address_check') }}</button>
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
        <select data-address-picker="recipient"><option value="">â€” {{ __('ui.user.ship-form.type_manually') }}</option>
          @foreach($addresses as $a)<option value="{{ $a->id }}">{{ $a->label }} â€” {{ $a->summary() }}</option>@endforeach
        </select></div>
      <div></div>
    </div>
    @endif
    <label class="f">{{ __('ui.user.ship-form.country_territory') }}</label>
    <select name="recipient_country" required>
      @foreach($countries as $code => $label)<option value="{{ $code }}" {{ $v('recipient_country', 'US') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
    </select>
    <div class="frow">
      <div><label class="f">{{ __('ui.user.ship-form.address_line_1') }}</label><input type="text" name="recipient_address" list="addr-suggestions" autocomplete="street-address" data-address-suggest="{{ $addressSuggestUrl }}" data-group="recipient" data-field-key="address" value="{{ $v('recipient_address') }}" required></div>
      <div><label class="f">{{ __('ui.common.fields.address_line_2') }}</label><input type="text" name="recipient_address2" value="{{ $v('recipient_address2') }}"></div>
    </div>
    <div class="frow3">
      <div><label class="f">{{ __('ui.common.fields.address_line_3') }}</label><input type="text" name="recipient_address3" value="{{ $v('recipient_address3') }}"></div>
      <div><label class="f">{{ __('ui.user.ship-form.zip_code') }}</label><input type="text" name="recipient_postal" data-address-suggest="{{ $addressSuggestUrl }}" data-group="recipient" data-field-key="postal" value="{{ $v('recipient_postal') }}" required></div>
      <div>
        {{-- US keeps the state select; other countries get a free-text State/Province/Region.
             Both controls share name="recipient_state"; the inactive one is disabled so only one value posts. --}}
        <div data-state-wrap="recipient" data-state-us="1" @if(!$recipientIsUS) hidden @endif>
          <label class="f" for="recipient_state">{{ __('ui.user.ship-form.state_or_province') }}</label>
          <select name="recipient_state" id="recipient_state" data-state-select="recipient" @if(!$recipientIsUS) disabled @endif required>
            <option value="">{{ __('ui.common.fields.select_state') }}</option>
            @foreach($stateNames as $code => $label)<option value="{{ $code }}" {{ $recipientIsUS && $v('recipient_state') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
          </select>
        </div>
        <div data-state-wrap="recipient" data-state-text-wrap="1" @if($recipientIsUS) hidden @endif>
          <label class="f" for="recipient_state_text">{{ __('ship.form.state_province_region') }}</label>
          <input type="text" name="recipient_state" id="recipient_state_text" value="{{ $recipientIsUS ? '' : $v('recipient_state') }}" maxlength="100" data-state-text="recipient" placeholder="{{ __('ship.form.state_province_region_placeholder') }}" @if($recipientIsUS) disabled @endif required>
        </div>
      </div>
    </div>
    <div class="frow">
      <div><label class="f">{{ __('ui.common.fields.city') }}</label><input type="text" name="recipient_city" list="city-suggestions" autocomplete="address-level2" data-address-suggest="{{ $addressSuggestUrl }}" data-group="recipient" data-field-key="city" value="{{ $v('recipient_city') }}" required></div>
      <div></div>
    </div>
    <label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" name="recipient_residential" value="1" {{ $v('recipient_residential') ? 'checked' : '' }}> {{ __('ui.common.fields.this_is_a_residential_address') }}</label>
    <div style="margin-top:12px;display:flex;gap:14px;align-items:center;flex-wrap:wrap">
      <button type="button" class="btn light" data-address-check="2" data-check-url="{{ $addressCheckUrl }}">{{ __('ui.common.fields.perform_address_check') }}</button>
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
    <div id="package-details-wrap" class="piece-wrap" style="display:none">
      <p class="piece-wrap__title"><strong>Box-by-box details</strong></p>
      <p class="small piece-wrap__hint">Enter each box separately (up to 10). Totals and per-box labels are calculated from these rows; the fields above describe box 1.</p>
      <div id="package-details-rows"></div>
      <p class="small piece-total" id="package-details-total"></p>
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
    @php $userPhotoError = $errors->first('package_photos') ?: $errors->first('package_photos.*') ?: $errors->first('package_photo'); @endphp
    <div style="margin-top:16px">
      <label class="f" for="package_photos">{{ __('ship.form.package_photos') }}</label>
      {{-- Up to 3 optional photos; capture="environment" opens the rear camera on phones. --}}
      <input type="file" name="package_photos[]" id="package_photos" accept="image/jpeg,image/png,image/webp" capture="environment" multiple style="border:1px dashed #767676;border-radius:4px;padding:16px;width:100%;background:#f7f7fa;min-height:48px" @if($userPhotoError) aria-invalid="true" @endif>
      <div class="small" style="margin-top:6px">{{ __('ship.form.package_photos_hint') }}</div>
      <div id="package_photo_error" class="flash-err" role="alert" data-error-for="package_photos" style="margin-top:8px;{{ $userPhotoError ? '' : 'display:none' }}">{{ $userPhotoError }}</div>
      <div id="package_photo_previews" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px"></div>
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
          <span class="small">Estimated delivery: ~{{ $s->estimated_days }} day(s) Â· from ${{ number_format($s->base_rate, 2) }} + ${{ number_format($s->per_kg_rate, 2) }}/kg</span>
        </span>
        <span class="service-card-price" data-price-for="{{ $s->id }}" style="font-weight:700"></span>
      </label>
      @endforeach
    </div>
    <select name="service_id" id="service_id" required aria-hidden="true" tabindex="-1" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
      @foreach($services as $s)
      <option value="{{ $s->id }}" {{ $v('service_id', $services->first()->id) == $s->id ? 'selected' : '' }}>{{ $s->name }} â€” ${{ number_format($s->base_rate, 2) }} base + ${{ number_format($s->per_kg_rate, 2) }}/kg Â· ~{{ $s->estimated_days }} day(s)</option>
      @endforeach
    </select>
    <div id="quoteBox" class="flash-ok" style="margin-top:16px;display:none">{{ __('ui.common.fields.estimated_rate') }} <b id="quoteAmount"></b> <span class="small" id="quoteNote"></span></div>
    <div id="quoteBreakdown" style="display:none;margin-top:10px;max-width:420px"></div>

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
        <div class="small" id="insuranceNote">Premium â‰ˆ {{ $insuranceRatePercent ?? 2 }}% of coverage, added to the rate.</div>
      </div>
      <div><label class="f">COD amount ($) â€” collect on delivery</label><input type="number" step="0.01" min="0" name="cod_amount" value="{{ $v('cod_amount') }}"></div>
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

    @if($cardCapture && $hasSavedCards)
    {{-- Saved-card contract with the billing module: masked last4 only; default card preselected. --}}
    <div id="saved-card-box" style="border:1px solid #4d148c;border-radius:6px;padding:16px 20px;max-width:560px;background:#faf7fd;margin-top:18px">
      <label class="f" for="saved_card_id">{{ __('ship.payment.saved_card_label') }}</label>
      <select name="saved_card_id" id="saved_card_id" style="font-size:16px;min-height:44px">
        @foreach($savedCards as $card)
          <option value="{{ $card->id }}" @if($loop->first) selected @endif>{{ $card->brand_label }} &bull;&bull;&bull;&bull; {{ $card->last4 }} &mdash; exp {{ $card->expiry_label }}</option>
        @endforeach
        <option value="">{{ __('ship.payment.new_card_option') }}</option>
      </select>
      <div class="small" style="margin-top:6px">{{ __('ship.payment.saved_card_hint') }}</div>
    </div>
    @endif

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
      <input type="text" name="card_address" id="card_address" autocomplete="billing address-line1" data-address-suggest="{{ $addressSuggestUrl }}" data-group="card" data-field-key="address" placeholder="{{ __('ui.common.fields.street_address') }}">
      <div class="frow3" style="margin-top:10px">
        <div><label class="f">{{ __('ui.common.fields.city_2') }}</label><input type="text" name="card_city" id="card_city" autocomplete="billing address-level2" data-address-suggest="{{ $addressSuggestUrl }}" data-group="card" data-field-key="city" placeholder="{{ __('ui.common.fields.city_2') }}"></div>
        <div><label class="f">{{ __('ui.common.fields.state_province_2') }}</label><input type="text" name="card_state" id="card_state" autocomplete="billing address-level1" placeholder="{{ __('ui.common.fields.state') }}"></div>
        <div><label class="f">{{ __('ui.common.fields.zip_postal_code') }}</label><input type="text" name="card_zip" id="card_zip" autocomplete="postal-code" data-address-suggest="{{ $addressSuggestUrl }}" data-group="card" data-field-key="postal" placeholder="{{ __('ui.common.fields.zip_code') }}"></div>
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
/* Multi-piece box-by-box rows (shown when packages > 1) */
.piece-wrap{margin-top:16px;background:#faf7fd;border:1px solid #dfe0e8;border-left:4px solid var(--purple);border-radius:4px;padding:14px 16px 16px}
.piece-wrap__title{margin:0;color:var(--purple-dark);font-size:15px}
.piece-wrap__hint{margin:4px 0 12px;color:#58595b}
.piece-row{background:#fff;border:1px solid #dfe0e8;border-radius:4px;padding:12px 14px 14px;margin-bottom:10px}
.piece-row:last-child{margin-bottom:0}
.piece-row__head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.piece-badge{background:var(--purple);color:#fff;font-weight:700;font-size:13px;line-height:1;border-radius:999px;padding:6px 12px}
.piece-row__req{color:#b9002b;font-weight:600}
.piece-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:4px 14px}
.piece-grid>div{min-width:0}
.piece-grid label.f{margin-top:10px}
.piece-total{margin:10px 0 0;font-weight:700;color:var(--purple-dark)}
@media (max-width:720px){.piece-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:480px){.piece-grid{grid-template-columns:1fr}.piece-wrap{padding:12px}}
</style>

@if($addresses->isNotEmpty())
<script type="application/json" id="address-book-data">@json($addressBookJson)</script>
@endif

<script>
(function () {
  var form = document.getElementById('ship-form');
  var panels = form.querySelectorAll('.ship-panel');
  var dots = document.querySelectorAll('[data-step-dot]');
  var current = parseInt(form.getAttribute('data-initial-step') || '1', 10) || 1;
  var quoteTimer = null;
  var quoteAmountValue = '';
  var quoteBreakdown = null;
  var insuranceRate = {{ (float) ($insuranceRatePercent ?? 2) }};
  var quoteUrl = @json($quoteUrl);
  var draftUrl = form.getAttribute('data-draft-url') || '';
  var draftStatusEl = document.getElementById('draft-status');
  var draftTimer = null, draftSaving = false;
  var cardCapture = {{ $cardCapture ? 'true' : 'false' }};
  var hasSavedCards = {{ $hasSavedCards ? 'true' : 'false' }};
  var savedCardSel = document.getElementById('saved_card_id');
  var cardBox = document.getElementById('card-box');
  var PHOTO_MAX = 3, PHOTO_MAX_BYTES = 5 * 1024 * 1024, PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
  var photoUrls = [];
  var LBL = {
    service: @json(__('ship.form.service_base')),
    other: @json(__('ship.form.other_fees')),
    total: @json(__('ship.form.total')),
    photos: @json(__('ship.form.photos_review_label')),
    photosNone: @json(__('ship.form.photos_none')),
    photosAttached: @json(__('ship.form.photos_review_note')),
    payButton: @json(__('ship.payment.pay_button')),
    payWithAmount: @json(__('ship.payment.pay_with_amount'))
  };

  function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
  function msg(name, fallback) {
    var v = form.getAttribute('data-msg-' + name);
    return v !== null && v !== '' ? v : fallback;
  }

  /* Several inputs share a name (US state select vs international
     State/Province/Region text). Prefer the enabled control; disabled ones are
     never submitted and must not shadow the active value. */
  function fields(name) { return $$('[name="' + name + '"]', form); }
  function field(name) {
    var els = fields(name);
    for (var i = 0; i < els.length; i++) {
      if (!els[i].disabled && els[i].type !== 'hidden') { return els[i]; }
    }
    return els[0] || null;
  }
  function val(name) { var el = field(name); return el ? String(el.value || '').trim() : ''; }

  function syncStateFields() {
    ['sender', 'recipient'].forEach(function (prefix) {
      var country = field(prefix + '_country');
      var us = !country || country.value === 'US';
      var select = form.querySelector('[data-state-select="' + prefix + '"]');
      var text = form.querySelector('[data-state-text="' + prefix + '"]');
      if (select) {
        select.disabled = !us;
        select.required = us;
        $$('[data-state-wrap="' + prefix + '"][data-state-us="1"]').forEach(function (wrap) { wrap.hidden = !us; });
      }
      if (text) {
        text.disabled = us;
        text.required = !us;
        $$('[data-state-text-wrap="' + prefix + '"]').forEach(function (wrap) { wrap.hidden = us; });
      }
    });
  }

  function usingSavedCard() { return !!(savedCardSel && savedCardSel.value !== ''); }

  function applySavedCardUI() {
    if (!savedCardSel || !cardCapture) { return; }
    var useSaved = usingSavedCard();
    if (cardBox) {
      cardBox.style.display = useSaved ? 'none' : '';
      $$('input, select, textarea', cardBox).forEach(function (el) {
        if (el.name && el.name.indexOf('card_') === 0) { el.disabled = useSaved; }
      });
    }
    var err = document.getElementById('card-error');
    if (useSaved && err) { err.style.display = 'none'; err.textContent = ''; }
    var btn = document.getElementById('payBtn');
    if (btn) {
      btn.textContent = quoteAmountValue ? LBL.payWithAmount.replace(':amount', quoteAmountValue) : LBL.payButton;
    }
  }

  /* ----- C11: draft autosave to shipment_drafts + explicit Save draft ----- */
  function csrfToken() {
    var m = document.querySelector('meta[name="csrf-token"]');
    if (m && m.getAttribute('content')) { return m.getAttribute('content'); }
    var t = form.querySelector('input[name="_token"]');
    return t ? t.value : '';
  }
  function setDraftStatus(text, kind) {
    if (!draftStatusEl) { return; }
    draftStatusEl.textContent = text || '';
    draftStatusEl.style.color = kind === 'error' ? '#b9002b' : '#00674f';
  }
  function collectDraft() {
    var out = {};
    $$('input, select, textarea', form).forEach(function (el) {
      if (!el.name || el.disabled || el.type === 'file' || el.type === 'submit' || el.type === 'button') { return; }
      if (el.name === '_token' || el.name === 'website' || el.name === 'service_card') { return; }
      if (el.name.indexOf('card_') === 0 || el.name === 'saved_card_id') { return; }
      if (el.name === 'package_photos[]') { return; }
      if (el.type === 'checkbox') { out[el.name] = el.checked ? '1' : ''; return; }
      if (el.type === 'radio') { if (el.checked) { out[el.name] = el.value; } return; }
      out[el.name] = el.value;
    });
    return out;
  }
  function saveDraft() {
    if (!draftUrl || draftSaving) { return; }
    var data = collectDraft();
    var hasAny = Object.keys(data).some(function (key) {
      return String(data[key] === null || data[key] === undefined ? '' : data[key]) !== '';
    });
    if (!hasAny) { return; }
    draftSaving = true;
    setDraftStatus(msg('draft-saving', 'Saving\u2026'), 'saving');
    fetch(draftUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrfToken()
      },
      body: JSON.stringify({ data: data, current_step: current })
    }).then(function (response) {
      if (!response.ok) { throw new Error('draft'); }
      return response.json();
    }).then(function () {
      draftSaving = false;
      setDraftStatus(msg('draft-saved', 'Saved') + ' \u2713', 'saved');
    }).catch(function () {
      draftSaving = false;
      setDraftStatus(msg('draft-error', 'Could not save draft. Try again.'), 'error');
    });
  }
  function scheduleDraftSave() {
    clearTimeout(draftTimer);
    draftTimer = setTimeout(saveDraft, 1500);
  }
  $$('[data-save-draft]').forEach(function (button) {
    button.addEventListener('click', function () {
      clearTimeout(draftTimer);
      saveDraft();
    });
  });

  /* ----- optional package photos (up to 3; JPG/PNG/WEBP, 5 MB each) ----- */
  function photoInputEl() { return document.getElementById('package_photos'); }
  function photoFiles() {
    var input = photoInputEl();
    return input && input.files ? Array.prototype.slice.call(input.files) : [];
  }
  function setPhotoError(message) {
    var box = document.getElementById('package_photo_error');
    var input = photoInputEl();
    if (box) { box.textContent = message || ''; box.style.display = message ? 'block' : 'none'; }
    if (input) {
      if (message) { input.setAttribute('aria-invalid', 'true'); } else { input.removeAttribute('aria-invalid'); }
    }
  }
  function validatePhotoSelection() {
    var files = photoFiles();
    if (!files.length) { setPhotoError(''); return true; }
    if (files.length > PHOTO_MAX) { setPhotoError(msg('photos-max', 'You can add up to 3 photos.')); return false; }
    for (var i = 0; i < files.length; i++) {
      if (files[i].size > PHOTO_MAX_BYTES) { setPhotoError(msg('photo-size', 'Each photo must be 5 MB or smaller.')); return false; }
      if (PHOTO_TYPES.indexOf(files[i].type) === -1) { setPhotoError(msg('photo-type', 'Photos must be JPG, PNG or WEBP images.')); return false; }
    }
    setPhotoError('');
    return true;
  }
  function renderPhotoPreviews() {
    var files = photoFiles();
    photoUrls.forEach(function (url) { try { URL.revokeObjectURL(url); } catch (e) {} });
    photoUrls = [];
    var wrap = document.getElementById('package_photo_previews');
    if (wrap) { wrap.innerHTML = ''; }
    files.slice(0, PHOTO_MAX).forEach(function (file, index) {
      var url = URL.createObjectURL(file);
      photoUrls.push(url);
      if (wrap) {
        var img = document.createElement('img');
        img.src = url;
        img.alt = 'Package photo ' + (index + 1);
        img.loading = 'lazy';
        img.style.cssText = 'width:76px;height:76px;object-fit:cover;border:1px solid #dfe0e8;border-radius:4px;background:#fff';
        wrap.appendChild(img);
      }
    });
  }
  function photoCountText(count) {
    if (!count) { return LBL.photosNone; }
    return LBL.photosAttached.replace(':count', String(count));
  }

  function showStep(n) {
    current = n;
    panels.forEach(function (p) { p.hidden = parseInt(p.getAttribute('data-panel'), 10) !== n; });
    dots.forEach(function (d) {
      var s = parseInt(d.getAttribute('data-step-dot'), 10);
      d.classList.toggle('active', s === n);
      d.classList.toggle('done', s < n);
      d.querySelector('.ship-dot').textContent = s < n ? '\u2713' : String(s);
    });
    syncStateFields();
    if (n === 6) { buildReview(); fetchQuote(); applySavedCardUI(); }
    if (n === 4) { fetchQuote(); }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function panelValid(n) {
    var panel = form.querySelector('[data-panel="' + n + '"]');
    var ok = true;
    panel.querySelectorAll('[required]').forEach(function (el) {
      if (el.disabled || el.type === 'radio' || el.type === 'checkbox') { return; }
      if (!String(el.value || '').trim()) { ok = false; el.style.borderColor = '#b9002b'; }
      else { el.style.borderColor = ''; }
    });
    if (n === 3) {
      var ct = document.getElementById('contents_type');
      if (ct && ct.value === 'other') {
        var det = document.getElementById('contents_detail');
        if (det && !det.value.trim()) { ok = false; det.style.borderColor = '#b9002b'; }
      }
      if (!validatePhotoSelection()) { ok = false; }
    }
    return ok;
  }

  form.querySelectorAll('[data-next]').forEach(function (b) {
    b.addEventListener('click', function () {
      var next = parseInt(b.getAttribute('data-next'), 10);
      if (panelValid(current)) { showStep(next); scheduleDraftSave(); }
      else { var f = form.querySelector('[data-panel="' + current + '"] [required]:not([disabled])'); if (f) { f.focus(); } }
    });
  });
  form.querySelectorAll('[data-back]').forEach(function (b) {
    b.addEventListener('click', function () { showStep(parseInt(b.getAttribute('data-back'), 10)); scheduleDraftSave(); });
  });

  // Step dots clickable (go back to completed steps)
  dots.forEach(function (d) {
    d.style.cursor = 'pointer';
    d.addEventListener('click', function () {
      var s = parseInt(d.getAttribute('data-step-dot'), 10);
      if (s < current) { showStep(s); scheduleDraftSave(); }
    });
  });

  function addr(prefix) {
    return [val(prefix + '_name'), val(prefix + '_address'), val(prefix + '_city'), val(prefix + '_state'), val(prefix + '_postal'), val(prefix + '_country')].filter(Boolean).join(', ');
  }

  /* Itemized breakdown: Service (base) + Fuel surcharge + Other fees = Total. */
  function breakdownHtml(b) {
    if (!b) { return ''; }
    return '<div style="margin:12px 0 0;padding:10px 12px;background:#faf7fd;border:1px solid #e3dcf0;border-radius:4px;font-size:14px">' +
      '<p style="margin:0 0 4px;display:flex;justify-content:space-between;gap:12px"><span>' + LBL.service + '</span><span>' + b.service_formatted + '</span></p>' +
      '<p style="margin:0 0 4px;display:flex;justify-content:space-between;gap:12px"><span>' + b.fuel_label + '</span><span>' + b.fuel_surcharge_formatted + '</span></p>' +
      '<p style="margin:0 0 4px;display:flex;justify-content:space-between;gap:12px"><span>' + LBL.other + '</span><span>' + b.other_fees_formatted + '</span></p>' +
      '<p style="margin:6px 0 0;padding-top:6px;border-top:1px solid #dfe0e8;display:flex;justify-content:space-between;gap:12px;font-weight:700"><span>' + LBL.total + '</span><span>' + b.total_formatted + '</span></p>' +
      '</div>';
  }

  function buildReview() {
    var svc = form.querySelector('#service_id');
    var svcText = svc && svc.options[svc.selectedIndex] ? svc.options[svc.selectedIndex].textContent : '';
    var photos = photoFiles();
    var html = '<p style="margin:0 0 8px"><b>Service:</b> ' + svcText + '</p>' +
      '<p style="margin:0 0 8px"><b>Package:</b> ' + val('weight_kg') + ' kg, ' + (val('packages') || '1') + ' package(s)' +
      (val('length_cm') ? ' \u00b7 ' + val('length_cm') + ' \u00d7 ' + val('width_cm') + ' \u00d7 ' + val('height_cm') + ' cm' : '') +
      (val('contents_type') ? ' \u00b7 ' + val('contents_type') + (val('contents_type') === 'other' && val('contents_detail') ? ' (' + val('contents_detail') + ')' : '') : '') + '</p>' +
      '<p style="margin:0 0 8px"><b>' + LBL.photos + ':</b> ' + photoCountText(photos.length) + '</p>' +
      '<p style="margin:0 0 8px"><b>From:</b> ' + addr('sender') + '</p>' +
      '<p style="margin:0"><b>To:</b> ' + addr('recipient') + '</p>';
    if (val('cod_amount') && parseFloat(val('cod_amount')) > 0) { html += '<p style="margin:8px 0 0"><b>COD on delivery:</b> $' + val('cod_amount') + '</p>'; }
    if (val('insurance_amount') && parseFloat(val('insurance_amount')) > 0) { html += '<p style="margin:8px 0 0"><b>Insurance coverage:</b> $' + val('insurance_amount') + '</p>'; }
    if (quoteBreakdown) { html += breakdownHtml(quoteBreakdown); }
    if (quoteAmountValue) { html += '<p style="margin:12px 0 0"><b>Estimated rate:</b> ' + quoteAmountValue + '</p>'; }
    document.getElementById('reviewBox').innerHTML = html;
    if (cardCapture) {
      var btn = document.getElementById('payBtn');
      if (btn) { btn.textContent = quoteAmountValue ? LBL.payWithAmount.replace(':amount', quoteAmountValue) : LBL.payButton; }
    }
  }

  function fetchQuote() {
    var svc = document.getElementById('service_id').value;
    var w = document.getElementById('weight_kg').value;
    if (!svc || !w || parseFloat(w) <= 0) { return; }
    var qs = new URLSearchParams({
      service_id: svc, weight_kg: w, packages: document.getElementById('packages').value || '1',
      length_cm: val('length_cm'), width_cm: val('width_cm'), height_cm: val('height_cm'),
      insurance_amount: val('insurance_amount')
    });
    fetch(quoteUrl + '?' + qs.toString(), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.formatted) {
          quoteAmountValue = j.formatted;
          quoteBreakdown = j.breakdown || null;
          document.getElementById('quoteAmount').textContent = j.formatted;
          document.getElementById('quoteNote').textContent = j.service + ' \u00b7 ~' + j.estimated_days + ' day(s) \u00b7 final rate confirmed on creation';
          document.getElementById('quoteBox').style.display = 'block';
          var qb = document.getElementById('quoteBreakdown');
          if (qb) { qb.innerHTML = breakdownHtml(j.breakdown); qb.style.display = j.breakdown ? 'block' : 'none'; }
          var priceEl = document.querySelector('[data-price-for="' + svc + '"]');
          if (priceEl) { priceEl.textContent = j.formatted; }
          if (current === 6) { buildReview(); }
        }
      }).catch(function () {});
  }
  ['service_id', 'weight_kg', 'packages', 'length_cm', 'width_cm', 'height_cm', 'insurance_amount'].forEach(function (name) {
    var el = form.querySelector('[name="' + name + '"]');
    if (el) { el.addEventListener('input', function () { clearTimeout(quoteTimer); quoteTimer = setTimeout(fetchQuote, 450); }); }
    if (el) { el.addEventListener('change', fetchQuote); }
  });

  // Multi-piece: row per box when packages > 1 (max 10 detailed boxes).
  function syncPackageRows() {
    var wrap = document.getElementById('package-details-wrap');
    var rows = document.getElementById('package-details-rows');
    var total = document.getElementById('package-details-total');
    var pkgEl = document.getElementById('packages');
    if (!wrap || !rows || !pkgEl) return;
    var n = parseInt(pkgEl.value || '1', 10);
    if (!(n > 1)) { wrap.style.display = 'none'; rows.innerHTML = ''; if (total) total.textContent = ''; return; }
    wrap.style.display = 'block';
    n = Math.min(n, 10);
    /* Preserve values already typed when the box count changes. */
    var oldVals = {};
    rows.querySelectorAll('input').forEach(function (inp) { if (inp.name) { oldVals[inp.name] = inp.value; } });
    function esc(v) { return String(v || '').replace(/"/g, '&quot;'); }
    function pieceField(i, key, label, required) {
      var name = 'package_details[' + i + '][' + key + ']';
      var id = 'piece-' + i + '-' + key;
      return '<div><label class="f" for="' + id + '">' + label + (required ? ' *' : '') + '</label>'
        + '<input id="' + id + '" type="number" step="0.01" min="' + (key === 'weight' ? '0.01' : '0') + '" inputmode="decimal" name="' + name + '" value="' + esc(oldVals[name]) + '"' + (required ? ' required' : '') + '></div>';
    }
    var html = '';
    for (var i = 0; i < n; i++) {
      html += '<div class="piece-row">'
        + '<div class="piece-row__head"><span class="piece-badge">Box ' + (i + 1) + '</span><span class="small piece-row__req">Weight required</span></div>'
        + '<div class="piece-grid">'
        + pieceField(i, 'weight', 'Weight (kg)', true)
        + pieceField(i, 'length', 'Length (cm)', false)
        + pieceField(i, 'width', 'Width (cm)', false)
        + pieceField(i, 'height', 'Height (cm)', false)
        + '</div></div>';
    }
    rows.innerHTML = html;
    function updateTotal() {
      var sum = 0;
      rows.querySelectorAll('[name$="[weight]"]').forEach(function (w) { var v = parseFloat(w.value); if (!isNaN(v)) sum += v; });
      if (total) { total.textContent = sum > 0 ? ('Total weight from boxes: ' + sum.toFixed(2) + ' kg') : ''; }
    }
    rows.querySelectorAll('input').forEach(function (inp) { inp.addEventListener('input', updateTotal); });
    updateTotal();
  }
  var pkgInput = document.getElementById('packages');
  if (pkgInput) { pkgInput.addEventListener('input', syncPackageRows); pkgInput.addEventListener('change', syncPackageRows); syncPackageRows(); }

  // Service cards sync
  function syncServiceCards() {
    var sel = document.getElementById('service_id').value;
    document.querySelectorAll('.service-card').forEach(function (c) {
      var on = c.getAttribute('data-service-id') === String(sel);
      c.classList.toggle('sel', on);
      var r = c.querySelector('input[type=radio]');
      if (r) { r.checked = on; }
    });
  }
  var svcSel = document.getElementById('service_id');
  if (svcSel) { svcSel.addEventListener('change', function () { syncServiceCards(); fetchQuote(); scheduleDraftSave(); }); }
  document.querySelectorAll('.service-card input[type=radio]').forEach(function (r) {
    r.addEventListener('change', function () { svcSel.value = r.value; syncServiceCards(); fetchQuote(); scheduleDraftSave(); });
  });
  syncServiceCards();

  var ins = document.getElementById('insurance_amount');
  if (ins) { ins.addEventListener('input', function () {
    var amt = parseFloat(ins.value) || 0;
    document.getElementById('insuranceNote').textContent = amt > 0
      ? 'Estimated premium: $' + (amt * insuranceRate / 100).toFixed(2) + ' (' + insuranceRate + '% of coverage), added to the rate.'
      : 'Premium \u2248 ' + insuranceRate + '% of coverage, added to the rate.';
  }); }

  // Address check buttons: real US Census validation via the server (advisory only —
  // the form can always be completed with manual entry; a check never blocks submit).
  form.querySelectorAll('[data-address-check]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var step = btn.getAttribute('data-address-check');
      var prefix = step === '1' ? 'sender' : 'recipient';
      var out = form.querySelector('[data-check="' + step + '"]');
      function pfield(name) {
        var els = form.querySelectorAll('[name="' + name + '"]');
        for (var i = 0; i < els.length; i++) { if (!els[i].disabled) { return els[i]; } }
        return els[0] || null;
      }
      function pval(name) { var el = pfield(name); return el ? el.value.trim() : ''; }
      function pset(name, value) {
        if (value === undefined || value === null || value === '') { return; }
        var els = form.querySelectorAll('[name="' + name + '"]');
        els.forEach(function (el) {
          if (el.tagName === 'SELECT') {
            for (var i = 0; i < el.options.length; i++) {
              if (el.options[i].value === value) { el.value = value; break; }
            }
          } else {
            el.value = value;
          }
          el.dispatchEvent(new Event('input', { bubbles: true }));
          el.dispatchEvent(new Event('change', { bubbles: true }));
        });
      }
      var addrLine2 = [pval(prefix + '_address2'), pval(prefix + '_address3')].filter(Boolean).join(' ');
      var payload = {
        address: pval(prefix + '_address'), address2: addrLine2,
        city: pval(prefix + '_city'), state: pval(prefix + '_state'),
        postal: pval(prefix + '_postal'), country: pval(prefix + '_country') || 'US'
      };
      var holder = btn.parentElement;
      var oldApply = holder.querySelector('[data-apply-standardized]');
      if (oldApply) { oldApply.remove(); }
      if (!payload.address || !payload.city || !payload.state || !payload.postal) {
        out.textContent = 'Address incomplete — please complete the required fields above.';
        out.style.color = '#b9002b';
        out.style.fontWeight = '600';
        return;
      }
      out.textContent = 'Checking address…';
      out.style.color = '#4d148c';
      out.style.fontWeight = '600';
      fetch(btn.getAttribute('data-check-url'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
        body: JSON.stringify(payload)
      }).then(function (r) { return r.json(); }).then(function (res) {
        var ok = res.status === 'verified';
        out.textContent = ok
          ? 'Address check complete — address verified.' + (res.matched_address ? ' USPS-standardized: ' + res.matched_address : '')
          : (res.message || 'Address could not be verified — you can still continue with manual entry.');
        out.style.color = ok ? '#00674f' : (res.status === 'unavailable' ? '#666666' : '#b9002b');
        out.style.fontWeight = '600';
        if (ok && res.standardized) {
          var apply = document.createElement('button');
          apply.type = 'button';
          apply.className = 'btn light sm addr-check-apply';
          apply.setAttribute('data-apply-standardized', '1');
          apply.textContent = 'Use verified address';
          apply.addEventListener('click', function () {
            var s = res.standardized;
            pset(prefix + '_country', s.country || 'US');
            pset(prefix + '_address', s.address);
            pset(prefix + '_city', s.city);
            pset(prefix + '_state', s.state);
            pset(prefix + '_postal', s.postal);
            if (typeof syncStateFields === 'function') { syncStateFields(); }
            apply.remove();
            out.textContent = 'Verified address applied.';
          });
          holder.appendChild(apply);
        }
      }).catch(function () {
        out.textContent = 'Address verification is unavailable right now — you can still continue with the address as entered.';
        out.style.color = '#666666';
        out.style.fontWeight = '600';
      });
    });
  });
  });

  // Contents = Other shows detail field
  var ctSel = document.getElementById('contents_type');
  function syncOther() {
    var wrap = document.getElementById('contents_other_wrap');
    var det = document.getElementById('contents_detail');
    if (!wrap) { return; }
    var show = ctSel.value === 'other';
    wrap.style.display = show ? 'block' : 'none';
    if (det) { if (show) { det.setAttribute('required', 'required'); } else { det.removeAttribute('required'); } }
  }
  if (ctSel) { ctSel.addEventListener('change', syncOther); syncOther(); }

  // Package photos: previews (up to 3) + validation
  var photoInput = photoInputEl();
  if (photoInput) {
    photoInput.addEventListener('change', function () {
      validatePhotoSelection();
      renderPhotoPreviews();
      if (current === 6) { buildReview(); }
    });
  }

  // Country change â†’ US state select vs international free-text State/Province/Region
  form.addEventListener('change', function (event) {
    var el = event.target;
    if (!el || !el.name) { return; }
    if (el.name === 'sender_country' || el.name === 'recipient_country') {
      syncStateFields();
      if (current === 6) { buildReview(); }
    }
    if (el.name === 'saved_card_id') {
      applySavedCardUI();
      buildReview();
      return;
    }
    if (el.type !== 'file' && el.name.indexOf('card_') !== 0 && el.name !== 'saved_card_id' && el.name !== 'service_card' && el.name !== '_token') {
      scheduleDraftSave();
    }
  });
  form.addEventListener('input', function (event) {
    var el = event.target;
    if (!el || !el.name) { return; }
    if (el.type === 'file' || el.name.indexOf('card_') === 0 || el.name === 'saved_card_id' || el.name === '_token' || el.name === 'website' || el.name === 'service_card') { return; }
    scheduleDraftSave();
  });

  // Card formatting + brand + final validation
  if (cardCapture) {
    var numEl = document.getElementById('card_number');
    var expEl = document.getElementById('card_exp');
    var brandEl = document.getElementById('card-brand');
    function brandFor(d) {
      if (/^4/.test(d)) { return 'Visa'; }
      if (/^(5[1-5]|2[2-7])/.test(d)) { return 'Mastercard'; }
      if (/^3[47]/.test(d)) { return 'American Express'; }
      if (/^6/.test(d)) { return 'Discover'; }
      return '';
    }
    if (numEl) { numEl.addEventListener('input', function () {
      var d = numEl.value.replace(/\D/g, '').slice(0, 19);
      numEl.value = d.replace(/(\d{4})(?=\d)/g, '$1 ');
      if (brandEl) { brandEl.textContent = brandFor(d); }
    }); }
    if (expEl) { expEl.addEventListener('input', function () {
      var d = expEl.value.replace(/\D/g, '').slice(0, 4);
      expEl.value = d.length > 2 ? d.slice(0, 2) + ' / ' + d.slice(2) : d;
    }); }
    var cvcEl = document.getElementById('card_cvc');
    if (cvcEl) { cvcEl.addEventListener('input', function () { cvcEl.value = cvcEl.value.replace(/\D/g, '').slice(0, 4); }); }

    form.addEventListener('submit', function (e) {
      // Saved card selected: raw card inputs are disabled and not validated.
      if (usingSavedCard()) { return; }
      var err = document.getElementById('card-error');
      if (!err) { return; }
      function fail(message) {
        e.preventDefault();
        err.textContent = message;
        err.style.display = 'block';
        err.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
      var digits = (numEl.value || '').replace(/\D/g, '');
      if (digits.length < 13 || digits.length > 19) { return fail('Please enter a valid card number.'); }
      var sum = 0, alt = false;
      for (var i = digits.length - 1; i >= 0; i--) { var n = parseInt(digits[i], 10); if (alt) { n *= 2; if (n > 9) { n -= 9; } } sum += n; alt = !alt; }
      if (sum % 10 !== 0) { return fail('That card number doesn\u2019t look right \u2014 please check it and try again.'); }
      var m = (expEl.value || '').match(/^(\d{2})\s*\/\s*(\d{2})$/);
      if (!m) { return fail('Please enter the expiry date as MM / YY.'); }
      var mm = parseInt(m[1], 10);
      if (mm < 1 || mm > 12) { return fail('Please enter a valid expiry month.'); }
      var end = new Date(2000 + parseInt(m[2], 10), mm, 0, 23, 59, 59);
      if (end < new Date()) { return fail('This card has expired \u2014 please use a different card.'); }
      if ((cvcEl.value || '').length < 3) { return fail('Please enter the 3-digit security code (CVC) on the back of the card.'); }
      var nm = document.getElementById('card_name');
      if (!nm.value.trim()) { return fail('Please enter the name on the card.'); }
    });
  }

  // Photos are validated client-side before submit (server re-validates).
  form.addEventListener('submit', function (e) {
    if (!validatePhotoSelection()) {
      e.preventDefault();
      showStep(3);
      setPhotoError(msg('photos-max', 'You can add up to 3 photos.'));
    }
  });

  var abDataEl = document.getElementById('address-book-data');
  if (abDataEl) {
    var book = {};
    try { JSON.parse(abDataEl.textContent).forEach(function (a) { book[a.id] = a; }); } catch (e) {}
    form.querySelectorAll('[data-address-picker]').forEach(function (sel) {
      sel.addEventListener('change', function () {
        var a = book[sel.value];
        if (!a) { return; }
        var prefix = sel.getAttribute('data-address-picker');
        // Country first so the state control (US select / international text) is
        // the right one before the state value is applied.
        var c = form.querySelector('[name="' + prefix + '_country"]');
        if (c && a.country) { c.value = a.country; syncStateFields(); }
        ['name', 'address', 'city', 'postal', 'phone', 'email', 'state'].forEach(function (k) {
          var el = field(prefix + '_' + k);
          if (el && a[k] !== undefined && a[k] !== null && a[k] !== '') { el.value = a[k]; }
        });
        syncStateFields();
        if (current === 6) { buildReview(); }
        scheduleDraftSave();
      });
    });
  }

  // Init: restore international state controls, saved card UI, quote and draft step.
  syncStateFields();
  applySavedCardUI();
  fetchQuote();
  showStep(current);
})();
</script>
<script src="/portal-assets/address-autocomplete.js?v=20261215b" defer></script>
