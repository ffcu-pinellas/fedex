@php
    $amount = (float) $invoice->total;
    $items = $invoice->items;
    $flashSuccess = session('success');
    $flashError = session('error');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'es' ? 'es-US' : 'en-US' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#4D148C">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('billing.guest.page_title', ['number' => $invoice->number]) }} | FedEx</title>
    <link rel="icon" href="/portal-assets/fedex-logo.png" type="image/png">
    <link rel="stylesheet" href="/portal-assets/portal.css?v=20261214b">
    <link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
</head>
<body>
<div class="guest-shell">
    <header class="guest-bar">
        <a class="guest-brand" href="/">
            <img src="/portal-assets/fedex-logo.png" alt="FedEx" height="26">
            <strong>FedEx</strong>
            <span class="small">· {{ __('billing.guest.brand_sub') }}</span>
        </a>
        <span class="guest-secure">
            <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M12 1a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9a2 2 0 0 0-2-2h-1V6a5 5 0 0 0-5-5zm-3 8V6a3 3 0 1 1 6 0v3H9zm3 4a1.75 1.75 0 0 1 .75 3.33V18a.75.75 0 0 1-1.5 0v-1.67A1.75 1.75 0 0 1 12 13z"/></svg>
            {{ __('billing.guest.secure') }}
        </span>
    </header>

    <main class="guest-main" id="main">
        @if($flashSuccess)
            <div class="flash-ok" role="status">{{ $flashSuccess }}</div>
        @endif
        @if($flashError)
            <div class="flash-err" role="alert">{{ $flashError }}</div>
        @endif
        @if($errors->any())
            <div class="flash-err" role="alert">
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="page-head">
            <div>
                <h1 class="page">{{ __('billing.guest.heading', ['number' => $invoice->number]) }}</h1>
                <p class="subtitle" style="margin-bottom:0">
                    <span class="badge {{ $invoice->statusColor() }}">{{ $invoice->statusLabel() }}</span>
                    · {{ __('billing.guest.billed_to') }} {{ $invoice->ownerName() }}
                    @if($invoice->shipment) · {{ $invoice->shipment->tracking_number }}@endif
                </p>
            </div>
        </div>

        @if($invoice->isPaid())
            <div class="notice" role="status">
                <strong>{{ __('billing.guest.paid_title') }}</strong>
                {{ __('billing.guest.paid_hint', ['amount' => number_format($amount, 2), 'number' => $invoice->number]) }}
            </div>
            @include('portal.billing._invoice-doc', ['invoice' => $invoice])
            <div class="btn-group">
                <a class="btn light" href="{{ route('portal.track.page', ['number' => $invoice->shipment?->tracking_number ?? '']) }}">{{ __('billing.guest.track') }}</a>
            </div>
        @else
            <div class="pay-layout">
                <div>
                    @include('portal.billing._invoice-doc', ['invoice' => $invoice])
                </div>
                <aside class="pay-aside">
                    <div class="card">
                        <h2 style="margin-top:0">{{ __('billing.guest.pay_title') }}</h2>
                        <p class="small" style="margin-top:0">{{ __('billing.guest.pay_hint', ['amount' => number_format($amount, 2)]) }}</p>
                        @include('portal.billing._payment-options', [
                            'action' => $submitUrl,
                            'amount' => $amount,
                            'cards' => collect(),
                            'submitLabel' => __('billing.pay.pay_amount', ['amount' => number_format($amount, 2)]),
                        ])
                    </div>
                    <div class="card soft">
                        <p class="small" style="margin:0">{{ __('billing.guest.link_note') }}</p>
                        <p class="small" style="margin:8px 0 0">{{ __('billing.pay.security_note') }}</p>
                    </div>
                </aside>
            </div>
        @endif
    </main>

    <footer class="guest-foot">
        {{ __('billing.guest.footer') }}
    </footer>
</div>
</body>
</html>
