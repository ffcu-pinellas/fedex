@extends('layouts.portal')
@section('title', __('ui.common.nav.dispatch_board'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.dispatch_board') }}</h1>
<p class="subtitle">{{ __('ui.staff.officer.live_operational_columns_move_a_shipment_to_po') }}</p>

<style>
.board{display:grid;grid-template-columns:repeat(5,minmax(240px,1fr));gap:14px;align-items:start;overflow-x:auto;padding-bottom:8px}
.board-col{background:#f6f6fa;border:1px solid #dfe0e8;border-radius:8px;padding:10px;min-height:120px}
.board-col h3{margin:2px 0 10px;font-size:14px;color:var(--purple-dark)}
.board-card{background:#fff;border:1px solid #dfe0e8;border-radius:6px;padding:10px 12px;margin:0 0 10px}
.board-card .trk{font-weight:700;color:var(--purple)}
.sig-pad{border:1px solid #b9b9c4;border-radius:6px;background:#fff;width:100%;height:90px;touch-action:none}
</style>

<div class="board">
@foreach($columns as $label => $shipments)
<div class="board-col">
    <h3>{{ $label }} ({{ $shipments->count() }})</h3>
    @forelse($shipments as $s)
    <div class="board-card">
        <a class="trk" href="{{ route('officer.shipments.show', $s) }}">{{ $s->tracking_number }}</a>
        <div class="small">{{ $s->routeSummary() }}<br>To: {{ $s->recipient_name }} · {{ $s->service?->name ?? '' }}</div>
        @if((float) $s->cod_amount > 0)<div><span class="badge red">COD ${{ number_format($s->cod_amount, 2) }}</span></div>@endif
        @if($s->status === 'on_hold')<div><span class="badge amber">{{ __('ui.common.status.on_hold') }}{{ $s->hold_reason ? ' — ' . str_replace('_', ' ', $s->hold_reason) : '' }}</span></div>@endif
        @if($s->pod_photo_path || $s->pod_signature_path)<div><span class="badge green">{{ __('ui.staff.officer.pod_captured') }} {{ optional($s->pod_at)->format('H:i') }}</span></div>@endif

        <form method="POST" action="{{ route('officer.board.move', $s) }}" style="margin-top:8px">
            @csrf
            <select name="status">
                @foreach($statuses as $code => $name)<option value="{{ $code }}" {{ $s->status === $code ? 'selected' : '' }}>{{ $name }}</option>@endforeach
            </select>
            <select name="location_id" style="margin-top:6px">
                <option value="">— {{ __('ui.staff.officer.scan_location_optional') }}</option>
                @foreach($locations as $loc)<option value="{{ $loc->id }}">{{ $loc->name }}</option>@endforeach
            </select>
            <button class="btn sm light" style="margin-top:6px">{{ __('ui.staff.officer.post_scan_move') }}</button>
        </form>

        @if($podEnabled && $s->status !== 'delivered')
        <details style="margin-top:8px">
            <summary class="small" style="cursor:pointer;font-weight:600">{{ __('ui.common.shared.proof_of_delivery') }}</summary>
            <form method="POST" action="{{ route('officer.shipments.pod', $s) }}" enctype="multipart/form-data" class="pod-form" style="margin-top:8px">
                @csrf
                <label class="f">{{ __('ui.staff.officer.delivery_photo') }}</label>
                <input type="file" name="photo" accept="image/*" capture="environment">
                <label class="f">{{ __('ui.staff.officer.signature') }} <span class="small">{{ __('ui.staff.officer.draw_then_save') }}</span></label>
                <canvas class="sig-pad" width="420" height="140"></canvas>
                <input type="hidden" name="signature" class="sig-data">
                <button type="button" class="btn sm light sig-clear" style="margin-top:6px">{{ __('ui.staff.officer.clear_signature') }}</button>
                <label class="f">{{ __('ui.staff.officer.received_by') }}</label>
                <input type="text" name="received_by" placeholder="{{ __('ui.staff.officer.recipient_name') }}">
                <button class="btn sm orange" style="margin-top:10px">{{ __('ui.staff.officer.capture_pod_mark_delivered') }}</button>
            </form>
        </details>
        @endif

        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px">
            @if($s->status === 'on_hold')
            <form method="POST" action="{{ route('officer.shipments.release-request', $s) }}">@csrf<input type="hidden" name="kind" value="hold"><button class="btn sm light">{{ __('ui.staff.officer.request_hold_release') }}</button></form>
            @endif
            @if((float) $s->cod_amount > 0)
            <form method="POST" action="{{ route('officer.shipments.release-request', $s) }}">@csrf<input type="hidden" name="kind" value="cod"><button class="btn sm light">{{ __('ui.staff.officer.request_cod_release') }}</button></form>
            @endif
        </div>
    </div>
    @empty<p class="small">{{ __('ui.common.shared.no_shipments') }}</p>@endforelse
</div>
@endforeach
</div>

<script>
(function () {
    document.querySelectorAll('.pod-form').forEach(function (form) {
        var canvas = form.querySelector('.sig-pad');
        var dataInput = form.querySelector('.sig-data');
        if (!canvas) return;
        var ctx = canvas.getContext('2d');
        ctx.lineWidth = 2.4; ctx.lineCap = 'round'; ctx.strokeStyle = '#232323';
        var drawing = false, last = null;
        function pos(e) {
            var r = canvas.getBoundingClientRect();
            var sx = canvas.width / r.width, sy = canvas.height / r.height;
            var t = e.touches && e.touches[0] ? e.touches[0] : e;
            return { x: (t.clientX - r.left) * sx, y: (t.clientY - r.top) * sy };
        }
        canvas.addEventListener('pointerdown', function (e) { drawing = true; last = pos(e); canvas.setPointerCapture(e.pointerId); });
        canvas.addEventListener('pointermove', function (e) {
            if (!drawing) return;
            var p = pos(e);
            ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
            last = p;
        });
        canvas.addEventListener('pointerup', function () { drawing = false; dataInput.value = canvas.toDataURL('image/png'); });
        var clear = form.querySelector('.sig-clear');
        if (clear) clear.addEventListener('click', function () { ctx.clearRect(0, 0, canvas.width, canvas.height); dataInput.value = ''; });
        form.addEventListener('submit', function () {
            if (!dataInput.value) {
                try { dataInput.value = canvas.toDataURL('image/png'); } catch (err) { dataInput.value = ''; }
            }
        });
    });
})();
</script>
@endsection
