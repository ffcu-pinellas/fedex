@extends('layouts.portal')
@section('title', __('claims.tickets.my_title'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('claims.tickets.my_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('claims.tickets.my_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn orange" href="{{ route('user.tickets.create') }}">{{ __('claims.tickets.new_ticket') }}</a>
  </div>
</div>

<div class="claim-promise claim-promise-inline" role="note">
  <span class="claim-promise-dot" aria-hidden="true"></span>
  <div>
    <b>{{ __('claims.promise', ['hours' => $responseHours]) }}</b>
    <span>{{ __('claims.tickets.my_promise_note', ['hours' => $responseHours]) }}</span>
  </div>
</div>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('claims.tickets.col_id') }}</th>
          <th>{{ __('claims.tickets.col_subject') }}</th>
          <th>{{ __('claims.tickets.col_status') }}</th>
          <th>{{ __('claims.tickets.col_priority') }}</th>
          <th>{{ __('claims.tickets.col_activity') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($tickets as $t)
        <tr>
          <td><a href="{{ route('user.tickets.show', $t) }}">#{{ $t->id }}</a></td>
          <td><a href="{{ route('user.tickets.show', $t) }}">{{ $t->subject }}</a></td>
          <td><span class="badge {{ $t->statusColor() }}">{{ __('claims.ticket_statuses.' . $t->status) }}</span></td>
          <td>{{ __('claims.tickets.priorities.' . $t->priority) }}</td>
          <td class="small">{{ optional($t->latestMessage)->created_at?->format('M j, H:i') ?? $t->created_at->format('M j, H:i') }}</td>
        </tr>
      @empty
        <tr><td colspan="5"><div class="empty-state"><p style="margin:0">{{ __('claims.tickets.empty') }}</p></div></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $tickets->links() }}</div>

<div class="claim-help-wrap">
  @include('partials.support-help', ['context' => 'tracking'])
</div>
@endsection
