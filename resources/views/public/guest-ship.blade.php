@extends('layouts.shippingplus')
@section('title', __('ui.public.guest-ship.guest_shipping_fedex_ship_manager'))
@section('description', 'Create a FedEx shipment as a guest. No account needed — enter your addresses, package details and payment to get a tracking number instantly.')

@php
    $prefill = $prefill ?? [];
    $addresses = $addresses ?? collect();
    $services = $services ?? collect();
    $v = function (string $key, $default = '') use ($prefill) {
        return old($key, $prefill[$key] ?? $default);
    };
    $cardCapture = \App\Services\PaymentCaptureService::enabled();
    $defaultServiceId = old('service_id', $prefill['service_id'] ?? null);
    $stateNames = ['AL'=>'Alabama','AK'=>'Alaska','AZ'=>'Arizona','AR'=>'Arkansas','CA'=>'California','CO'=>'Colorado','CT'=>'Connecticut','DE'=>'Delaware','DC'=>'District of Columbia','FL'=>'Florida','GA'=>'Georgia','HI'=>'Hawaii','ID'=>'Idaho','IL'=>'Illinois','IN'=>'Indiana','IA'=>'Iowa','KS'=>'Kansas','KY'=>'Kentucky','LA'=>'Louisiana','ME'=>'Maine','MD'=>'Maryland','MA'=>'Massachusetts','MI'=>'Michigan','MN'=>'Minnesota','MS'=>'Mississippi','MO'=>'Missouri','MT'=>'Montana','NE'=>'Nebraska','NV'=>'Nevada','NH'=>'New Hampshire','NJ'=>'New Jersey','NM'=>'New Mexico','NY'=>'New York','NC'=>'North Carolina','ND'=>'North Dakota','OH'=>'Ohio','OK'=>'Oklahoma','OR'=>'Oregon','PA'=>'Pennsylvania','RI'=>'Rhode Island','SC'=>'South Carolina','SD'=>'South Dakota','TN'=>'Tennessee','TX'=>'Texas','UT'=>'Utah','VT'=>'Vermont','VA'=>'Virginia','WA'=>'Washington','WV'=>'West Virginia','WI'=>'Wisconsin','WY'=>'Wyoming'];
    $countries = ['US'=>__('ui.common.shared.united_states'),'CA'=>__('ui.common.shared.canada'),'MX'=>__('ui.common.shared.mexico'),'GB'=>__('ui.common.shared.united_kingdom'),'DE'=>__('ui.common.shared.germany'),'FR'=>__('ui.common.shared.france'),'IT'=>__('ui.common.shared.italy'),'ES'=>__('ui.common.shared.spain'),'NL'=>__('ui.common.shared.netherlands'),'BE'=>__('ui.common.shared.belgium'),'CH'=>__('ui.common.shared.switzerland'),'AT'=>__('ui.common.shared.austria'),'IE'=>__('ui.common.shared.ireland'),'PL'=>__('ui.common.shared.poland'),'SE'=>__('ui.common.shared.sweden'),'NO'=>__('ui.common.shared.norway'),'DK'=>__('ui.common.shared.denmark'),'FI'=>__('ui.common.shared.finland'),'PT'=>__('ui.common.shared.portugal'),'GR'=>__('ui.common.shared.greece'),'CZ'=>__('ui.common.shared.czech_republic'),'HU'=>__('ui.common.shared.hungary'),'AU'=>__('ui.common.shared.australia'),'NZ'=>__('ui.common.shared.new_zealand'),'JP'=>__('ui.common.shared.japan'),'KR'=>__('ui.common.shared.south_korea'),'CN'=>__('ui.common.shared.china'),'HK'=>__('ui.common.shared.hong_kong_sar_china'),'TW'=>'Taiwan, China','SG'=>__('ui.common.shared.singapore'),'IN'=>__('ui.common.shared.india'),'BR'=>__('ui.common.shared.brazil'),'AR'=>__('ui.common.shared.argentina'),'CL'=>__('ui.common.shared.chile'),'CO'=>__('ui.common.shared.colombia'),'PE'=>__('ui.common.shared.peru'),'ZA'=>__('ui.common.shared.south_africa'),'AE'=>__('ui.common.shared.united_arab_emirates'),'SA'=>__('ui.common.shared.saudi_arabia'),'IL'=>__('ui.common.shared.israel'),'TR'=>__('ui.common.shared.turkey'),'EG'=>__('ui.common.shared.egypt'),'NG'=>__('ui.common.shared.nigeria'),'KE'=>__('ui.common.shared.kenya'),'PR'=>'Puerto Rico','GU'=>'Guam','VI'=>'US Virgin Islands'];
    $contentsOptions = ['merchandise'=>__('ui.common.shared.merchandise'),'documents'=>__('ui.common.shared.documents'),'gift'=>__('ui.common.shared.gift'),'perishable'=>__('ui.common.shared.perishable'),'sample'=>__('ui.common.shared.sample'),'personal_effects'=>__('ui.common.shared.personal_effects'),'return'=>__('ui.common.shared.return_exchange'),'repair'=>__('ui.common.shared.repair'),'other'=>__('ui.common.shared.other')];
    $progressSteps = [
        1 => ['label' => __('ui.common.fields.ship_from'), 'test' => 'sender-details'],
        2 => ['label' => __('ui.common.fields.deliver_to'), 'test' => 'receiver-details'],
        3 => ['label' => __('ui.common.fields.package_details'), 'test' => 'package-details'],
        4 => ['label' => 'Service', 'test' => 'service-details'],
        5 => ['label' => __('ui.common.fields.options'), 'test' => 'options-group'],
        6 => ['label' => __('ui.common.fields.payment'), 'test' => 'payment'],
    ];
    $stepForError = function (string $key): int {
        if ($key === 'service_id') return 4;
        if (str_starts_with($key, 'card_')) return 6;
        if (str_starts_with($key, 'recipient_')) return 2;
        if (str_starts_with($key, 'sender_') || str_starts_with($key, 'guest_')) return 1;
        if (in_array($key, ['weight_kg','length_cm','width_cm','height_cm','packages','declared_value','contents_type','contents_detail','package_photo'], true)) return 3;
        if (in_array($key, ['insurance_amount','cod_amount','delivery_instructions','billing_ref_po','billing_ref_dept','billing_ref_invoice','notes'], true)) return 5;
        return 1;
    };
    $initialStep = $errors->any() ? $stepForError((string) ($errors->keys()[0] ?? '')) : max(1, min(6, (int) ($resumeStep ?? 1)));
    $serverErrors = $errors->getBag('default')->toArray();
    $insuranceRatePercent = (float) ($insuranceRatePercent ?? 2);
    $draftActive = $draftActive ?? false;
    $draftAvailable = $draftAvailable ?? false;
    $draftSavedAt = $draftSavedAt ?? null;
    try { $draftSavedLabel = $draftSavedAt ? \Illuminate\Support\Carbon::parse($draftSavedAt)->diffForHumans() : null; } catch (\Throwable) { $draftSavedLabel = null; }
