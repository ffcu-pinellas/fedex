@php
    /** @var string $action */
    /** @var float|int $amount */
    /** @var \Illuminate\Support\Collection<int,\App\Models\SavedCard> $cards */
    /** @var string $submitLabel */
    $savedCards = $cards ?? collect();
    $firstUsable = $savedCards->first(fn ($c) => $c->is_default && ! $c->isExpired())
        ?? $savedCards->first(fn ($c) => ! $c->isExpired());
    $preselectId = $firstUsable?->id;
@endphp
<form class="pay-form" method="POST" action="{{ $action }}" autocomplete="off" novalidate>
    @csrf

    @if($savedCards->isNotEmpty())
        <fieldset class="pay-group">
            <legend>{{ __('billing.pay.saved_cards') }}</legend>
            @foreach($savedCards as $c)
                <label class="pay-saved-row {{ $c->isExpired() ? 'is-expired' : '' }}">
                    <input type="radio" name="payment_choice" value="saved:{{ $c->id }}"
                           {{ $preselectId === $c->id ? 'checked' : '' }}
                           {{ $c->isExpired() ? 'disabled' : '' }}>
                    <span class="pay-saved-info">
                        <span class="pay-saved-brand">{{ $c->brand_label }} •••• {{ $c->last4 }}</span>
                        <span class="small">
                            {{ __('billing.cards.expires') }} {{ $c->expiry_label }}
                            @if($c->is_default) · <span class="badge green">{{ __('billing.cards.default') }}</span>@endif
                            @if($c->isExpired()) · <span class="badge red">{{ __('billing.cards.expired') }}</span>@endif
                        </span>
                    </span>
                </label>
            @endforeach
            <label class="pay-saved-row">
                <input type="radio" name="payment_choice" value="new" {{ $preselectId === null ? 'checked' : '' }}>
                <span class="pay-saved-info">
                    <span class="pay-saved-brand">{{ __('billing.pay.use_new_card') }}</span>
                    <span class="small">{{ __('billing.pay.use_new_card_hint') }}</span>
                </span>
            </label>
        </fieldset>
    @endif

    <div class="pay-card-fields">
        @if($savedCards->isNotEmpty())
            <h3 class="section-title" style="margin-top:0">{{ __('billing.pay.card_details') }}</h3>
        @else
            <h3 class="section-title" style="margin-top:0">{{ __('billing.pay.card_details') }}</h3>
        @endif
        <div class="frow">
            <div>
                <label class="f" for="card_name">{{ __('billing.pay.cardholder') }}</label>
                <input type="text" id="card_name" name="card_name" value="{{ old('card_name') }}" maxlength="120" autocomplete="cc-name" placeholder="{{ __('billing.pay.cardholder_ph') }}">
            </div>
            <div>
                <label class="f" for="card_number">{{ __('billing.pay.card_number') }}</label>
                <input type="text" id="card_number" name="card_number" inputmode="numeric" autocomplete="cc-number" maxlength="23" placeholder="1234 5678 9012 3456" spellcheck="false">
            </div>
        </div>
        <div class="frow3">
            <div>
                <label class="f" for="card_exp">{{ __('billing.pay.expiry') }}</label>
                <input type="text" id="card_exp" name="card_exp" value="{{ old('card_exp') }}" maxlength="7" inputmode="numeric" autocomplete="cc-exp" placeholder="MM/YY" spellcheck="false">
            </div>
            <div>
                <label class="f" for="card_cvc">{{ __('billing.pay.cvc') }}</label>
                <input type="text" id="card_cvc" name="card_cvc" inputmode="numeric" maxlength="4" autocomplete="cc-csc" placeholder="123" spellcheck="false">
            </div>
            <div>
                <label class="f" for="card_zip">{{ __('billing.pay.zip') }}</label>
                <input type="text" id="card_zip" name="card_zip" value="{{ old('card_zip') }}" maxlength="20" autocomplete="postal-code" placeholder="38118">
            </div>
        </div>
        <p class="field-note">{{ __('billing.pay.security_note') }}</p>
    </div>

    <div class="pay-submit-row">
        <button class="btn orange" type="submit">{{ $submitLabel }}</button>
        <span class="small">{{ __('billing.pay.total_due') }} <strong>${{ number_format((float) $amount, 2) }}</strong></span>
    </div>
</form>
