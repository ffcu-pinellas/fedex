@extends('layouts.portal')
@section('title', 'Address Book')
@section('content')
<h1 class="page">Address Book</h1>
<p class="subtitle">Save sender/recipient addresses once — pick them in Rate &amp; Ship, import/export CSV any time.</p>

<div class="card">
    <h2 style="margin-top:0">Add address</h2>
    <form method="POST" action="{{ route('user.addresses.store') }}">
        @csrf
        <div class="frow3">
            <div><label class="f">Label *</label><input type="text" name="label" required placeholder="Home / Office / Maria"></div>
            <div><label class="f">Use as</label><select name="kind"><option value="both">Both</option><option value="sender">Sender</option><option value="recipient">Recipient</option></select></div>
            <div><label class="f">Company</label><input type="text" name="company"></div>
        </div>
        <div class="frow3">
            <div><label class="f">Contact name *</label><input type="text" name="contact_name" required></div>
            <div><label class="f">Email</label><input type="email" name="email"></div>
            <div><label class="f">Phone</label><input type="text" name="phone"></div>
        </div>
        <label class="f">Address line 1</label><input type="text" name="address_line1">
        <label class="f">Address line 2</label><input type="text" name="address_line2">
        <div class="frow3">
            <div><label class="f">City</label><input type="text" name="city"></div>
            <div><label class="f">State</label><input type="text" name="state"></div>
            <div><label class="f">Postal</label><input type="text" name="postal"></div>
        </div>
        <div class="frow">
            <div><label class="f">Country (2-letter)</label><input type="text" name="country" value="US" maxlength="2"></div>
            <div><label class="f"><input type="checkbox" name="is_default" value="1"> Default address</label></div>
        </div>
        <button class="btn orange" style="margin-top:12px">Save address</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">Import / export</h2>
    <form method="POST" action="{{ route('user.addresses.import') }}" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
        @csrf
        <div><label class="f">CSV file (label,kind,company,contact_name,email,phone,address_line1,address_line2,city,state,postal,country)</label><input type="file" name="file" accept=".csv,.txt" required></div>
        <button class="btn">Import CSV</button>
    </form>
    <p style="margin-top:10px"><a class="btn light sm" href="{{ route('user.addresses.export') }}">Export address book (CSV)</a></p>
</div>

<div class="grid">
    @forelse($addresses as $a)
    <div class="card" style="margin:0">
        <b>{{ $a->label }}</b> <span class="badge">{{ $a->kind }}</span>@if($a->is_default) <span class="badge green">Default</span>@endif
        <p style="margin:8px 0">{{ $a->summary() }}<br><span class="small">{{ $a->email }} {{ $a->phone }}</span></p>
        <form method="POST" action="{{ route('user.addresses.destroy', $a) }}" onsubmit="return confirm('Delete this address?')">@csrf @method('DELETE')<button class="btn sm light">Delete</button></form>
    </div>
    @empty<p>No saved addresses yet.</p>@endforelse
</div>
<div class="pager">{{ $addresses->links() }}</div>
@endsection
