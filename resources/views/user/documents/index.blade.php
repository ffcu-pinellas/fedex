@extends('layouts.portal')
@section('title', 'Document vault')
@section('content')
<h1 class="page">Document vault</h1>
<p class="subtitle">Upload customs forms, ID/KYC documents, invoices or other paperwork. Our team reviews each file; requested items appear here with a “requested” status.</p>

<div class="card">
    <h2 style="margin-top:0">Upload a document</h2>
    <form method="POST" action="{{ route('user.documents.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="frow3">
            <div><label class="f">Title *</label><input type="text" name="title" required></div>
            <div><label class="f">Category</label><input type="text" name="category" placeholder="customs / kyc / invoice"></div>
            <div><label class="f">Related shipment</label>
                <select name="shipment_id"><option value="">— None —</option>@foreach($shipments as $s)<option value="{{ $s->id }}">{{ $s->tracking_number }}</option>@endforeach</select></div>
        </div>
        <label class="f">File (PDF, JPG, PNG, DOC, XLS — max 10 MB)</label>
        <input type="file" name="file" required>
        <button class="btn orange" style="margin-top:12px">Upload</button>
    </form>
</div>

<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
    <tr><th>Title</th><th>Category</th><th>Status</th><th>Shipment</th><th>Uploaded</th><th>Review note</th><th>Actions</th></tr>
    @forelse($documents as $d)
    <tr>
        <td><b>{{ $d->title }}</b></td><td>{{ $d->category }}</td>
        <td><span class="badge">{{ $d->status }}</span></td>
        <td>{{ $d->shipment?->tracking_number ?? '—' }}</td>
        <td>{{ $d->created_at->format('Y-m-d H:i') }}</td>
        <td>{{ $d->review_note ?: '—' }}</td>
        <td>
            @if($d->path)<a class="btn sm light" href="{{ route('portal.documents.download', $d) }}">Download</a>@endif
            <form method="POST" action="{{ route('user.documents.destroy', $d) }}" style="display:inline" onsubmit="return confirm('Delete this document?')">@csrf @method('DELETE')<button class="btn sm light">Delete</button></form>
        </td>
    </tr>
    @empty<tr><td colspan="7">No documents yet.</td></tr>@endforelse
</table>
</div>
<div class="pager">{{ $documents->links() }}</div>
@endsection
