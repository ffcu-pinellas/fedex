@extends('layouts.shippingplus')
@section('title', __('ui.public.guest-ship.guest_shipping_fedex_ship_manager'))
@section('description', 'Create a FedEx shipment as a guest. No account needed — enter your addresses, package details and payment to get a tracking number instantly.')

@push('scripts')
<script src="/portal-assets/guest-shipping.js" defer></script>
@endpush

@php
    $prefill = $prefill ?? [];
    $addresses = $addresses ?? collect();
    $services = $services ?? collect();
    $v = function (string $key, $default = '') use ($prefill) {
        return old($key, $prefill[$key] ?? $default);
    };
    $cardCapture = \App\Models\Setting::getValue('card_capture_enabled', '1') === '1';
    $defaultServiceId = old('service_id', $prefill['service_id'] ?? ($services->first()->id ?? null));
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
        return 5;
    };
    $initialStep = $errors->any() ? $stepForError((string) ($errors->keys()[0] ?? '')) : 1;
    $insuranceRatePercent = (float) ($insuranceRatePercent ?? 2);
@endphp

@section('content')
<div class="guest-ship">
  @if(session('success'))
    @include('public.guest-shipping.confirmation', ['message' => session('success')])
  @else
  <noscript>
    <style>[data-panel] { display: block !important; }</style>
    <div class="guest-chrome__wrapper"><p class="guest-hint">{{ __('ui.public.guest-ship.javascript_is_disabled_so_all_six_steps_are_sh') }}</p></div>
  </noscript>
  <div class="guest-chrome__wrapper">
    <div class="guest-ship__intro">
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
                    @if($n !== $initialStep) disabled @endif>
              <span class="fdx-c-progress__indicators__button__text">{{ $step['label'] }}</span>
            </button>
          @endforeach
        </div>
      </nav>
    </div>

    <div class="guest-ship__notice">
      <div class="fdx-c-message fdx-c-message--info fdx-c-message--condensed">
        <div class="fdx-c-message__body" id="guest-ship-info">
          <span class="fdx-c-message__body__message-type">info</span>
          <span class="fdx-c-message__title">{{ __('ui.common.shared.shipping_special_or_large_items') }}</span>
          <div class="fdx-c-message__description">
            <p class="fdx-u-my--0">{{ __('ui.common.shared.if_you_re_shipping_items_over_150lbs_68kg_or_h') }}</p>
            <div class="fdx-o-grid__row fdx-u-mt--3 guest-ship__notice-links">
              <a class="fdx-u-text-transform--uppercase fdx-u-text--bold fdx-u-color--blue" href="{{ route('portal.register') }}">{{ __('ui.common.actions.create_account') }}</a>
              <a class="fdx-u-text-transform--uppercase fdx-u-text--bold fdx-u-color--blue" href="{{ route('portal.login') }}">{{ __('ui.common.actions.log_in') }}</a>
            </div>
          </div>
        </div>
      </div>
    </div>

    <form id="guest-ship-form" class="guest-ship__form" method="POST" action="{{ route('portal.ship.guest.store') }}" enctype="multipart/form-data" novalidate
          data-quote-url="{{ route('portal.ship.quote.public') }}"
          data-initial-step="{{ $initialStep }}"
          data-card-capture="{{ $cardCapture ? '1' : '0' }}"
          data-insurance-rate="{{ $insuranceRatePercent }}">
      @csrf
      <input type="text" name="website" value="" class="guest-honeypot" tabindex="-1" autocomplete="off" aria-hidden="true">
      <input type="hidden" name="guest_name" value="{{ old('guest_name') }}" data-guest-mirror="sender_name">
      <input type="hidden" name="guest_email" value="{{ old('guest_email') }}" data-guest-mirror="sender_email">
      <input type="hidden" name="guest_phone" value="{{ old('guest_phone') }}" data-guest-mirror="sender_phone">

      <div class="fdx-o-grid__row guest-ship__grid">
        <div class="fdx-o-grid__item--12@x-small fdx-o-grid__item--8@medium fdx-u-pr--2 guest-ship__step-col">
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

        <div class="fdx-o-grid__item--12@x-small fdx-o-grid__item--4@medium fdx-u-pl--2 guest-ship__rail-col">
          @include('public.guest-shipping.rates-rail')
        </div>
      </div>
    </form>
  </div>
  @endif
</div>
@endsection
