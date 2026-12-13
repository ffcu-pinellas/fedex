@extends('layouts.public')
@section('title', 'All Print Products | FedEx Office')
@section('content')
<div style="max-width:1100px;margin:0 auto;padding:10px 16px 24px;font-family:FedExSans,Arial,sans-serif">
  <div style="font-size:13px;color:#58595b;margin:6px 0 14px">Home › All Print Products</div>
  <h1 style="font-size:30px;font-weight:500;margin:0 0 8px">Explore All Print Products</h1>
  <p style="color:#58595b;max-width:720px">View the wide range of customizable products you can print online, and get your project started today. Our advanced printing process provides the deepest and brightest colors that can help your business stand out.</p>

  @php
    $cats = [
      ['Banners, Signs & Posters', 'Fabric, indoor, outdoor & retractable banners; acrylic, metal and yard signs; mounted and photo posters.'],
      ['Cards, Invitations & Photo Gifts', 'Greeting & holiday cards, invitations, announcements, canvas prints, wall art and photo gifts.'],
      ['Branded Merchandise & Packaging', 'Custom apparel, promotional products, mailers, boxes, hang tags, ribbon and tissue paper.'],
      ['Business & Marketing Essentials', 'Business cards, letterhead, envelopes, brochures, flyers, postcards, menus and pocket folders.'],
      ['Document Printing', 'Copies & custom documents, manuals, presentations, resumes and certificates — full-color or black-and-white.'],
      ['Shipping & Office Supplies', 'Envelopes & mailers, mailing tubes, packing supplies, thermal labels, shipping boxes and office supplies.'],
      ['Design Ideas & Templates', 'Thousands of pre-made design templates, or create your own design online and print in a snap.'],
      ['Specialty Prints', 'Blueprints and architecture, construction & engineering prints.'],
    ];
  @endphp
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px;margin:22px 0">
    @foreach($cats as [$title, $desc])
    <div class="card">
      <h3 style="margin:0 0 8px;color:#4d148c">{{ $title }}</h3>
      <p class="small" style="margin:0 0 12px">{{ $desc }}</p>
      <a href="#quote" style="color:#007ab7;font-weight:600;text-decoration:none">Shop now →</a>
    </div>
    @endforeach
  </div>

  <div id="quote" style="background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:22px;max-width:760px">
    <h2 style="margin-top:0;font-size:21px">Start your print project</h2>
    <p class="small">Tell us what you need — our print team replies with a priced quote. Or call the team and mention this page.</p>
    <form method="POST" action="{{ route('portal.support.ticket') }}">
      @csrf
      <input type="hidden" name="subject" value="Print quote request">
      <div class="frow">
        <div><label class="f">Your name *</label><input type="text" name="name" required></div>
        <div><label class="f">Email *</label><input type="email" name="email" required></div>
      </div>
      <div class="frow">
        <div><label class="f">Product</label>
          <select name="product">
            @foreach($cats as [$t, $d])<option>{{ $t }}</option>@endforeach
            <option>Other print product</option>
          </select></div>
        <div><label class="f">Quantity / deadline</label><input type="text" name="deadline" placeholder="e.g. 500 flyers, needed Friday"></div>
      </div>
      <label class="f">Project details</label>
      <textarea name="message" rows="4" required placeholder="Size, paper, colors, finishing…"></textarea>
      <div style="margin-top:14px"><button class="btn orange" type="submit">Request a quote</button></div>
    </form>
  </div>
  <p style="margin-top:16px"><a href="/office/services" style="color:#007ab7">Browse Services</a> · <a href="/office" style="color:#007ab7">Visit Marketplace</a></p>
</div>
@endsection
