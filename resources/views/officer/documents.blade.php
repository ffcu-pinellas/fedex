@extends('layouts.portal')
@section('title', 'Document review')
@section('content')
<h1 class="page">Document review</h1>
<p class="subtitle">Customer vault submissions and KYC requests. Approve, reject with a note, or request a new document — customers are notified in-app.</p>

<div class="card">
    <h2 style="margin-top:0">Request a document</h2>
    <form method="POST" action="{{ route('officer.documents.request') }}">
        @csrf
        <div class="frow3">
            <div><label class="f">Customer</label>
                <select name="user_id" required>@foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->name }} — {{ $c->email }}</option>@endforeach</select></div>
            <div><label class="f">Title</label><input type="text" name="title" required placeholder="e.g. Photo ID (front)"></div>
            <div><label class="f">Category</label><input type="text" name="category" value="kyc"></div>
        </div>
        <button class="btn orange sm" style="margin-top:12px">Request document</button>
    </form>
</div>

<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
    <tr><th>Document</th><th>Customer</th><th>Status</th><th>Shipment</th><th>Visibility</th><th>Review</th></tr>
    @forelse($documents as $d)
    <tr>
        <td><b>{{ $d->title }}</b><br><span class="small">{{ $d->category }} · {{ $d->created_at->format('Y-m-d H:i') }}</span></td>
        <td>{{ $d->user?->name }}<br><span class="small">{{ $d->user?->email }}</span></td>
        <td><span class="badge">{{ $d->status }}</span></td>
        <td>{{ $d->shipment?->tracking_number ?? '—' }}</td>
        <td>{{ $d->visibility }}</td>
        <td>
            @if($d->path)<a class="btn sm light" href="{{ route('portal.documents.download', $d) }}">Download</a>@endif
            <form method="POST" action="{{ route('officer.documents.review', $d) }}" style="margin-top:6px">
                @csrf
                <select name="status">
                    @foreach(['submitted', 'approved', 'rejected'] as $st)<option value="{{ $st }}" {{ $d->status === $st ? 'selected' : '' }}>{{ ucfirst($st) }}</option>@endforeach
                </select>
                <select name="visibility">
                    @foreach(['client', 'internal'] as $v)<option value="{{ $v }}" {{ $d->visibility === $v ? 'selected' : '' }}>{{ $v }}</option>@endforeach
                </select>
                <input type="text" name="review_note" value="{{ $d->review_note }}" placeholder="Note to customer" style="margin-top:6px">
                <button class="btn sm light" style="margin-top:6px">Save review</button>
            </form>
        </td>
    </tr>
    @empty<tr><td colspan="6">No documents.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $documents->links() }}</div>
@endsection
