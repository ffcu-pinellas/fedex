@extends('layouts.portal')
@section('title', __('ui.common.nav.rate_ship'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.rate_ship') }}</h1>
<p class="subtitle">{{ __('ui.user.ship.three_steps_package_service_addresses_then_rev') }}</p>

@if($quote !== null)
<div class="flash-ok" style="margin-bottom:16px">{{ __('ui.common.fields.estimated_rate') }} <b>${{ number_format($quote, 2) }}</b></div>
@endif

@include('user.ship-form', [
    'action' => route('portal.ship.store'),
    'quoteUrl' => route('portal.ship.quote'),
    'guest' => false,
])
@endsection
