@extends('layouts.public')
@section('title', 'File a Claim | FedEx')
@section('content')
<div style="max-width:820px;margin:0 auto;padding:10px 16px 24px;font-family:FedExSans,Arial,sans-serif">
  <h1 style="font-size:30px;font-weight:500;margin:0 0 8px">File a Claim</h1>
  <p style="color:#58595b">Tell us what happened with your shipment — delay, damage, loss or missing item — and we&rsquo;ll open a claim right away. You&rsquo;ll get a claim number (CL-…) and email updates as we work on it.</p>
  @if($errors->any())<div class="flash-err"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
  <div class="card">
    <form method="POST" action="{{ route('portal.claims.store') }}">
      @csrf
      <div class="frow">
        <div><label class="f">Full name *</label><input type="text" name="name" value="{{ old('name', $user->name ?? '') }}" required></div>
        <div><label class="f">Email *</label><input type="email" name="email" value="{{ old('email', $user->email ?? '') }}" required></div>
      </div>
      <div class="frow">
        <div><label class="f">Tracking number</label><input type="text" name="tracking_number" value="{{ old('tracking_number', $tracking) }}"></div>
        <div><label class="f">Claim amount ($) — if known</label><input type="number" step="0.01" min="0" name="amount" value="{{ old('amount') }}"></div>
      </div>
      <label class="f">What happened? *</label>
      <select name="type" required>
        @foreach(\App\Models\Claim::TYPES as $code => $label)<option value="{{ $code }}" {{ old('type') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
      </select>
      <label class="f">Subject *</label>
      <input type="text" name="subject" value="{{ old('subject') }}" required placeholder="e.g. Package arrived damaged">
      <label class="f">Details *</label>
      <textarea name="description" rows="6" required placeholder="When did it happen, what was in the package, and what is the damage or loss?">{{ old('description') }}</textarea>
      <div style="margin-top:16px"><button class="btn orange" type="submit">Submit claim</button></div>
    </form>
  </div>
  @auth<p style="margin-top:16px"><a href="{{ route('user.claims.index') }}" style="color:#007ab7">View your claims in your account</a></p>@endauth
</div>
@endsection
