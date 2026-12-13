@extends('layouts.public')
@section('title', 'Detailed Tracking | FedEx')
@section('content')
<style>
.fdx-track{font-family:FedExSans,Arial,sans-serif;color:#232323;max-width:1100px;margin:0 auto;padding:8px 16px 20px}
.fdx-track .crumbs{font-size:13px;color:#58595b;margin:6px 0 14px}
.fdx-track .crumbs a{color:#007ab7;text-decoration:none}
.fdx-track h1{font-size:28px;font-weight:500;margin:0 0 4px}
.fdx-track .tn{font-size:26px;font-weight:500;letter-spacing:.02em}
.fdx-track .status-big{font-size:30px;font-weight:700;text-transform:uppercase;letter-spacing:.02em;margin-top:10px}
.fdx-track .status-delivered{color:#00674f}.fdx-track .status-out{color:#4d148c}.fdx-track .status-alert{color:#b9002b}.fdx-track .status-mid{color:#4d148c}
.fdx-track .when{font-size:17px;color:#333;margin-top:2px}
.fdx-track .signed{font-size:15px;color:#58595b;margin-top:2px}
.fdx-track .routebox{display:flex;gap:0;border:1px solid #dfe0e8;border-radius:4px;overflow:hidden;margin:22px 0;flex-wrap:wrap}
.fdx-track .routebox>div{flex:1;min-width:240px;padding:16px 20px;background:#fff}
.fdx-track .routebox>div+div{border-left:1px solid #dfe0e8}
.fdx-track .routebox .lbl{font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#58595b;font-weight:700}
.fdx-track .routebox .place{font-size:19px;font-weight:600;margin-top:4px}
.fdx-track .steps{display:flex;margin:26px 0 8px}
.fdx-track .step{flex:1;text-align:center;position:relative;font-size:12px;color:#767676;padding-top:16px}
.fdx-track .step:before{content:"";position:absolute;top:5px;left:0;right:0;height:3px;background:#dfe0e8}
.fdx-track .step:first-child:before{left:50%}.fdx-track .step:last-child:before{right:50%}
.fdx-track .step .dot{position:absolute;top:0;left:50%;transform:translateX(-50%);width:13px;height:13px;border-radius:50%;background:#fff;border:3px solid #dfe0e8;z-index:1}
.fdx-track .step.done{color:#333;font-weight:600}.fdx-track .step.done:before{background:#4d148c}.fdx-track .step.done .dot{border-color:#4d148c;background:#4d148c}
.fdx-track .step.now{color:#4d148c;font-weight:700}.fdx-track .step.now .dot{border-color:#ff6200;background:#ff6200}
.fdx-track table.hist{width:100%;border-collapse:collapse;margin-top:10px;background:#fff}
.fdx-track table.hist th{text-align:left;font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#58595b;border-bottom:2px solid #dfe0e8;padding:10px 12px}
.fdx-track table.hist td{border-bottom:1px solid #eef0f4;padding:12px;font-size:15px;vertical-align:top}
.fdx-track .actions{display:flex;gap:26px;flex-wrap:wrap;margin:18px 0}
.fdx-track .actions a{color:#007ab7;font-size:15px}
.fdx-track .searchbox{max-width:640px;margin:30px 0 10px}
.fdx-track .searchbox input[type=text]{width:100%;height:56px;border:1px solid #767676;border-radius:2px;padding:0 16px;font-size:17px;font-family:inherit}
.fdx-track .pill{background:#ff6200;color:#fff;border:0;border-radius:999px;height:48px;padding:0 38px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;cursor:pointer;font-size:14px;font-family:inherit}
.fdx-track .pill:hover{background:#e05500}
.fdx-track .subform{display:flex;gap:10px;flex-wrap:wrap;align-items:end;border:1px solid #dfe0e8;background:#fff;border-radius:4px;padding:18px 20px;margin-top:22px}
.fdx-track .subform input{width:100%;height:50px;border:1px solid #767676;border-radius:2px;padding:0 14px;font-size:16px;font-family:inherit}
</style>
<div class="fdx-track">
  <div class="crumbs"><a href="/en-us/home.html">FedEx Home</a> › <a href="/portal/track">Tracking</a> › Detailed Tracking</div>

@if(! $searched)
  <h1>Track a package</h1>
  <p style="color:#58595b;max-width:640px;margin:6px 0 0">Track and manage FedEx deliveries. Enter a tracking ID to see the latest status, estimated delivery and full travel history.</p>
  <form class="searchbox" method="GET" action="/portal/track">
    <label for="tn" style="font-weight:600;display:block;margin-bottom:8px">Tracking ID</label>
    <input type="text" id="tn" name="number" value="{{ $number }}" placeholder="Tracking ID">
    <div style="margin-top:14px;display:flex;gap:16px;align-items:center;flex-wrap:wrap">
      <button class="pill" type="submit">Track</button>
      <a href="/en-us/tracking/advanced.html" style="color:#007ab7">Advanced shipment tracking</a>
    </div>
  </form>
  <p style="color:#58595b;font-size:14px;margin-top:26px">Tip: paste a tracking number here from your receipt, door tag or shipping confirmation email.</p>

@elseif($shipment)
  @php
    $statusMap = ['label_created'=>0,'picked_up'=>1,'in_transit'=>2,'out_for_delivery'=>3,'delivered'=>4,'on_hold'=>2,'exception'=>2,'returned'=>4,'cancelled'=>0];
    $stepIdx = $statusMap[$shipment->status] ?? 0;
    $stepNames = ['Label created','Picked up','In transit','Out for delivery','Delivered'];
    $statusClass = $shipment->status === 'delivered' ? 'status-delivered' : ($shipment->status === 'exception' ? 'status-alert' : ($shipment->status === 'out_for_delivery' ? 'status-out' : 'status-mid'));
    $lastEvent = $shipment->events->last();
    $signedBy = $shipment->status === 'delivered' ? ($shipment->pod_by ? ('Signed for by: ' . ($shipment->pod_by->name ?? '')) : 'Signature not required') : null;
  @endphp
  <div class="tn">{{ $shipment->tracking_number }}</div>
  <div class="status-big {{ $statusClass }}">{{ $shipment->statusLabel() }}</div>
  @if($lastEvent)
    <div class="when">{{ $lastEvent->event_at->format('l m/d/Y') }} at {{ $lastEvent->event_at->format('g:i a') }}</div>
  @elseif($shipment->estimated_delivery_at)
    <div class="when">Estimated delivery {{ $shipment->estimated_delivery_at->format('l M j, Y') }}</div>
  @endif
  @if($signedBy)<div class="signed">{{ $signedBy }}</div>@endif
  @if($shipment->hold_location_id)
    <div class="signed">Held at: {{ optional($shipment->holdLocation)->name ?? 'FedEx location' }} — bring photo ID for pickup.</div>
  @endif

  <div class="routebox">
    <div><div class="lbl">From</div><div class="place">{{ $shipment->sender_city ?: '—' }}{{ $shipment->sender_state ? ', ' . $shipment->sender_state : '' }} {{ $shipment->sender_country ?? '' }}</div><div style="color:#58595b">{{ $shipment->sender_name }}</div></div>
    <div><div class="lbl">To</div><div class="place">{{ $shipment->recipient_city ?: '—' }}{{ $shipment->recipient_state ? ', ' . $shipment->recipient_state : '' }} {{ $shipment->recipient_country ?? '' }}</div><div style="color:#58595b">{{ $shipment->recipient_name }}</div></div>
    <div><div class="lbl">Service / Estimated delivery</div><div class="place" style="font-size:16px">{{ $shipment->service->name ?? '—' }}</div><div style="color:#58595b">{{ $shipment->estimated_delivery_at?->format('M j, Y') ?? '—' }}</div></div>
  </div>

  <div class="steps" aria-label="Shipment progress">
    @foreach($stepNames as $i => $name)
      <div class="step {{ $i < $stepIdx ? 'done' : ($i === $stepIdx ? 'now' : '') }}"><span class="dot"></span>{{ $name }}</div>
    @endforeach
  </div>

  <h2 style="font-size:20px;font-weight:600;margin:26px 0 4px">Travel History</h2>
  <table class="hist">
    <thead><tr><th style="width:24%">Date / Time</th><th style="width:34%">Location</th><th>Activity</th></tr></thead>
    <tbody>
    @forelse($shipment->events->reverse() as $e)
      <tr>
        <td>{{ $e->event_at->format('m/d/Y g:i a') }}</td>
        <td>{{ $e->locationLabel() }}</td>
        <td><b>{{ $e->typeLabel() }}</b>@if($e->remark_visible)<div style="color:#58595b">{{ $e->remark_visible }}</div>@endif</td>
      </tr>
    @empty
      <tr><td colspan="3">Label created — waiting for first scan.</td></tr>
    @endforelse
    </tbody>
  </table>

  <div class="actions">
    <a href="/portal/support">Report missing package</a>
    @if($shipment->status === 'delivered')
      <a href="/portal/support">Obtain proof of delivery</a>
    @endif
    @if(\App\Models\Setting::getValue('pdf_labels_enabled', '1') === '1')
      <a href="{{ route('portal.shipments.label', $shipment) }}">Print shipping label (PDF)</a>
      <a href="{{ route('portal.shipments.receipt', $shipment) }}">Download receipt (PDF)</a>
    @endif
  </div>

  @if($shipment->delivery_instructions)
    <p style="background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:14px 18px"><b>Delivery instructions:</b> {{ $shipment->delivery_instructions }}</p>
  @endif
  @if($shipment->notes)
    <p style="background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:14px 18px"><b>Notes:</b> {{ $shipment->notes }}</p>
  @endif

  @if(\App\Models\Setting::getValue('tracking_subscriptions_enabled', '1') === '1')
  <form class="subform" method="POST" action="{{ route('portal.track.subscribe') }}">
    @csrf
    <input type="hidden" name="number" value="{{ $shipment->tracking_number }}">
    <div style="flex:1;min-width:240px">
      <label class="f" style="font-weight:600">Get email updates for this shipment</label>
      <input type="email" name="email" required placeholder="you@example.com" value="{{ auth()->user()->email ?? '' }}">
    </div>
    <button class="pill" type="submit">Subscribe</button>
  </form>
  @endif

@else
  <h1 style="font-weight:500">No results found</h1>
  <p style="font-size:17px">We couldn&rsquo;t find tracking information for <b>{{ $number }}</b>.</p>
  @if($validation && !($validation['valid'] ?? false))<p>{{ $validation['reason'] ?? 'Please check the number and try again.' }}</p>@endif
  <h2 style="font-size:19px;font-weight:600;margin-top:22px">Please check the following</h2>
  <ul style="line-height:1.7;color:#333">
    <li>Re-enter the tracking number exactly as shown on your receipt or door tag — most FedEx numbers are 12, 15, 20, 22 or 34 digits (or DT plus 12 digits).</li>
    <li>Remove spaces and hyphens, and check no digits are missing.</li>
    <li>If a label was just created, tracking details appear after the first scan — please try again shortly.</li>
    <li>Confirm with the sender that the shipment was tendered to FedEx.</li>
  </ul>
  <form class="searchbox" method="GET" action="/portal/track">
    <input type="text" name="number" value="{{ $number }}" placeholder="Tracking ID" aria-label="Tracking ID">
    <div style="margin-top:14px"><button class="pill" type="submit">Track</button></div>
  </form>
  <div class="actions">
    <a href="/portal/support">Contact Customer Support</a>
    <a href="tel:+18004633339">1.800.GoFedEx (463.3339)</a>
  </div>
@endif
</div>
@endsection
