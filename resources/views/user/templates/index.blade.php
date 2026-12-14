@extends('layouts.portal')
@section('title', __('ui.common.nav.shipment_templates'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.shipment_templates') }}</h1>
<p class="subtitle">{{ __('ui.user.templates.reuse_a_previous_shipment_setup_in_one_click_s') }}</p>

<div class="grid">
    @forelse($templates as $t)
    <div class="card" style="margin:0">
        <b>{{ $t->name }}</b>
        <p class="small" style="margin:8px 0">
            {{ ($t->payload['sender_city'] ?? '') }} → {{ ($t->payload['recipient_city'] ?? '') }}
            · {{ $t->payload['weight_kg'] ?? '—' }} kg · {{ $t->payload['packages'] ?? 1 }} pkg
        </p>
        <div style="display:flex;gap:6px">
            <a class="btn sm light" href="{{ route('portal.ship.create', ['from' => $t->id]) }}">{{ __('ui.user.templates.use_template') }}</a>
            <form method="POST" action="{{ route('user.templates.destroy', $t) }}" onsubmit="return confirm('{{ __('ui.common.shared.delete_this_template') }}')">@csrf @method('DELETE')<button class="btn sm light">{{ __('ui.common.actions.delete') }}</button></form>
        </div>
    </div>
    @empty<p>{{ __('ui.user.templates.no_templates_yet_create_a_shipment_and_save_it') }}</p>@endforelse
</div>
@endsection
