@extends('layouts.portal')
@section('title', __('ui.common.nav.document_vault'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.document_vault') }}</h1>
<p class="subtitle">Upload customs forms, ID/KYC documents, invoices or other paperwork. Our team reviews each file; requested items appear here with a “requested” status.</p>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.user.documents.upload_a_document') }}</h2>
    <form method="POST" action="{{ route('user.documents.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="frow3">
            <div><label class="f">{{ __('ui.common.fields.title') }}</label><input type="text" name="title" required></div>
            <div><label class="f">{{ __('ui.common.fields.category') }}</label><input type="text" name="category" placeholder="{{ __('ui.user.documents.customs_kyc_invoice') }}"></div>
            <div><label class="f">{{ __('ui.user.documents.related_shipment') }}</label>
                <select name="shipment_id"><option value="">— {{ __('ui.common.fields.none') }}</option>@foreach($shipments as $s)<option value="{{ $s->id }}">{{ $s->tracking_number }}</option>@endforeach</select></div>
        </div>
        <label class="f">{{ __('ui.user.documents.file_pdf_jpg_png_doc_xls_max_10_mb') }}</label>
        <input type="file" name="file" required>
        <button class="btn orange" style="margin-top:12px">{{ __('ui.common.actions.upload') }}</button>
    </form>
</div>

<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
    <tr><th>Title</th><th>{{ __('ui.common.fields.category') }}</th><th>Status</th><th>{{ __('ui.common.shared.shipment') }}</th><th>{{ __('ui.user.documents.uploaded') }}</th><th>{{ __('ui.user.documents.review_note') }}</th><th>{{ __('ui.common.fields.actions') }}</th></tr>
    @forelse($documents as $d)
    <tr>
        <td><b>{{ $d->title }}</b></td><td>{{ $d->category }}</td>
        <td><span class="badge">{{ $d->status }}</span></td>
        <td>{{ $d->shipment?->tracking_number ?? '—' }}</td>
        <td>{{ $d->created_at->format('Y-m-d H:i') }}</td>
        <td>{{ $d->review_note ?: '—' }}</td>
        <td>
            @if($d->path)<a class="btn sm light" href="{{ route('portal.documents.download', $d) }}">{{ __('ui.common.actions.download') }}</a>@endif
            <form method="POST" action="{{ route('user.documents.destroy', $d) }}" style="display:inline" onsubmit="return confirm('{{ __('ui.user.documents.delete_this_document') }}')">@csrf @method('DELETE')<button class="btn sm light">{{ __('ui.common.actions.delete') }}</button></form>
        </td>
    </tr>
    @empty<tr><td colspan="7">{{ __('ui.user.documents.no_documents_yet') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $documents->links() }}</div>
@endsection