@endphp

@section('content')
<div class="guest-ship">
  @if(session('success'))
    @include('public.guest-shipping.confirmation', ['message' => session('success')])
  @else
  <noscript>
    <style>[data-panel] { display: block !important; }</style>
    <div class="guest-chrome__wrapper"><p class="guest-hint guest-noscript">{{ __('ui.public.guest-ship.javascript_is_disabled_so_all_six_steps_are_sh') }}</p></div>
  </noscript>
  <div class="guest-chrome__wrapper guest-ship__container">
    <div class="guest-ship__intro" data-test-id="guest-shipping-progress-bar">
      <div class="fdx-u-mb--6">
        <h1 class="fdx-c-heading--h1 fdx-u-mb--2">{{ __('ui.public.guest-ship.guest_shipping') }}</h1>
      </div>
      <nav class="fdx-c-progress guest-progress" aria-label="{{ __('ui.public.guest-ship.guest_shipping_progress') }}">
        <div class="fdx-c-progress__indicators">
          @foreach($progressSteps as $n => $step)
            <button type="button"
                    class="fdx-c-progress__indicators__button @if($n === $initialStep) fdx-c-progress__indicators__button--active @endif"
                    data-goto="{{ $n }}"
                    data-test-id="guest-shipping-progress-bar-tab-{{ $step['test'] }}"
                    @if($n === $initialStep) aria-current="step" @endif
                    @if($n > $initialStep) disabled @endif>
              <span class="fdx-c-progress__indicators__button__text">{{ $step['label'] }}</span>
            </button>
          @endforeach
        </div>
      </nav>
    </div>

    {{-- C11 interrupted form: autosave to the guest session + explicit save / start over. --}}
    <div class="guest-draft-bar" data-draft-bar>
      <div class="guest-draft-bar__info">
        @if($draftActive)
          <span class="guest-draft-bar__notice guest-draft-bar__notice--restored">{{ __('ship.draft.restored_guest', ['time' => $draftSavedLabel ?: __('ship.draft.saved_indicator')]) }}</span>
        @elseif($draftAvailable)
          <span class="guest-draft-bar__notice">{{ __('ship.draft.available_guest') }} <a href="{{ route('portal.ship.guest.create') }}">{{ __('ship.draft.resume_link') }}</a></span>
        @else
          <span class="guest-draft-bar__notice">{{ __('ship.draft.autosave_hint') }}</span>
        @endif
      </div>
      <div class="guest-draft-bar__actions">
        <span class="guest-draft-bar__status" data-draft-status role="status" aria-live="polite"></span>
        <button type="button" class="fdx-c-button fdx-c-button--text guest-draft-save" data-save-draft>
          <span class="fdx-c-button__title">{{ __('ship.draft.save_button') }}</span>
        </button>
        @if($draftActive)
          <form method="POST" action="{{ route('portal.ship.draft.destroy') }}" class="guest-draft-discard">
            @csrf
            @method('DELETE')
            <button type="submit" class="guest-draft-link">{{ __('ship.draft.start_over') }}</button>
          </form>
        @endif
      </div>
    </div>

    <div class="guest-ship__banner" data-test-id="guest-shipping-ship-special-items">
      <div class="fdx-c-message fdx-c-message--info fdx-c-message--condensed guest-info-banner" id="guest-info-banner" role="region" aria-labelledby="guest-info-title">
        <div class="fdx-c-message__icon" aria-hidden="true">
          <svg class="fdx-c-icon" focusable="false"><use href="#assistance_information_small"></use></svg>
        </div>
        <div class="fdx-c-message__body" id="guest-info">
          <span class="fdx-c-message__body__message-type">info</span>
          <span class="fdx-c-message__title" id="guest-info-title">Shipping Special or large items?</span>
          <div class="fdx-c-message__description">
            <p class="fdx-u-my--0">{{ __('ui.common.shared.if_you_re_shipping_items_over_150lbs_68kg_or_h') }}</p>
            <div class="guest-info-banner__links">
              <a class="fdx-u-text-transform--uppercase fdx-u-text--bold fdx-u-color--blue" href="{{ route('portal.register') }}">CREATE ACCOUNT</a>
              <a class="fdx-u-ml--3 fdx-u-text-transform--uppercase fdx-u-text--bold fdx-u-color--blue" href="{{ route('portal.login') }}">LOG IN</a>
            </div>
          </div>
        </div>
        <button type="button" class="fdx-c-message__button-close" data-guest-banner-close aria-label="Close">
          <svg class="fdx-c-icon" aria-hidden="true" focusable="false"><use href="#status_close_small"></use></svg>
        </button>
      </div>
    </div>

    <form id="guest-ship-form" class="guest-ship__form" method="POST" action="{{ route('portal.ship.guest.store') }}" enctype="multipart/form-data" novalidate
          data-quote-url="{{ route('portal.ship.quote.public') }}"
          data-draft-url="{{ route('portal.ship.draft.save') }}"
          data-initial-step="{{ $initialStep }}"
          data-total-steps="6"
          data-card-capture="{{ $cardCapture ? '1' : '0' }}"
          data-insurance-rate="{{ $insuranceRatePercent }}"
          data-msg-draft-saving="{{ __('ship.draft.saving') }}"
          data-msg-draft-saved="{{ __('ship.draft.saved_indicator') }}"
          data-msg-draft-error="{{ __('ship.draft.saving_error') }}"
          data-msg-photos-max="{{ __('ship.form.photos_too_many') }}"
          data-msg-photo-size="{{ __('ship.form.photos_too_large') }}"
          data-msg-photo-type="{{ __('ship.form.photos_bad_type') }}"
          data-msg-photos-none="{{ __('ship.form.photos_none') }}"
          data-msg-photos-attached="{{ __('ship.form.photos_review_note') }}"
          data-server-errors="{{ json_encode($serverErrors) }}">
      @csrf
      <input type="text" name="website" value="" class="guest-honeypot" tabindex="-1" autocomplete="off" aria-hidden="true">
      <input type="hidden" name="guest_name" value="{{ old('guest_name') }}" data-guest-mirror="sender_name">
      <input type="hidden" name="guest_email" value="{{ old('guest_email') }}" data-guest-mirror="sender_email">
      <input type="hidden" name="guest_phone" value="{{ old('guest_phone') }}" data-guest-mirror="sender_phone">

      <div class="guest-ship__grid">
        <div class="guest-ship__main">
          <guest-shipping-step class="guest-step" data-panel="1" @if($initialStep !== 1) hidden @endif>
            @include('public.guest-shipping.step-1-ship-from')
          </guest-shipping-step>
          <guest-shipping-step class="guest-step" data-panel="2" @if($initialStep !== 2) hidden @endif>
            @include('public.guest-shipping.step-2-deliver-to')
          </guest-shipping-step>
          <guest-shipping-step class="guest-step" data-panel="3" @if($initialStep !== 3) hidden @endif>
            @include('public.guest-shipping.step-3-package-details')
          </guest-shipping-step>
          <guest-shipping-step class="guest-step" data-panel="4" @if($initialStep !== 4) hidden @endif>
            @include('public.guest-shipping.step-4-service')
          </guest-shipping-step>
          <guest-shipping-step class="guest-step" data-panel="5" @if($initialStep !== 5) hidden @endif>
            @include('public.guest-shipping.step-5-options')
          </guest-shipping-step>
          <guest-shipping-step class="guest-step" data-panel="6" @if($initialStep !== 6) hidden @endif>
            @include('public.guest-shipping.step-6-payment')
          </guest-shipping-step>
        </div>

        <div class="guest-ship__rail-col" data-test-id="guest-shipping-summary">
          @include('public.guest-shipping.rates-rail')
        </div>
      </div>
    </form>
  </div>
  @endif
</div>
@endsection
