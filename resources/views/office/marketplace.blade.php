@extends('layouts.public')
@section('title', 'FedEx Office | Marketplace')
@section('content')
<div style="font-family:FedExSans,Arial,sans-serif">
  <div style="background:linear-gradient(135deg,#4d148c,#2b0b59);color:#fff;padding:44px 22px">
    <div style="max-width:1100px;margin:0 auto">
      <div style="font-size:13px;opacity:.85;margin-bottom:10px">FedEx Office Marketplace</div>
      <h1 style="font-size:36px;font-weight:600;margin:0 0 10px">Print, pack, ship — all in one place</h1>
      <p style="max-width:620px;margin:0 0 20px;opacity:.92">Design and print products online, browse in-store services, and shop shipping supplies. Pick up at a FedEx Office location or ship to an address.</p>
      <a href="/office/print-products" class="btn orange" style="display:inline-block;text-decoration:none;margin-right:10px">Explore Print Products</a>
      <a href="/office/services" class="btn" style="display:inline-block;text-decoration:none;background:#fff;color:#4d148c">Browse Services</a>
    </div>
  </div>

  <div style="max-width:1100px;margin:0 auto;padding:24px 16px">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px">
      <div class="card" style="border-top:4px solid #ff6200"><h3 style="margin-top:0;color:#4d148c">Save $20 on a print order of $100 or more</h3><p class="small">Use code <b>TIE201</b> at checkout. Details apply to print products.</p></div>
      <div class="card" style="border-top:4px solid #ff6200"><h3 style="margin-top:0;color:#4d148c">Save $30 on a print order of $150 or more</h3><p class="small">Use code <b>TIE315</b> at checkout. Details apply to print products.</p></div>
      <div class="card" style="border-top:4px solid #ff6200"><h3 style="margin-top:0;color:#4d148c">See products up close</h3><p class="small">Get the Print Sample Kit and feel the paper, finishes and colors before you order big.</p><a href="/office/print-products#quote" style="color:#007ab7;font-weight:600">Get kit →</a></div>
    </div>

    <h2 style="font-size:24px;font-weight:600;margin:32px 0 14px">Shop by category</h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
      @foreach([['Banners, Signs & Posters','/office/print-products'],['Cards, Invitations & Photo Gifts','/office/print-products'],['Branded Merchandise & Packaging','/office/print-products'],['Business Cards & Marketing','/office/print-products'],['Pack & Ship Services','/office/services'],['Shipping Supplies','/office/print-products']] as [$t,$u])
      <a href="{{ $u }}" style="text-decoration:none"><div class="card" style="height:100%"><b style="color:#4d148c">{{ $t }}</b><div class="small" style="margin-top:6px">Shop now →</div></div></a>
      @endforeach
    </div>

    <div style="background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:22px;margin-top:30px;display:flex;gap:20px;flex-wrap:wrap;align-items:center">
      <div style="flex:1;min-width:260px"><b style="font-size:18px">Become a Print Preferred member</b><p class="small" style="margin:6px 0 0">Start saving on every print order and get offers by email.</p></div>
      <a href="/office/print-products#quote" class="btn orange" style="text-decoration:none">Apply now</a>
    </div>
    <p style="margin-top:18px"><a href="/portal/locations" style="color:#007ab7">Find a FedEx Office location</a> · <a href="/portal/support" style="color:#007ab7">Customer Support</a></p>
  </div>
</div>
@endsection
