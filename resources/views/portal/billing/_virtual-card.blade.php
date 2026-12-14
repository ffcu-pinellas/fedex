@php
    $brandKey = \App\Models\SavedCard::normalizeBrand($brand ?? 'other');
    $brandText = $brandLabel ?? \App\Models\SavedCard::brandLabelFor($brandKey);
    $last4Text = (string) ($last4 ?? '••••');
    $dot = "\u{2022}";
    $maskedText = $dot.$dot.$dot.$dot.' '.$dot.$dot.$dot.$dot.' '.$dot.$dot.$dot.$dot.' '.$last4Text;
    $holderText = mb_strtoupper((string) ($holder ?? 'Card holder'));
    $expText = (string) ($exp ?? '--/--');
    $isDefaultCard = (bool) ($isDefault ?? false);
@endphp
<div class="vcard vcard--{{ $brandKey }}" role="img" aria-label="{{ $brandText }} ending in {{ $last4Text }}">
    <div class="vcard-top">
        <span class="vcard-brand">{{ $brandText }}</span>
        @if($isDefaultCard)<span class="vcard-default">{{ __('billing.cards.default') }}</span>@endif
    </div>
    <div class="vcard-chip" aria-hidden="true"></div>
    <div class="vcard-num">{{ $maskedText }}</div>
    <div class="vcard-bottom">
        <div>
            <span class="vcard-lbl">{{ __('billing.cards.cardholder') }}</span>
            <span class="vcard-val">{{ $holderText }}</span>
        </div>
        <div>
            <span class="vcard-lbl">{{ __('billing.cards.expires') }}</span>
            <span class="vcard-val">{{ $expText }}</span>
        </div>
    </div>
    <div class="vcard-fx" aria-hidden="true">FedEx</div>
</div>
