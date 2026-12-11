@extends('layouts.portal')
@section('title', 'Rate & Ship')
@section('content')
<h1 class="page">Rate &amp; Ship</h1>
<p class="subtitle">Three steps: package &amp; service, addresses, then review. Your tracking number is assigned as soon as you create the shipment.</p>

<form id="ship-form" method="POST" action="{{ route('portal.ship.store') }}">
  @csrf

  <div class="ship-steps" role="list" aria-label="Shipping steps">
    <div class="ship-step active" data-step-dot="1"><span class="ship-dot">1</span> Package &amp; service</div>
    <div class="ship-step" data-step-dot="2"><span class="ship-dot">2</span> From &amp; to</div>
    <div class="ship-step" data-step-dot="3"><span class="ship-dot">3</span> Review &amp; create</div>
  </div>

  {{-- Step 1 --}}
  <div class="card ship-panel" data-panel="1">
    <h2 style="margin-top:0">Package &amp; service</h2>
    <label class="f">Service *</label>
    <select name="service_id" id="service_id" required>
      @foreach($services as $s)
      <option value="{{ $s->id }}" {{ old('service_id', request('service_id')) == $s->id ? 'selected' : '' }}>{{ $s->name }} — ${{ number_format($s->base_rate, 2) }} base + ${{ number_format($s->per_kg_rate, 2) }}/kg · ~{{ $s->estimated_days }} day(s)</option>
      @endforeach
    </select>

    <div class="frow3" style="margin-top:14px">
      <div><label class="f">Weight (kg) *</label><input type="number" id="weight_kg" step="0.01" min="0.01" name="weight_kg" value="{{ old('weight_kg', request('weight_kg', '2')) }}" required></div>
      <div><label class="f">Packages</label><input type="number" id="packages" name="packages" value="{{ old('packages', 1) }}" min="1" max="100"></div>
      <div><label class="f">Declared value ($)</label><input type="number" step="0.01" name="declared_value" value="{{ old('declared_value') }}"></div>
    </div>
    <div class="frow3">
      <div><label class="f">Length (cm)</label><input type="number" step="0.01" name="length_cm" value="{{ old('length_cm', request('length_cm')) }}"></div>
      <div><label class="f">Width (cm)</label><input type="number" step="0.01" name="width_cm" value="{{ old('width_cm', request('width_cm')) }}"></div>
      <div><label class="f">Height (cm)</label><input type="number" step="0.01" name="height_cm" value="{{ old('height_cm', request('height_cm')) }}"></div>
    </div>
    <p class="small">Dimensions are used for the volumetric rate when they produce a higher chargeable weight.</p>

    <div id="quoteBox" class="flash-ok" style="margin-top:16px;display:none">Estimated rate: <b id="quoteAmount"></b> <span class="small" id="quoteNote"></span></div>
    @if($quote !== null)
    <div class="flash-ok" style="margin-top:16px" id="serverQuote">Estimated rate: <b>${{ number_format($quote, 2) }}</b> <span class="small">(final rate confirmed on shipment creation)</span></div>
    @endif

    <div style="display:flex;justify-content:flex-end;margin-top:20px">
      <button type="button" class="btn orange" data-next="2">Continue</button>
    </div>
  </div>

  {{-- Step 2 --}}
  <div class="card ship-panel" data-panel="2" hidden>
    <h2 style="margin-top:0">From &amp; to</h2>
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

    <h3 style="color:var(--purple-dark);margin-top:22px">To (recipient)</h3>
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

    <div style="display:flex;justify-content:space-between;margin-top:20px">
      <button type="button" class="btn light" data-back="1">Back</button>
      <button type="button" class="btn orange" data-next="3">Continue</button>
    </div>
  </div>

  {{-- Step 3 --}}
  <div class="card ship-panel" data-panel="3" hidden>
    <h2 style="margin-top:0">Review &amp; create</h2>
    <div id="reviewBox" class="review-box"></div>
    <label class="f" style="margin-top:16px">Notes for our team</label>
    <textarea name="notes" rows="2">{{ old('notes') }}</textarea>
    <div style="display:flex;justify-content:space-between;margin-top:20px">
      <button type="button" class="btn light" data-back="2">Back</button>
      <button type="submit" class="btn orange">Create Shipment &amp; Get Tracking Number</button>
    </div>
  </div>
</form>

