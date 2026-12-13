@extends('layouts.portal')
@section('title', 'Courier View')
@section('content')
<style>
.courier-btn{display:block;width:100%;text-align:center;font-size:19px;font-weight:700;padding:18px 14px;border-radius:8px;border:0;cursor:pointer;font-family:inherit}
.cb-purple{background:var(--purple);color:#fff}.cb-orange{background:var(--orange);color:#fff}.cb-dark{background:#232323;color:#fff}.cb-light{background:#efeef5;color:#232323;border:2px solid #cfcfe0!important}
.courier-card{border:2px solid #232323;border-radius:10px;padding:18px;margin-top:16px;background:#fff}
.courier-card .tn{font-size:24px;font-weight:800;letter-spacing:.02em}
.big-input{width:100%;font-size:22px;padding:16px;border:2px solid #232323;border-radius:8px;font-family:inherit}
</style>
<div class="courier-card" style="margin-top:0">
  <h2 style="margin:0">Courier view</h2>
  <p class="small" style="margin:6px 0 0">Big buttons for phone use on the road. Delivered today by you: <b>{{ $deliveredToday }}</b></p>
  <form method="GET" action="{{ route('staff.courier') }}" style="margin-top:14px">
    <label class="f" style="font-size:16px">Scan / type a tracking number</label>
    <input class="big-input" type="text" name="number" placeholder="281397569145" autofocus>
    <button class="courier-btn cb-dark" style="margin-top:10px" type="submit">Find shipment</button>
  </form>
  @if(request('number'))
    @php $found = \App\Models\Shipment::with('service')->where('tracking_number', \App\Services\TrackingNumberService::normalize(request('number')))->first(); @endphp
    @if($found)
      <div style="margin-top:16px;border-top:2px solid #232323;padding-top:14px">
        <div class="tn">{{ $found->tracking_number }}</div>
        <div style="font-size:18px;margin-top:4px">{{ $found->recipient_name }} — {{ $found->recipient_city }}, {{ $found->recipient_state }} {{ $found->recipient_postal }}</div>
        <div class="small" style="font-size:15px">{{ $found->service->name ?? '' }} · Status: <b>{{ $found->statusLabel() }}</b>@if($found->delivery_instructions) · Instructions: {{ $found->delivery_instructions }}@endif</div>
        <div style="display:grid;gap:10px;margin-top:14px">
          <form method="POST" action="{{ route('officer.board.move', $found) }}">@csrf<input type="hidden" name="status" value="picked_up"><button class="courier-btn cb-purple">Picked up</button></form>
          <form method="POST" action="{{ route('officer.board.move', $found) }}">@csrf<input type="hidden" name="status" value="in_transit"><button class="courier-btn cb-purple">In transit</button></form>
          <form method="POST" action="{{ route('officer.board.move', $found) }}">@csrf<input type="hidden" name="status" value="out_for_delivery"><button class="courier-btn cb-orange">Out for delivery</button></form>
        </div>
        <form method="POST" action="{{ route('officer.shipments.pod', $found) }}" enctype="multipart/form-data" style="display:grid;gap:10px;margin-top:16px;border-top:2px dashed #cfcfe0;padding-top:16px">
          @csrf
          <label class="f" style="font-size:16px">Delivered to (name)</label>
          <input class="big-input" type="text" name="received_by" placeholder="Received by">
          <label class="f" style="font-size:16px">Delivery photo (optional)</label>
          <input type="file" name="photo" accept="image/*" capture="environment" style="font-size:16px">
          <button class="courier-btn cb-dark">Mark delivered</button>
        </form>
      </div>
    @else
      <p style="margin-top:14px;font-weight:700;color:#b9002b">No shipment found for “{{ request('number') }}”.</p>
    @endif
  @endif
</div>

<h3 style="font-size:22px;margin:24px 0 0">My route ({{ $mine->count() }})</h3>
@foreach($mine as $s)
  <div class="courier-card">
    <div class="tn">{{ $s->tracking_number }}</div>
    <div style="font-size:17px">{{ $s->recipient_name }} — {{ $s->recipient_address }}, {{ $s->recipient_city }} {{ $s->recipient_state }} {{ $s->recipient_postal }}</div>
    <div class="small" style="font-size:14px">{{ $s->statusLabel() }}@if($s->delivery_instructions) · {{ $s->delivery_instructions }}@endif</div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px">
      <form method="POST" action="{{ route('officer.board.move', $s) }}">@csrf<input type="hidden" name="status" value="out_for_delivery"><button class="courier-btn cb-orange">Out for delivery</button></form>
      <form method="POST" action="{{ route('officer.board.move', $s) }}">@csrf<input type="hidden" name="status" value="exception"><button class="courier-btn cb-light">Problem</button></form>
    </div>
    <form method="POST" action="{{ route('officer.shipments.pod', $s) }}" enctype="multipart/form-data" style="display:grid;gap:10px;margin-top:12px">
      @csrf
      <input class="big-input" type="text" name="received_by" placeholder="Delivered to (name)">
      <input type="file" name="photo" accept="image/*" capture="environment" style="font-size:16px">
      <button class="courier-btn cb-dark">Mark delivered</button>
    </form>
  </div>
@endforeach

@if($queue->isNotEmpty())
<h3 style="font-size:22px;margin:28px 0 0">Available to pick up ({{ $queue->count() }})</h3>
@foreach($queue as $s)
  @if(!$mine->contains('id', $s->id))
  <div class="courier-card">
    <div class="tn" style="font-size:20px">{{ $s->tracking_number }}</div>
    <div>{{ $s->recipient_name }} — {{ $s->recipient_city }}, {{ $s->recipient_state }} · {{ $s->statusLabel() }}</div>
    <form method="POST" action="{{ route('officer.board.move', $s) }}" style="margin-top:10px">@csrf<input type="hidden" name="status" value="picked_up"><button class="courier-btn cb-purple">Claim &amp; pick up</button></form>
  </div>
  @endif
@endforeach
@endif
@endsection
