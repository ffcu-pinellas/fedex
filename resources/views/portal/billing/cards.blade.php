@extends('layouts.portal')
@section('title', __('billing.cards.title'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
@endpush
@section('content')
@php
    $currentMonth = now()->format('Y-m');
    $currentYear = now()->year;
    $defaultCard = $cards->first(fn ($c) => $c->is_default);
@endphp

<div class="page-head">
    <div>
        <a class="small" href="{{ route('billing.index') }}">← {{ __('billing.title') }}</a>
        <h1 class="page" style="margin-top:6px">{{ __('billing.cards.title') }}</h1>
        <p class="subtitle" style="margin-bottom:0">{{ __('billing.cards.subtitle') }}</p>
    </div>
    <div class="actions">
        <a class="btn light" href="{{ route('billing.index') }}">{{ __('billing.nav.overview') }}</a>
        <a class="btn light" href="{{ route('billing.statement', ['month' => $currentMonth]) }}">{{ __('billing.nav.statement') }}</a>
    </div>
</div>

<nav class="billing-subnav" aria-label="{{ __('billing.nav_label') }}">
    <a href="{{ route('billing.index') }}">{{ __('billing.nav.overview') }}</a>
    <a class="active" href="{{ route('billing.cards.index') }}" aria-current="page">{{ __('billing.nav.cards') }}</a>
    <a href="{{ route('billing.statement', ['month' => $currentMonth]) }}">{{ __('billing.nav.statement') }}</a>
</nav>

<div class="notice">
    <strong>{{ __('billing.cards.use_note_title') }}</strong>
    {{ __('billing.cards.use_note') }}
</div>

<h2 class="section-title" style="margin-top:8px">{{ __('billing.cards.your_cards') }}</h2>
@if($cards->isEmpty())
    <div class="card">
        <div class="empty-state" style="padding:28px 20px">
            <h3>{{ __('billing.cards.empty_title') }}</h3>
            <p>{{ __('billing.cards.empty_hint') }}</p>
        </div>
    </div>
@else
    <div class="cards-grid">
        @foreach($cards as $card)
            <div class="saved-card">
                @include('portal.billing._virtual-card', [
                    'brand' => $card->brand,
                    'brandLabel' => $card->brand_label,
                    'last4' => $card->last4,
                    'holder' => $card->holder_name,
                    'exp' => $card->expiry_label,
                    'isDefault' => $card->is_default,
                ])
                <div class="saved-card-meta">
                    <span>{{ __('billing.cards.holder_short') }}: <strong>{{ $card->holder_name }}</strong></span>
                    <span>{{ __('billing.cards.expires') }}: <strong>{{ $card->expiry_label }}</strong></span>
                    @if($card->billing_zip)<span>{{ __('billing.cards.zip_short') }}: <strong>{{ $card->billing_zip }}</strong></span>@endif
                    @if($card->is_default)
                        <span class="badge green">{{ __('billing.cards.default') }}</span>
                    @endif
                    @if($card->isExpired())
                        <span class="badge red">{{ __('billing.cards.expired') }}</span>
                    @endif
                    @if($card->last_used_at)
                        <span class="small">{{ __('billing.cards.last_used') }} {{ $card->last_used_at->format('M j, Y') }}</span>
                    @endif
                </div>
                <div class="saved-card-actions">
                    @if(! $card->is_default)
                        <form method="POST" action="{{ route('billing.cards.default', $card) }}">
                            @csrf
                            <button class="btn sm light" type="submit" @if($card->isExpired()) disabled @endif>{{ __('billing.cards.set_default') }}</button>
                        </form>
                    @else
                        <span class="badge green">{{ __('billing.cards.default_in_use') }}</span>
                    @endif
                    <form method="POST" action="{{ route('billing.cards.destroy', $card) }}"
                          data-confirm="{{ __('billing.cards.delete_confirm') }}"
                          onsubmit="return confirm(this.dataset.confirm);">
                        @csrf
                        @method('DELETE')
                        <button class="btn sm danger" type="submit">{{ __('billing.cards.remove') }}</button>
                    </form>
                </div>
                <p class="small" style="margin:0">{{ __('billing.cards.use_note_short') }}</p>
            </div>
        @endforeach
    </div>
@endif

<div class="card" style="max-width:760px">
    <h2 style="margin-top:0">{{ __('billing.cards.add_title') }}</h2>
    <p class="small" style="margin-top:0">{{ __('billing.cards.add_hint') }}</p>
    <form method="POST" action="{{ route('billing.cards.store') }}" autocomplete="off" novalidate>
        @csrf
        <div class="frow">
            <div>
                <label class="f" for="holder_name">{{ __('billing.cards.cardholder') }}</label>
                <input type="text" id="holder_name" name="holder_name" value="{{ old('holder_name') }}" maxlength="120" autocomplete="cc-name" placeholder="{{ __('billing.pay.cardholder_ph') }}" required>
            </div>
            <div>
                <label class="f" for="card_number">{{ __('billing.cards.card_number') }}</label>
                <input type="text" id="card_number" name="card_number" inputmode="numeric" maxlength="23" autocomplete="cc-number" placeholder="1234 5678 9012 3456" spellcheck="false" required>
            </div>
        </div>
        <div class="frow3">
            <div>
                <label class="f" for="exp_month">{{ __('billing.cards.exp_month') }}</label>
                <select id="exp_month" name="exp_month" required>
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" {{ (string) old('exp_month', '') === (string) $m ? 'selected' : '' }}>{{ sprintf('%02d', $m) }}</option>
                    @endfor
                </select>
            </div>
            <div>
                <label class="f" for="exp_year">{{ __('billing.cards.exp_year') }}</label>
                <select id="exp_year" name="exp_year" required>
                    @for($y = $currentYear; $y <= $currentYear + 15; $y++)
                        <option value="{{ $y }}" {{ (string) old('exp_year', '') === (string) $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endfor
                </select>
            </div>
            <div>
                <label class="f" for="billing_zip">{{ __('billing.cards.billing_zip') }}</label>
                <input type="text" id="billing_zip" name="billing_zip" value="{{ old('billing_zip') }}" maxlength="20" autocomplete="postal-code" placeholder="38118" required>
            </div>
        </div>
        <label class="pay-saved-row" style="border:0;padding:12px 0 0;gap:8px">
            <input type="checkbox" name="is_default" value="1" {{ old('is_default') ? 'checked' : '' }}>
            <span class="pay-saved-info"><span class="small">{{ __('billing.cards.set_default_on_add') }}</span></span>
        </label>
        <p class="field-note">{{ __('billing.cards.security_note') }}</p>
        <div class="btn-group" style="margin-top:14px">
            <button class="btn orange" type="submit">{{ __('billing.cards.add_submit') }}</button>
            <a class="btn light" href="{{ route('billing.index') }}">{{ __('billing.common.cancel') }}</a>
        </div>
    </form>
</div>
@endsection
