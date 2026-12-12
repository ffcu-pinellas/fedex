@extends('layouts.portal')
@section('title', 'Rate & Ship')
@section('content')
<h1 class="page">Rate &amp; Ship</h1>
<p class="subtitle">Three steps: package &amp; service, addresses, then review. Your tracking number is assigned as soon as you create the shipment.</p>

@if($quote !== null)
<div class="flash-ok" style="margin-bottom:16px">Estimated rate: <b>${{ number_format($quote, 2) }}</b></div>
@endif

@include('user.ship-form', [
    'action' => route('portal.ship.store'),
    'quoteUrl' => route('portal.ship.quote'),
    'guest' => false,
])
@endsection
