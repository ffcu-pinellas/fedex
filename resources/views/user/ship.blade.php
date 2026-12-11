@extends('layouts.portal')
@section('title', 'Rate & Ship')
@section('content')
<h1 class="page">Rate &amp; Ship</h1>
<p class="subtitle">Get an instant estimate, then create your shipment — a tracking number is assigned instantly.</p>

<div class="card">
  <h2 style="margin-top:0;color:var(--purple-dark)">1 · Get a rate</h2>
  <form method="GET" action="{{ route('portal.ship.create') }}">
    <div class="frow3">
      <div><label class="f">Service</label>
        <select name="service_id">@foreach($services as $s)<option value="{{ $s->id }}" {{ request('service_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach</select></div>
      <div><label class="f">Weight (kg)</label><input type="number" step="0.01" min="0" name="weight_kg" value="{{ request('weight_kg', '2') }}" required></div>
      <div><label class="f">Dims L×W×H (cm)</label>
        <input type="text" name="dims" value="{{ implode('×', [request('length_cm',''), request('width_cm',''), request('height_cm','')]) }}" placeholder="40 × 30 × 20" readonly style="background:#f4f4f7"><span class="small">Use dimension fields below for exact volumetric rate.</span></div>
    </div>
    <div class="frow3">
      <div><label class="f">Length (cm)</label><input type="number" step="0.01" name="length_cm" value="{{ request('length_cm') }}"></div>
      <div><label class="f">Width (cm)</label><input type="number" step="0.01" name="width_cm" value="{{ request('width_cm') }}"></div>
      <div><label class="f">Height (cm)</label><input type="number" step="0.01" name="height_cm" value="{{ request('height_cm') }}"></div>
    </div>
    <button class="btn" style="margin-top:14px" type="submit">Calculate Rate</button>
  </form>
  @if($quote !== null)
    <div class="flash-ok" style="margin-top:16px">Estimated rate: <b>${{ number_format($quote, 2) }}</b> <span class="small">(final rate confirmed on shipment creation)</span></div>
  @endif
  <div class="loc-grid" style="margin-top:16px">
    @foreach($services as $s)
    <div class="loc-card"><h3>{{ $s->name }}</h3><p class="small">{{ $s->description }}</p><p><b>${{ number_format($s->base_rate,2) }}</b> base + ${{ number_format($s->per_kg_rate,2) }}/kg · ~{{ $s->estimated_days }} day(s)</p></div>
    @endforeach
  </div>
</div>

<div class="card">
  <h2 style="margin-top:0;color:var(--purple-dark)">2 · Create shipment</h2>
  <form method="POST" action="{{ route('portal.ship.store') }}">
    @csrf
    <label class="f">Service *</label>
    <select name="service_id" required>@foreach($services as $s)<option value="{{ $s->id }}" {{ request('service_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach</select>

    <h3 style="color:var(--purple-dark)">From (you)</h3>
    <div class="frow">
      <div><label class="f">Name *</label><input type="text" name="sender_name" value="{{ old('sender_name', $user->name) }}" required></div>
      <div><label class="f">Email</label><input type="email" name="sender_email" value="{{ old('sender_email', $user->email) }}"></div>
    </div>
    <label class="f">Address</label><input type="text" name="sender_address" value="{{ old('sender_address') }}">
    <div class="frow3">
      <div><label class="f">City</label><input type="text" name="sender_city" value="{{ old('sender_city') }}"></div>
      <div><label class="f">State</label><input type="text" name="sender_state" value="{{ old('sender_state') }}"></div>
      <div><label class="f">Postal</label><input type="text" name="sender_postal" value="{{ old('sender_postal') }}"></div>
    </div>
    <div class="frow">
      <div><label class="f">Country</label><input type="text" name="sender_country" value="{{ old('sender_country', 'US') }}" maxlength="2"></div>
      <div><label class="f">Phone</label><input type="text" name="sender_phone" value="{{ old('sender_phone', $user->phone) }}"></div>
    </div>

    <h3 style="color:var(--purple-dark)">To (recipient)</h3>
    <div class="frow">
      <div><label class="f">Name *</label><input type="text" name="recipient_name" value="{{ old('recipient_name') }}" required></div>
      <div><label class="f">Email</label><input type="email" name="recipient_email" value="{{ old('recipient_email') }}"></div>
    </div>
    <label class="f">Address</label><input type="text" name="recipient_address" value="{{ old('recipient_address') }}">
    <div class="frow3">
      <div><label class="f">City</label><input type="text" name="recipient_city" value="{{ old('recipient_city') }}"></div>
      <div><label class="f">State</label><input type="text" name="recipient_state" value="{{ old('recipient_state') }}"></div>
      <div><label class="f">Postal</label><input type="text" name="recipient_postal" value="{{ old('recipient_postal') }}"></div>
    </div>
    <div class="frow">
      <div><label class="f">Country</label><input type="text" name="recipient_country" value="{{ old('recipient_country', 'US') }}" maxlength="2"></div>
      <div><label class="f">Phone</label><input type="text" name="recipient_phone" value="{{ old('recipient_phone') }}"></div>
    </div>

    <h3 style="color:var(--purple-dark)">Package</h3>
    <div class="frow3">
      <div><label class="f">Weight (kg) *</label><input type="number" step="0.01" min="0.01" name="weight_kg" value="{{ old('weight_kg', request('weight_kg')) }}" required></div>
      <div><label class="f">Packages</label><input type="number" name="packages" value="{{ old('packages', 1) }}" min="1"></div>
      <div><label class="f">Declared value ($)</label><input type="number" step="0.01" name="declared_value" value="{{ old('declared_value') }}"></div>
    </div>
    <div class="frow3">
      <div><label class="f">Length (cm)</label><input type="number" step="0.01" name="length_cm" value="{{ old('length_cm', request('length_cm')) }}"></div>
      <div><label class="f">Width (cm)</label><input type="number" step="0.01" name="width_cm" value="{{ old('width_cm', request('width_cm')) }}"></div>
      <div><label class="f">Height (cm)</label><input type="number" step="0.01" name="height_cm" value="{{ old('height_cm', request('height_cm')) }}"></div>
    </div>
    <label class="f">Notes for our team</label><textarea name="notes" rows="2">{{ old('notes') }}</textarea>
    <button class="btn orange" style="margin-top:18px" type="submit">Create Shipment &amp; Get Tracking Number</button>
  </form>
</div>
@endsection
