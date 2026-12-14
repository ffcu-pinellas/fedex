@extends('layouts.portal')
@section('title', $shipment ? 'Edit Shipment' : 'Create Shipment')
@section('content')
<h1 class="page">{{ $shipment ? __('ui.admin.shipments.edit_shipment') : __('ui.common.actions.create_shipment') }}</h1>
<p class="subtitle">@if($shipment) {{ __('ui.common.fields.tracking') }} <b>{{ $shipment->tracking_number }}</b>@else {{ __('ui.admin.shipments.a_tracking_number_is_auto_assigned_from_the_se') }}@endif</p>
<p class="small">After saving, the shipment page has a <b>Documents</b> panel: download the label, receipt and tracking-summary PDFs, e-mail them to the customer, or send them to the Telegram operations chat.</p>

<form method="POST" action="{{ $shipment ? route('admin.shipments.update', $shipment) : route('admin.shipments.store') }}">
  @csrf
  @if($shipment) @method('PUT') @endif

  @unless($shipment)
  <div class="frow">
    <div><label class="f">{{ __('ui.admin.shipments.customer') }}</label>
      <select name="user_id" required>
        <option value="">— {{ __('ui.admin.shipments.select_customer') }}</option>
        @foreach($customers as $c)<option value="{{ $c->id }}" {{ old('user_id') == $c->id ? 'selected' : '' }}>{{ $c->name }} ({{ $c->email }})</option>@endforeach
      </select></div>
    <div><label class="f">Service</label>
      <select name="service_id">
        <option value="">— {{ __('ui.admin.shipments.no_service_manual') }}</option>
        @foreach($services as $sv)<option value="{{ $sv->id }}" {{ old('service_id') == $sv->id ? 'selected' : '' }}>{{ $sv->name }} ({{ $sv->tracking_format }}-digit)</option>@endforeach
      </select></div>
  </div>
  <div class="frow">
    <div><label class="f">{{ __('ui.admin.shipments.assigned_officer') }}</label>
      <select name="officer_id"><option value="">— {{ __('ui.common.fields.unassigned') }}</option>
      @foreach($officers as $o)<option value="{{ $o->id }}" {{ old('officer_id') == $o->id ? 'selected' : '' }}>{{ $o->name }}</option>@endforeach
      </select></div>
    <div></div>
  </div>
  @else
  <div class="frow">
    <div><label class="f">Status</label>
      <select name="status">@foreach($statuses as $k => $lbl)<option value="{{ $k }}" {{ $shipment->status === $k ? 'selected' : '' }}>{{ $lbl }}</option>@endforeach</select></div>
    <div><label class="f">{{ __('ui.admin.shipments.assigned_officer') }}</label>
      <select name="officer_id"><option value="">— {{ __('ui.common.fields.unassigned') }}</option>
      @foreach($officers as $o)<option value="{{ $o->id }}" {{ $shipment->officer_id == $o->id ? 'selected' : '' }}>{{ $o->name }}</option>@endforeach
      </select></div>
  </div>
  @endunless

  @php $v = fn($f) => old($f, $shipment?->{$f} ?? ''); @endphp
  <h3 style="color:var(--purple-dark)">Sender</h3>
  <div class="frow">
    <div><label class="f">{{ __('ui.common.fields.name') }}</label><input type="text" name="sender_name" value="{{ $v('sender_name') }}" required></div>
    <div><label class="f">Email</label><input type="email" name="sender_email" value="{{ $v('sender_email') }}"></div>
  </div>
  <label class="f">{{ __('ui.common.fields.address') }}</label><input type="text" name="sender_address" value="{{ $v('sender_address') }}">
  <div class="frow3">
    <div><label class="f">{{ __('ui.common.fields.city_2') }}</label><input type="text" name="sender_city" value="{{ $v('sender_city') }}"></div>
    <div><label class="f">{{ __('ui.common.fields.state') }}</label><input type="text" name="sender_state" value="{{ $v('sender_state') }}"></div>
    <div><label class="f">{{ __('ui.admin.shipments.postal_phone') }}</label><input type="text" name="sender_postal" value="{{ $v('sender_postal') }}" placeholder="{{ __('ui.common.fields.postal') }}"></div>
  </div>
  <div class="frow">
    <div><label class="f">{{ __('ui.common.shared.country_2_letter') }}</label><input type="text" name="sender_country" value="{{ $v('sender_country') ?: 'US' }}" maxlength="2"></div>
    <div><label class="f">{{ __('ui.common.fields.phone') }}</label><input type="text" name="sender_phone" value="{{ $v('sender_phone') }}"></div>
  </div>

  <h3 style="color:var(--purple-dark)">Recipient</h3>
  <div class="frow">
    <div><label class="f">{{ __('ui.common.fields.name') }}</label><input type="text" name="recipient_name" value="{{ $v('recipient_name') }}" required></div>
    <div><label class="f">Email</label><input type="email" name="recipient_email" value="{{ $v('recipient_email') }}"></div>
  </div>
  <label class="f">{{ __('ui.common.fields.address') }}</label><input type="text" name="recipient_address" value="{{ $v('recipient_address') }}">
  <div class="frow3">
    <div><label class="f">{{ __('ui.common.fields.city_2') }}</label><input type="text" name="recipient_city" value="{{ $v('recipient_city') }}"></div>
    <div><label class="f">{{ __('ui.common.fields.state') }}</label><input type="text" name="recipient_state" value="{{ $v('recipient_state') }}"></div>
    <div><label class="f">{{ __('ui.common.fields.postal') }}</label><input type="text" name="recipient_postal" value="{{ $v('recipient_postal') }}"></div>
  </div>
  <div class="frow">
    <div><label class="f">{{ __('ui.common.shared.country_2_letter') }}</label><input type="text" name="recipient_country" value="{{ $v('recipient_country') ?: 'US' }}" maxlength="2"></div>
    <div><label class="f">{{ __('ui.common.fields.phone') }}</label><input type="text" name="recipient_phone" value="{{ $v('recipient_phone') }}"></div>
  </div>

  <h3 style="color:var(--purple-dark)">{{ __('ui.common.fields.package') }}</h3>
  <div class="frow3">
    <div><label class="f">{{ __('ui.common.fields.weight_kg') }}</label><input type="number" step="0.01" min="0" name="weight_kg" value="{{ $v('weight_kg') }}" required></div>
    <div><label class="f">{{ __('ui.common.fields.packages') }}</label><input type="number" name="packages" value="{{ $v('packages') ?: 1 }}" min="1"></div>
    <div><label class="f">Declared value ($)</label><input type="number" step="0.01" min="0" name="declared_value" value="{{ $v('declared_value') }}"></div>
  </div>
  <div class="frow3">
    <div><label class="f">{{ __('ui.common.shared.length_cm') }}</label><input type="number" step="0.01" name="length_cm" value="{{ $v('length_cm') }}"></div>
    <div><label class="f">{{ __('ui.common.shared.width_cm') }}</label><input type="number" step="0.01" name="width_cm" value="{{ $v('width_cm') }}"></div>
    <div><label class="f">Height (cm) · COD ($)</label><input type="number" step="0.01" name="height_cm" value="{{ $v('height_cm') }}" placeholder="{{ __('ui.admin.shipments.height') }}"></div>
  </div>
  <label class="f">COD amount ($)</label><input type="number" step="0.01" min="0" name="cod_amount" value="{{ $v('cod_amount') }}">
  <label class="f">{{ __('ui.common.fields.notes') }}</label><textarea name="notes" rows="3">{{ $v('notes') }}</textarea>

  <button class="btn orange" style="margin-top:20px" type="submit">{{ $shipment ? __('ui.common.actions.save_changes') : __('ui.common.actions.create_shipment') }}</button>
  <a class="btn light" href="{{ $shipment ? route('admin.shipments.show', $shipment) : route('admin.shipments.index') }}">{{ __('ui.common.actions.cancel') }}</a>
</form>
@endsection
