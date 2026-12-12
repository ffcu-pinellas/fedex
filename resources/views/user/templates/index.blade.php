@extends('layouts.portal')
@section('title', 'Shipment templates')
@section('content')
<h1 class="page">Shipment templates</h1>
<p class="subtitle">Reuse a previous shipment setup in one click. Save templates from Rate &amp; Ship (step 3) or from any shipment page.</p>

<div class="grid">
    @forelse($templates as $t)
    <div class="card" style="margin:0">
        <b>{{ $t->name }}</b>
        <p class="small" style="margin:8px 0">
            {{ ($t->payload['sender_city'] ?? '') }} → {{ ($t->payload['recipient_city'] ?? '') }}
            · {{ $t->payload['weight_kg'] ?? '—' }} kg · {{ $t->payload['packages'] ?? 1 }} pkg
        </p>
        <div style="display:flex;gap:6px">
            <a class="btn sm light" href="{{ route('portal.ship.create', ['from' => $t->id]) }}">Use template</a>
            <form method="POST" action="{{ route('user.templates.destroy', $t) }}" onsubmit="return confirm('Delete this template?')">@csrf @method('DELETE')<button class="btn sm light">Delete</button></form>
        </div>
    </div>
    @empty<p>No templates yet. Create a shipment and save it as a template.</p>@endforelse
</div>
@endsection
