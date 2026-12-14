@php
    $uid = $uid ?? 'main';
    $variant = $variant ?? 'hero';
    $inputId = 'trk-number-input-' . $uid;
    $hintId = 'trk-search-hint-' . $uid;
    $formId = 'trk-track-form-' . $uid;
@endphp
<form id="{{ $formId }}" class="trk-search {{ $variant === 'hero' ? '' : 'trk-search--plain' }}" method="GET" action="/portal/track" data-trk-track role="search" aria-label="{{ __('ui.public.tracking.track_a_shipment') }}">
    <label class="fdx-c-form-group__label" for="{{ $inputId }}">{{ __('ui.common.fields.tracking_id') }}</label>
    <div class="trk-search__row">
        <div class="trk-search__field">
            <input id="{{ $inputId }}" class="fdx-c-form-group__input" type="text" name="number"
                   value="{{ old('number', $number ?? '') }}"
                   placeholder="Tracking ID (up to 10, separated by commas)"
                   autocomplete="off" autocapitalize="characters" spellcheck="false"
                   required aria-required="true" aria-describedby="{{ $hintId }}">
        </div>
        <button type="submit" class="fdx-c-button fdx-c-button--primary">{{ __('ui.common.actions.track') }}</button>
    </div>
    <p class="trk-search__hint" id="{{ $hintId }}">{{ __('ui.public.tracking.separate_multiple_tracking_numbers_with_commas') }}</p>
</form>
