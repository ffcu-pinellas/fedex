@extends('layouts.portal')
@section('title', __('ui.common.nav.support_tickets_2'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('ui.common.nav.my_support_tickets') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('ui.user.tickets.conversations_with_our_support_team') }}</p>
  </div>
  <div class="actions">
    <a class="btn orange" href="{{ route('user.tickets.create') }}">{{ __('ui.user.tickets.new_support_ticket') }}</a>
  </div>
</div>

<div class="card flush">
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>#</th>
          <th>{{ __('ui.common.fields.subject') }}</th>
          <th>{{ __('fedex.status') }}</th>
          <th>{{ __('ui.common.fields.priority') }}</th>
          <th>{{ __('ui.user.tickets.last_activity') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($tickets as $t)
        <tr>
          <td><a href="{{ route('user.tickets.show', $t) }}">#{{ $t->id }}</a></td>
          <td><a href="{{ route('user.tickets.show', $t) }}">{{ $t->subject }}</a></td>
          <td><span class="badge {{ $t->status === 'closed' || $t->status === 'resolved' ? 'grey' : 'blue' }}">{{ ucwords(str_replace('_', ' ', $t->status)) }}</span></td>
          <td>{{ ucfirst($t->priority) }}</td>
          <td class="small">{{ optional($t->latestMessage)->created_at?->format('M j, H:i') ?? $t->created_at->format('M j, H:i') }}</td>
        </tr>
      @empty
        <tr><td colspan="5"><div class="empty-state"><p style="margin:0">{{ __('ui.common.shared.no_tickets_yet') }}</p></div></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
<div class="pager">{{ $tickets->links() }}</div>
@endsection
