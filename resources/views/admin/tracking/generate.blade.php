@extends('layouts.portal')
@section('title', 'Generate Tracking Numbers')
@section('content')
<h1 class="page">Generate Tracking Numbers</h1>
<p class="subtitle">Generate numbers in bulk, or add a single custom number. You choose the initial status for every number you create.</p>

<div class="card">
  <h2 style="margin-top:0">Bulk generation</h2>
  <form method="POST" action="{{ route('admin.tracking.store') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">Format</label>
        <select name="format" required>
          @foreach($formats as $code => $meta)<option value="{{ $code }}">{{ $meta['label'] }}</option>@endforeach
        </select></div>
      <div><label class="f">Count (1–500)</label><input type="number" name="count" value="10" min="1" max="500" required></div>
      <div><label class="f">Service (optional)</label>
        <select name="service_code"><option value="">— None —</option>
        @foreach($services as $s)<option value="{{ $s->code }}">{{ $s->code }} — {{ $s->name }}</option>@endforeach
        </select></div>
      <div><label class="f">Initial status</label>
        <select name="status">
          <option value="available" selected>available</option>
          <option value="assigned">assigned</option>
          <option value="used">used</option>
        </select></div>
    </div>
    <button class="btn orange" style="margin-top:18px" type="submit">Generate</button>
  </form>
</div>

<div class="card">
  <h2 style="margin-top:0">Add a single custom tracking number</h2>
  <form method="POST" action="{{ route('admin.tracking.manual') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">Tracking number *</label><input type="text" name="number" required placeholder="e.g. 123456789012"></div>
      <div><label class="f">Service code (optional)</label><input type="text" name="service_code" placeholder="PO / GD …"></div>
      <div><label class="f">Status *</label>
        <select name="status" required>
          @foreach($statuses as $st)<option value="{{ $st }}" {{ $st === 'available' ? 'selected' : '' }}>{{ $st }}</option>@endforeach
        </select></div>
    </div>
    <p class="small">Enter any custom number in a valid FedEx format (12/15/20/22/34 digits, or DT + 12 digits). The check digit is verified before saving — mistyped numbers are rejected. Setting status to invalid/void blocks public tracking for that number.</p>
    <button class="btn" type="submit">Add Number</button>
  </form>
</div>
@endsection