<style>
.ship-steps{display:flex;gap:0;margin:0 0 22px;max-width:720px}
.ship-step{flex:1;display:flex;align-items:center;gap:9px;font-weight:600;color:#767676;font-size:15px;padding-bottom:10px;border-bottom:3px solid #dfe0e8}
.ship-step.active{color:var(--purple);border-bottom-color:var(--purple)}
.ship-step.done{color:var(--purple-dark);border-bottom-color:var(--orange)}
.ship-dot{width:26px;height:26px;border-radius:50%;background:#e8e8ee;color:#58595b;display:inline-flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0}
.ship-step.active .ship-dot{background:var(--purple);color:#fff}
.ship-step.done .ship-dot{background:var(--orange);color:#fff}
</style>

<script>
(function () {
  var form = document.getElementById('ship-form');
  var panels = form.querySelectorAll('.ship-panel');
  var dots = document.querySelectorAll('[data-step-dot]');
  var current = 1;
  var quoteTimer = null;

  function showStep(n) {
    current = n;
    panels.forEach(function (p) { p.hidden = parseInt(p.getAttribute('data-panel'), 10) !== n; });
    dots.forEach(function (d) {
      var s = parseInt(d.getAttribute('data-step-dot'), 10);
      d.classList.toggle('active', s === n);
      d.classList.toggle('done', s < n);
      d.querySelector('.ship-dot').textContent = s < n ? '✓' : String(s);
    });
    if (n === 3) buildReview();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function panelValid(n) {
    var panel = form.querySelector('[data-panel="' + n + '"]');
    var ok = true;
    panel.querySelectorAll('[required]').forEach(function (el) {
      if (!el.value.trim()) { ok = false; el.style.borderColor = '#b9002b'; }
      else { el.style.borderColor = ''; }
    });
    return ok;
  }

  form.querySelectorAll('[data-next]').forEach(function (b) {
    b.addEventListener('click', function () {
      var next = parseInt(b.getAttribute('data-next'), 10);
      if (panelValid(current)) showStep(next);
      else form.querySelector('[data-panel="' + current + '"] [required]').focus();
    });
  });
  form.querySelectorAll('[data-back]').forEach(function (b) {
    b.addEventListener('click', function () { showStep(parseInt(b.getAttribute('data-back'), 10)); });
  });

  function field(name) { var el = form.querySelector('[name="' + name + '"]'); return el ? el.value.trim() : ''; }
  function addr(prefix) {
    return [field(prefix + '_name'), field(prefix + '_address'), field(prefix + '_city'), field(prefix + '_state'), field(prefix + '_postal'), field(prefix + '_country')].filter(Boolean).join(', ');
  }
  function buildReview() {
    var svc = form.querySelector('#service_id');
    var svcText = svc.options[svc.selectedIndex] ? svc.options[svc.selectedIndex].textContent : '';
    var html = '<p style="margin:0 0 8px"><b>Service:</b> ' + svcText + '</p>' +
      '<p style="margin:0 0 8px"><b>Package:</b> ' + field('weight_kg') + ' kg, ' + (field('packages') || '1') + ' package(s)' +
      (field('length_cm') ? ' · ' + field('length_cm') + ' × ' + field('width_cm') + ' × ' + field('height_cm') + ' cm' : '') + '</p>' +
      '<p style="margin:0 0 8px"><b>From:</b> ' + addr('sender') + '</p>' +
      '<p style="margin:0"><b>To:</b> ' + addr('recipient') + '</p>';
    var amt = document.getElementById('quoteAmount').textContent;
    if (amt) html += '<p style="margin:12px 0 0"><b>Estimated rate:</b> ' + amt + '</p>';
    document.getElementById('reviewBox').innerHTML = html;
  }

  function fetchQuote() {
    var svc = document.getElementById('service_id').value;
    var w = document.getElementById('weight_kg').value;
    if (!svc || !w || parseFloat(w) <= 0) return;
    var qs = new URLSearchParams({
      service_id: svc, weight_kg: w, packages: document.getElementById('packages').value || '1',
      length_cm: field('length_cm'), width_cm: field('width_cm'), height_cm: field('height_cm')
    });
    fetch('{{ route("portal.ship.quote") }}?' + qs.toString(), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.formatted) {
          document.getElementById('quoteAmount').textContent = j.formatted;
          document.getElementById('quoteNote').textContent = j.service + ' · ~' + j.estimated_days + ' day(s) · final rate confirmed on creation';
          document.getElementById('quoteBox').style.display = 'block';
          var sq = document.getElementById('serverQuote');
          if (sq) sq.style.display = 'none';
        }
      }).catch(function () {});
  }
  ['service_id', 'weight_kg', 'packages', 'length_cm', 'width_cm', 'height_cm'].forEach(function (name) {
    var el = form.querySelector('[name="' + name + '"]');
    if (el) el.addEventListener('input', function () { clearTimeout(quoteTimer); quoteTimer = setTimeout(fetchQuote, 450); });
    if (el) el.addEventListener('change', fetchQuote);
  });
  fetchQuote();
  showStep(1);
})();
</script>
@endsection
