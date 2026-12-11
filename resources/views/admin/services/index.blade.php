@extends('layouts.portal')
@section('title', 'Services & Rates')
@section('content')
<h1 class="page">Services &amp; Rates</h1>
<p class="subtitle">Service catalogue drives Rate &amp; Ship quotes and tracking-number formats.</p>

<div class="card">
  <h2 style="margin-top:0">Add service</h2>
  <form method="POST" action="{{ route('admin.services.store') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">Code</label><input type="text" name="code" required placeholder="PO"></div>
      <div><label class="f">Name</label><input type="text" name="name" required></div>
      <div><label class="f">Est. days</label><input type="number" name="estimated_days" value="2" min="1" required></div>
    </div>
    <div class="frow3">
      <div><label class="f">Base rate ($)</label><input type="number" step="0.01" name="base_rate" value="0" required></div>
      <div><label class="f">Per kg ($)</label><input type="number" step="0.01" name="per_kg_rate" value="0" required></div>
      <div><label class="f">Tracking format</label><select name="tracking_format">@foreach(['12','15','20','22','34','DT'] as $f)<option>{{ $f }}</option>@endforeach</select></div>
    </div>
    <label class="f">Description</label><textarea name="description" rows="2"></textarea>
    <label style="display:block;margin:12px 0"><input type="checkbox" name="is_active" value="1" checked> Active</label>
    <button class="btn orange" type="submit">Add Service</button>
  </form>
</div>

@foreach($services as $s)
<details class="editbox">
  <summary>{{ $s->code }} — {{ $s->name }} · ${{ number_format($s->base_rate,2) }} + ${{ number_format($s->per_kg_rate,2) }}/kg · {{ $s->estimated_days }}d · {{ $s->tracking_format }}-digit {{ $s->is_active ? '' : '(inactive)' }}</summary>
  <form method="POST" action="{{ route('admin.services.update', $s) }}">
    @csrf @method('PUT')
    <div class="frow3">
      <div><label class="f">Code</label><input type="text" name="code" value="{{ $s->code }}" required></div>
      <div><label class="f">Name</label><input type="text" name="name" value="{{ $s->name }}" required></div>
      <div><label class="f">Est. days</label><input type="number" name="estimated_days" value="{{ $s->estimated_days }}" min="1" required></div>
    </div>
    <div class="frow3">
      <div><label class="f">Base rate</label><input type="number" step="0.01" name="base_rate" value="{{ $s->base_rate }}" required></div>
      <div><label class="f">Per kg</label><input type="number" step="0.01" name="per_kg_rate" value="{{ $s->per_kg_rate }}" required></div>
      <div><label class="f">Tracking format</label><select name="tracking_format">@foreach(['12','15','20','22','34','DT'] as $f)<option {{ $s->tracking_format === $f ? 'selected' : '' }}>{{ $f }}</option>@endforeach</select></div>
    </div>
    <label class="f">Description</label><textarea name="description" rows="2">{{ $s->description }}</textarea>
    <label style="display:block;margin:12px 0"><input type="checkbox" name="is_active" value="1" {{ $s->is_active ? 'checked' : '' }}> Active</label>
    <button class="btn sm" type="submit">Save</button>
  </form>
  <form method="POST" action="{{ route('admin.services.destroy', $s) }}" style="margin-top:8px" onsubmit="return confirm('Deactivate this service?')">@csrf @method('DELETE')<button class="btn sm danger" type="submit">Deactivate</button></form>
</details>
@endforeach
@endsection
