@extends('layouts.public')
@section('title', 'Browse Services | FedEx Office')
@section('content')
<div style="max-width:1100px;margin:0 auto;padding:10px 16px 24px;font-family:FedExSans,Arial,sans-serif">
  <div style="font-size:13px;color:#58595b;margin:6px 0 14px">Home › Browse Services</div>
  <h1 style="font-size:30px;font-weight:500;margin:0 0 8px">Browse Services</h1>
  <p style="color:#58595b;max-width:720px">In-store and online services from FedEx Office — from notary and passport photos to packing, shipping and custom printing solutions.</p>

  @php
    $services = [
      ['Online Notary', 'Remote online notarization for documents, appointments available today.'],
      ['Passport Services', 'Passport photos and guidance. Walk in — no appointment needed for photos.'],
      ['Design Services', 'Work with a designer on logos, layouts and custom box design.'],
      ['Print Finishing & Protection', 'Binding, laminating, mounting and protective finishes for your prints.'],
      ['Pack & Ship', 'In-store packing services and FedEx shipping options handled by our team.'],
      ['Ship & Go', 'Drop pre-labeled packages and go — receipt provided at the counter.'],
      ['Custom Printing Solutions', 'Commercial printing solutions for businesses of every size.'],
      ['FedEx Office Onsite Solutions', 'Onsite print and mailroom support for your workplace.'],
    ];
  @endphp
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px;margin:22px 0">
    @foreach($services as [$title, $desc])
    <div class="card">
      <h3 style="margin:0 0 8px;color:#4d148c">{{ $title }}</h3>
      <p class="small" style="margin:0 0 12px">{{ $desc }}</p>
      <a href="#quote" style="color:#007ab7;font-weight:600;text-decoration:none">Get started →</a>
    </div>
    @endforeach
  </div>

  <div id="quote" style="background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:22px;max-width:760px">
    <h2 style="margin-top:0;font-size:21px">Request a service</h2>
    <p class="small">Tell us which service you need and when — we reply with availability and pricing.</p>
    <form method="POST" action="{{ route('portal.support.ticket') }}">
      @csrf
      <input type="hidden" name="subject" value="Office service request">
      <div class="frow">
        <div><label class="f">Your name *</label><input type="text" name="name" required></div>
        <div><label class="f">Email *</label><input type="email" name="email" required></div>
      </div>
      <div class="frow">
        <div><label class="f">Service</label>
          <select name="product">
            @foreach($services as [$t, $d])<option>{{ $t }}</option>@endforeach
            <option>Other service</option>
          </select></div>
        <div><label class="f">Preferred date</label><input type="date" name="deadline"></div>
      </div>
      <label class="f">Details</label>
      <textarea name="message" rows="4" required placeholder="What do you need done?"></textarea>
      <div style="margin-top:14px"><button class="btn orange" type="submit">Request service</button></div>
    </form>
  </div>
  <p style="margin-top:16px"><a href="/office/print-products" style="color:#007ab7">Explore Print, Products &amp; Design</a> · <a href="/office" style="color:#007ab7">Visit Marketplace</a></p>
</div>
@endsection
