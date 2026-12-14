{{-- Shared FedEx float-label form field.
     Params: name, label, value, type (text|email|tel|number|select|textarea), required, attrs[], options[], emptyOption,
             chevron (city combobox), prefix (+1), prefixKey, span, hint, id, testid, staticLabel, rows. --}}
@php
    $type = $type ?? 'text';
    $isSelect = $type === 'select';
    $isTextarea = $type === 'textarea';
    $isStatic = !empty($staticLabel);
    $isRequired = !empty($required);
    $hasValue = (string) ($value ?? '') !== '';
    $hasError = isset($errors) && $errors->has($name);
    $fieldId = $id ?? $name;
    $group = 'fdx-c-form-group fdx-c-form-group--condensed guest-field';
    if (! $isStatic) { $group .= ' fdx-c-form-group--float-label'; }
    if ($isSelect || ! empty($chevron)) { $group .= ' fdx-c-form-group--select'; }
    if ($hasValue) { $group .= ' fdx-c-form-group--has-value'; }
    if (! empty($span)) { $group .= ' ' . $span; }
    if (! empty($prefix)) { $group .= ' guest-field--phone'; }
    if ($isTextarea) { $group .= ' guest-field--textarea'; }
    if ($isStatic) { $group .= ' guest-field--static'; }
    if ($hasError) { $group .= ' fdx-c-form-group--is-invalid'; }
    $attrs = $attrs ?? [];
    $groupAttrs = $groupAttrs ?? [];
    $attrs['id'] = $fieldId;
    $attrs['name'] = $name;
    $attrs['aria-describedby'] = $fieldId . '-error';
    if ($isRequired) { $attrs['required'] = 'required'; $attrs['aria-required'] = 'true'; }
    if ($hasError) { $attrs['aria-invalid'] = 'true'; }
    if (! empty($testid)) { $attrs['data-test-id'] = $testid; }
    $labelText = $label ?? $name;
@endphp
<div class="{{ $group }}" data-field="{{ $name }}" @foreach($groupAttrs as $gk => $gv) {{ $gk }}="{{ $gv }}" @endforeach @if(! empty($fieldHidden)) hidden @endif>
    @if($isStatic)
        <label class="guest-static-label" for="{{ $fieldId }}">{{ $labelText }} @if($isRequired)<abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">(Required)</span>@endif</label>
    @endif
    <div class="fdx-c-form-group__item fdx-u-width--100">
        @if(! empty($prefix))
            <span class="guest-phone__prefix" data-phone-prefix="{{ $prefixKey ?? $name }}" aria-hidden="true">{{ $prefix }}</span>
        @endif
        @if($isSelect)
            <select class="fdx-c-form-group__select"@foreach($attrs as $k => $val) {{ $k }}="{{ $val }}"@endforeach>
                @foreach($options as $optValue => $optLabel)
                    @if($optValue === '' && ! empty($emptyOption))
                        <option value="" disabled @if(! $hasValue) selected @endif></option>
                    @else
                        <option value="{{ $optValue }}" @if($hasValue && (string) $value === (string) $optValue) selected @endif>{{ $optLabel }}</option>
                    @endif
                @endforeach
            </select>
            <span class="fdx-c-form-group__icon" aria-hidden="true"><svg class="fdx-c-icon" focusable="false"><use href="#navigational_chevron_down_small"></use></svg></span>
        @elseif($isTextarea)
            <textarea class="fdx-c-form-group__input fdx-c-form-group__textarea guest-textarea" rows="{{ $rows ?? 4 }}"@foreach($attrs as $k => $val) {{ $k }}="{{ $val }}"@endforeach>{{ $value }}</textarea>
        @else
            <input type="{{ $type }}" class="fdx-c-form-group__input @if(! empty($chevron)) fdx-c-form-group__select guest-combobox @endif @if(! empty($prefix)) guest-phone__input @endif" value="{{ $value }}"@foreach($attrs as $k => $val) {{ $k }}="{{ $val }}"@endforeach>
            @if(! empty($chevron))
                <span class="fdx-c-form-group__icon" aria-hidden="true"><svg class="fdx-c-icon" focusable="false"><use href="#navigational_chevron_down_small"></use></svg></span>
            @endif
        @endif
        @if(! $isStatic)
            <label class="fdx-c-form-group__label" for="{{ $fieldId }}"><span class="fdx-c-form-group__label__text">{{ $labelText }} @if($isRequired)<abbr class="fdx-u-color--error" aria-hidden="true">*</abbr><span class="fdx-u-visual-hidden">(Required)</span>@endif</span></label>
        @endif
    </div>
    <div class="fdx-c-form-group__message-container">
        <p class="guest-field__error" id="{{ $fieldId }}-error" data-error-for="{{ $name }}" role="alert"@if(! $hasError) hidden @endif>{{ $hasError ? $errors->first($name) : '' }}</p>
    </div>
    @if(! empty($hint))
        <p class="guest-hint">{{ $hint }}</p>
    @endif
</div>
