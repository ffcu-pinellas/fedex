@php
    $uid = $uid ?? ('n' . $index);
    $validation = $validation ?? null;
    $reason = is_array($validation) ? ($validation['reason'] ?? null) : null;
@endphp
{{-- One missing number inside a multi-number search where at least one other
     number DID resolve. The all-missing state renders the dedicated FedEx
     "Tracking not found" page instead (public/tracking/not-found.blade.php). --}}
<article class="trk-result trk-result--empty" aria-label="{{ __('ui.public.tracking.no_tracking_results_for') }} {{ $number }}">
    <div class="trk-result__body">
        <section class="trk-no-results">
            <div class="trk-no-results__alert" role="alert">
                <svg class="trk-no-results__icon" viewBox="0 0 28 25" width="27" height="24" aria-hidden="true" focusable="false">
                    <path d="M12.1 1.7 1.5 20.2c-.7 1.2.1 2.7 1.5 2.7h22c1.4 0 2.2-1.5 1.5-2.7L15.9 1.7c-.7-1.2-2.5-1.2-3.8 0Z" fill="none" stroke="#de002e" stroke-width="1.8" stroke-linejoin="round"/>
                    <path d="M14 8.2v5.6" fill="none" stroke="#de002e" stroke-width="2.1" stroke-linecap="round"/>
                    <circle cx="14" cy="17.5" r="1.25" fill="#de002e"/>
                </svg>
                <div class="trk-no-results__alert-body">
                    <p class="trk-no-results__title">{{ __('ui.public.tracking.we_couldn_t_find_tracking_information_for') }} <span class="trk-no-results__number">{{ $number }}</span></p>
                    <p>{{ __('ui.public.tracking.please_check_your_tracking_number_and_try_agai') }}</p>
                    @if($reason)
                        <p><strong>{{ $reason }}</strong></p>
                    @endif
                </div>
            </div>

            <h2 class="fdx-c-heading fdx-c-heading--h2">{{ __('ui.public.tracking.please_check_the_following') }}</h2>
            <ul class="trk-checklist">
                <li>{{ __('ui.public.tracking.re_enter_the_tracking_number_exactly_as_shown') }}</li>
                <li>{{ __('ui.public.tracking.remove_spaces_and_hyphens_and_check_that_no_di') }}</li>
                <li>{{ __('ui.public.tracking.if_a_label_was_just_created_tracking_details_a') }}</li>
                <li>{{ __('ui.public.tracking.confirm_with_the_sender_that_the_shipment_was') }}</li>
            </ul>

            <div class="trk-no-results__actions">
                <a href="/portal/track">{{ __('ui.public.track.track_another_shipment') }}</a>
                <a href="/portal/support">{{ __('ui.common.nav.contact_customer_support') }}</a>
                <a href="tel:+18004633339">1.800.GoFedEx (463.3339)</a>
            </div>
        </section>
    </div>
</article>
