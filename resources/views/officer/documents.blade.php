@extends('layouts.portal')
@section('title', __('ui.common.nav.document_review'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.document_review') }}</h1>
<p class="subtitle">{{ __('ui.staff.officer.customer_vault_submissions_and_kyc_requests_ap') }}</p>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.common.actions.request_a_document') }}</h2>
    <form method="POST" action="{{ route('officer.documents.request') }}">
        @csrf
        <div class="frow3">
            <div><label class="f">Customer</label>
                <select name="user_id" required>@foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->name }} — {{ $c->email }}</option>@endforeach</select></div>
            <div><label class="f">Title</label><input type="text" name="title" required placeholder="{{ __('ui.staff.officer.e_g_photo_id_front') }}"></div>
            <div><label class="f">{{ __('ui.common.fields.category') }}</label><input type="text" name="category" value="kyc"></div>
        </div>
        <button class="btn orange sm" style="margin-top:12px">{{ __('ui.common.actions.request_document') }}</button>
    </form>
</div>

<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
    <tr><th>{{ __('ui.staff.officer.document') }}</th><th>Customer</th><th>Status</th><th>{{ __('ui.common.shared.shipment') }}</th><th>{{ __('ui.common.fields.visibility') }}</th><th>{{ __('ui.staff.officer.review') }}</th></tr>
    @forelse($documents as $d)
    <tr>
        <td><b>{{ $d->title }}</b><br><span class="small">{{ $d->category }} · {{ $d->created_at->format('Y-m-d H:i') }}</span></td>
        <td>{{ $d->user?->name }}<br><span class="small">{{ $d->user?->email }}</span></td>
        <td><span class="badge">{{ $d->status }}</span></td>
        <td>{{ $d->shipment?->tracking_number ?? '—' }}</td>
        <td>{{ $d->visibility }}</td>
        <td>
            @if($d->path)<a class="btn sm light" href="{{ route('portal.documents.download', $d) }}">{{ __('ui.common.actions.download') }}</a>@endif
            <form method="POST" action="{{ route('officer.documents.review', $d) }}" style="margin-top:6px">
                @csrf
                <select name="status">
                    @foreach(['submitted', 'approved', 'rejected'] as $st)<option value="{{ $st }}" {{ $d->status === $st ? 'selected' : '' }}>{{ ucfirst($st) }}</option>@endforeach
                </select>
                <select name="visibility">
                    @foreach(['client', 'internal'] as $v)<option value="{{ $v }}" {{ $d->visibility === $v ? 'selected' : '' }}>{{ $v }}</option>@endforeach
                </select>
                <input type="text" name="review_note" value="{{ $d->review_note }}" placeholder="{{ __('ui.staff.officer.note_to_customer') }}" style="margin-top:6px">
                <button class="btn sm light" style="margin-top:6px">{{ __('ui.common.actions.save_review') }}</button>
            </form>
        </td>
    </tr>
    @empty<tr><td colspan="6">{{ __('ui.staff.officer.no_documents') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $documents->links() }}</div>
@endsection
