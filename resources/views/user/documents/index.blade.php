@extends('layouts.portal')
@section('title', __('ui.common.nav.document_vault'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('ui.common.nav.document_vault') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('ui.user.documents.intro') }}</p>
  </div>
</div>

<div class="card">
    <div class="card-title"><h2>{{ __('ui.user.documents.upload_a_document') }}</h2></div>
    <form method="POST" action="{{ route('user.documents.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="frow3">
            <div><label class="f" for="doc-title">{{ __('ui.common.fields.title') }}</label><input id="doc-title" type="text" name="title" required></div>
            <div><label class="f" for="doc-category">{{ __('ui.common.fields.category') }}</label><input id="doc-category" type="text" name="category" placeholder="{{ __('ui.user.documents.customs_kyc_invoice') }}"></div>
            <div><label class="f" for="doc-shipment">{{ __('ui.user.documents.related_shipment') }}</label>
                <select id="doc-shipment" name="shipment_id"><option value="">— {{ __('ui.common.fields.none') }}</option>@foreach($shipments as $s)<option value="{{ $s->id }}">{{ $s->tracking_number }}</option>@endforeach</select></div>
        </div>
        <label class="f" for="doc-file">{{ __('ui.user.documents.file_pdf_jpg_png_doc_xls_max_10_mb') }}</label>
        <input id="doc-file" type="file" name="file" required>
        <button class="btn orange" style="margin-top:14px">{{ __('ui.common.actions.upload') }}</button>
    </form>
</div>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('ui.common.fields.title') }}</th>
          <th>{{ __('ui.common.fields.category') }}</th>
          <th>{{ __('fedex.status') }}</th>
          <th>{{ __('ui.common.shared.shipment') }}</th>
          <th>{{ __('ui.user.documents.uploaded') }}</th>
          <th>{{ __('ui.user.documents.review_note') }}</th>
          <th class="actions">{{ __('ui.common.fields.actions') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($documents as $d)
        <tr>
          <td><b>{{ $d->title }}</b></td>
          <td>{{ $d->category }}</td>
          <td><span class="badge {{ $d->status === 'approved' ? 'green' : ($d->status === 'rejected' ? 'red' : 'blue') }}">{{ ucwords(str_replace('_', ' ', $d->status)) }}</span></td>
          <td>{{ $d->shipment?->tracking_number ?? '—' }}</td>
          <td class="small">{{ $d->created_at->format('M j, Y H:i') }}</td>
          <td class="small">{{ $d->review_note ?: '—' }}</td>
          <td class="actions">
              @if($d->path)<a class="btn sm light" href="{{ route('portal.documents.download', $d) }}">{{ __('ui.common.actions.download') }}</a>@endif
              <form method="POST" action="{{ route('user.documents.destroy', $d) }}" style="display:inline" onsubmit="return confirm('{{ __('ui.user.documents.delete_this_document') }}')">@csrf @method('DELETE')<button class="btn sm light">{{ __('ui.common.actions.delete') }}</button></form>
          </td>
        </tr>
      @empty
        <tr><td colspan="7"><div class="empty-state"><p style="margin:0">{{ __('ui.user.documents.no_documents_yet') }}</p></div></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $documents->links() }}</div>
@endsection
