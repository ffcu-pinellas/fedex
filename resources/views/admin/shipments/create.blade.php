@extends('layouts.portal')
@section('title', $shipment ? 'Edit Shipment' : 'Create Shipment')
@section('content')
<h1 class="page">{{ $shipment ? 'Edit Shipment' : 'Create Shipment' }}</h1>
<p class="subtitle">@if($shipment) Tracking <b>{{ $shipment->tracking_number }}</b>@else A tracking number is auto-assigned from the selected service format.@endif</p>

<form method="POST" action="{{ $shipment ? route('admin.shipments.update', $shipment) : route('admin.shipments.store') }}">
  @csrf
  @if($shipment) @method('PUT') @endif

  @unless($shipment)
  <div class="frow">
    <div><label class="f">Customer *</label>
      <select name="user_id" required>
        <option value="">— Select customer —</option>
        @foreach($customers as $c)<option value="{{ $c->id }}" {{ old('user_id') == $c->id ? 'selected' : '' }}>{{ $c->name }} ({{ $c->email }})</option>@endforeach
      </select></div>
    <div><label class="f">Service</label>
      <select name="service_id">
        <option value="">— No service / manual —</option>
        @foreach($services as $sv)<option value="{{ $sv->id }}" {{ old('service_id') == $sv->id ? 'selected' : '' }}>{{ $sv->name }} ({{ $sv->tracking_format }}-digit)</option>@endforeach
      </select></div>
  </div>
  <div class="frow">
    <div><label class="f">Assigned officer</label>
      <select name="officer_id"><option value="">— Unassigned —</option>
      @foreach($officers as $o)<option value="{{ $o->id }}" {{ old('officer_id') == $o->id ? 'selected' : '' }}>{{ $o->name }}</option>@endforeach
      </select></div>
    <div></div>
  </div>
  @else
  <div class="frow">
    <div><label class="f">Status</label>
      <select name="status">@foreach($statuses as $k => $lbl)<option value="{{ $k }}" {{ $shipment->status === $k ? 'selected' : '' }}>{{ $lbl }}</option>@endforeach</select></div>
    <div><label class="f">Assigned officer</label>
      <select name="officer_id"><option value="">— Unassigned —</option>
      @foreach($officers as $o)<option value="{{ $o->id }}" {{ $shipment->officer_id == $o->id ? 'selected' : '' }}>{{ $o->name }}</option>@endforeach
      </select></div>
  </div>
  @endunless

  @php $v = fn($f) => old($f, $shipment?->{$f} ?? ''); @endphp
  <h3 style="color:var(--purple-dark)">Sender</h3>
  <div class="frow">
    <div><label class="f">Name *</label><input type="text" name="sender_name" value="{{ $v('sender_name') }}" required></div>
    <div><label class="f">Email</label><input type="email" name="sender_email" value="{{ $v('sender_email') }}"></div>
  </div>
  <label class="f">Address</label><input type="text" name="sender_address" value="{{ $v('sender_address') }}">
  <div class="frow3">
    <div><label class="f">City</label><input type="text" name="sender_city" value="{{ $v('sender_city') }}"></div>
    <div><label class="f">State</label><input type="text" name="sender_state" value="{{ $v('sender_state') }}"></div>
    <div><label class="f">Postal / Phone</label><input type="text" name="sender_postal" value="{{ $v('sender_postal') }}" placeholder="Postal"></div>
  </div>
  <div class="frow">
    <div><label class="f">Country (2-letter)</label><input type="text" name="sender_country" value="{{ $v('sender_country') ?: 'US' }}" maxlength="2"></div>
    <div><label class="f">Phone</label><input type="text" name="sender_phone" value="{{ $v('sender_phone') }}"></div>
  </div>

  <h3 style="color:var(--purple-dark)">Recipient</h3>
  <div class="frow">
    <div><label class="f">Name *</label><input type="text" name="recipient_name" value="{{ $v('recipient_name') }}" required></div>
    <div><label class="f">Email</label><input type="email" name="recipient_email" value="{{ $v('recipient_email') }}"></div>
  </div>
  <label class="f">Address</label><input type="text" name="recipient_address" value="{{ $v('recipient_address') }}">
  <div class="frow3">
    <div><label class="f">City</label><input type="text" name="recipient_city" value="{{ $v('recipient_city') }}"></div>
    <div><label class="f">State</label><input type="text" name="recipient_state" value="{{ $v('recipient_state') }}"></div>
    <div><label class="f">Postal</label><input type="text" name="recipient_postal" value="{{ $v('recipient_postal') }}"></div>
  </div>
  <div class="frow">
    <div><label class="f">Country (2-letter)</label><input type="text" name="recipient_country" value="{{ $v('recipient_country') ?: 'US' }}" maxlength="2"></div>
    <div><label class="f">Phone</label><input type="text" name="recipient_phone" value="{{ $v('recipient_phone') }}"></div>
  </div>

  <h3 style="color:var(--purple-dark)">Package</h3>
  <div class="frow3">
    <div><label class="f">Weight (kg) *</label><input type="number" step="0.01" min="0" name="weight_kg" value="{{ $v('weight_kg') }}" required></div>
    <div><label class="f">Packages</label><input type="number" name="packages" value="{{ $v('packages') ?: 1 }}" min="1"></div>
    <div><label class="f">Declared value ($)</label><input type="number" step="0.01" min="0" name="declared_value" value="{{ $v('declared_value') }}"></div>
  </div>
  <div class="frow3">
    <div><label class="f">Length (cm)</label><input type="number" step="0.01" name="length_cm" value="{{ $v('length_cm') }}"></div>
    <div><label class="f">Width (cm)</label><input type="number" step="0.01" name="width_cm" value="{{ $v('width_cm') }}"></div>
    <div><label class="f">Height (cm) · COD ($)</label><input type="number" step="0.01" name="height_cm" value="{{ $v('height_cm') }}" placeholder="Height"></div>
  </div>
  <label class="f">COD amount ($)</label><input type="number" step="0.01" min="0" name="cod_amount" value="{{ $v('cod_amount') }}">
  <label class="f">Notes</label><textarea name="notes" rows="3">{{ $v('notes') }}</textarea>

  <button class="btn orange" style="margin-top:20px" type="submit">{{ $shipment ? 'Save Changes' : 'Create Shipment' }}</button>
  <a class="btn light" href="{{ $shipment ? route('admin.shipments.show', $shipment) : route('admin.shipments.index') }}">Cancel</a>
</form>
@endsection
