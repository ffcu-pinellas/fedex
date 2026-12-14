@php
    $uid = $uid ?? ('n' . $index);
    $validation = $validation ?? null;
    $reason = is_array($validation) ? ($validation['reason'] ?? null) : null;
@endphp
<article class="trk-result trk-result--empty" aria-label="{{ __('ui.public.tracking.no_tracking_results_for') }} {{ $number }}">
    <div class="trk-result__body">
        <section class="trk-no-results">
            <div class="trk-shared-aria-live">
                <div class="fdx-c-message fdx-c-message--error" role="alert">
                    <span class="fdx-c-message__icon" aria-hidden="true">
                        <svg class="fdx-c-icon" focusable="false"><use href="#cross"></use></svg>
                    </span>
                    <div class="fdx-c-message__body">
                        <span class="fdx-c-message__title">{{ __('ui.public.tracking.we_couldn_t_find_tracking_information_for') }} <span class="trk-no-results__number">{{ $number }}</span></span>
                        <p>{{ __('ui.public.tracking.please_check_your_tracking_number_and_try_agai') }}</p>
                        @if($reason)
                            <p><strong>{{ $reason }}</strong></p>
                        @endif
                    </div>
                </div>
            </div>

            <h2 class="fdx-c-heading fdx-c-heading--h2">{{ __('ui.public.tracking.please_check_the_following') }}</h2>
            <ul class="trk-checklist">
                <li>{{ __('ui.public.tracking.re_enter_the_tracking_number_exactly_as_shown') }}</li>
                <li>{{ __('ui.public.tracking.remove_spaces_and_hyphens_and_check_that_no_di') }}</li>
                <li>{{ __('ui.public.tracking.if_a_label_was_just_created_tracking_details_a') }}</li>
                <li>{{ __('ui.public.tracking.confirm_with_the_sender_that_the_shipment_was') }}</li>
            </ul>

            @include('public.tracking.search-form', ['number' => $number, 'variant' => 'plain', 'uid' => $uid])

            <div class="trk-no-results__actions">
                <a href="/portal/support">{{ __('ui.common.nav.contact_customer_support') }}</a>
                <a href="tel:+18004633339">1.800.GoFedEx (463.3339)</a>
            </div>
        </section>
    </div>
</article>
