@extends('layouts.portal')
@section('title', __('ui.common.nav.support_tickets'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('ui.common.nav.support_tickets') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('ui.admin.tickets.requests_from_the_support_page_and_chat_assist') }}</p>
  </div>
  <div class="actions">
    <a class="btn orange" href="/portal/admin/support-chat">Support chat inbox</a>
    <a class="btn light" href="{{ route('admin.claims.index') }}">Claims</a>
  </div>
</div>

<div class="claim-status-tabs" role="tablist" aria-label="Ticket status">
  <a class="claim-status-tab {{ request('status') ? '' : 'active' }}" href="{{ route('admin.tickets.index') }}">All</a>
  @foreach(['open', 'in_progress', 'resolved', 'closed'] as $s)
    <a class="claim-status-tab {{ request('status') === $s ? 'active' : '' }}" href="{{ route('admin.tickets.index', ['status' => $s]) }}">{{ ucwords(str_replace('_', ' ', $s)) }}</a>
  @endforeach
</div>

<form class="filters" method="GET" action="{{ route('admin.tickets.index') }}">
  <div>
    <label class="f" for="ticket-status-filter">Status</label>
    <select id="ticket-status-filter" name="status"><option value="">{{ __('ui.common.shared.all_statuses') }}</option>
    @foreach(['open','in_progress','resolved','closed'] as $s)<option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$s)) }}</option>@endforeach
    </select>
  </div>
  <button class="btn sm" type="submit">{{ __('ui.common.actions.filter') }}</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
  <tr><th>#</th><th>From</th><th>Subject</th><th>{{ __('ui.common.fields.priority') }}</th><th>Status</th><th>{{ __('ui.common.status.assigned') }}</th><th>Files</th><th>{{ __('ui.common.fields.when') }}</th></tr>
  @forelse($tickets as $t)
  <tr><td><a href="{{ route('admin.tickets.show', $t) }}">#{{ $t->id }}</a></td><td>{{ $t->name }}<br><span class="small">{{ $t->email }}</span></td>
  <td><a href="{{ route('admin.tickets.show', $t) }}">{{ $t->subject }}</a>@if($t->claim_reference)<br><span class="badge amber">{{ $t->claim_reference }}</span>@endif</td>
  <td><span class="badge {{ $t->priority === 'urgent' || $t->priority === 'high' ? 'red' : ($t->priority === 'low' ? 'grey' : 'amber') }}">{{ ucfirst($t->priority) }}</span></td>
  <td><span class="badge {{ $t->status === 'open' ? 'red' : ($t->status === 'resolved' ? 'green' : '') }}">{{ ucwords(str_replace('_',' ',$t->status)) }}</span></td>
  <td>{{ $t->assignee->name ?? __('ui.admin.shipments.unassigned') }}</td>
  <td>@if(($t->attachments_count ?? 0) > 0)<span class="badge blue">{{ $t->attachments_count }}</span>@else<span class="muted">—</span>@endif</td>
  <td>{{ $t->created_at->format('M j, g:i A') }}</td></tr>
  @empty<tr><td colspan="8">{{ __('ui.common.shared.no_tickets_yet') }}</td></tr>@endforelse
</table>
</div>
</div>
<div class="pager">{{ $tickets->links() }}</div>

<div class="card claim-settings-card" id="ticket-settings">
  <div class="card-title">
    <h2 style="margin:0">Support reply promise</h2>
    <span class="badge grey">Customers see this</span>
  </div>
  <p class="small" style="margin-top:0">This value powers the reply promise on the support page, the help panel and every ticket page.</p>
  <form method="POST" action="{{ route('admin.tickets.settings.update') }}">
    @csrf
    <div class="claim-settings-grid">
      <div>
        <label class="f" for="support_response_hours">Reply promise (hours)</label>
        <input id="support_response_hours" type="number" name="support_response_hours" min="1" max="336" value="{{ old('support_response_hours', $settings['response_hours'] ?? \App\Models\SupportTicket::responseHours()) }}" required>
        <p class="small upload-hint">Currently shown: <b>We reply within {{ $settings['response_hours'] ?? \App\Models\SupportTicket::responseHours() }} hours.</b></p>
      </div>
    </div>
    <div class="claim-actions">
      <button class="btn orange" type="submit">Save support promise</button>
    </div>
  </form>
</div>
@endsection
