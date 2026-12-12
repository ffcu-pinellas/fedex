@extends('layouts.public')
@section('title', 'Ship as a guest — FedEx Ship Manager')

@section('content')
<div class="wrap" style="max-width:980px;margin:0 auto;padding:24px 16px 48px;">
    <h1>Ship as a guest</h1>
    <p>No account needed. Create a shipment below — your tracking number is assigned instantly and a receipt is emailed to you. You can track it any time using the tracking number.</p>
    <p><a href="{{ route('portal.register') }}">Create an account</a> to manage shipments, save addresses, and reuse templates.</p>

    @if(session('success'))<div class="flash-ok">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="flash-err">{{ session('error') }}</div>@endif

    @include('user.ship-form', [
        'action' => route('portal.ship.guest.store'),
        'quoteUrl' => route('portal.ship.quote.public'),
        'guest' => true,
    ])
</div>
@endsection
