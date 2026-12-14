@extends('layouts.portal')
@section('title', __('staff.task_history_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ $task->title }}</h1>
    <p class="subtitle">
      {{ __('staff.table_assignee') }}: <b>{{ $task->user?->name }}</b>
      · <span class="badge">{{ ucwords(str_replace('_', ' ', $task->status)) }}</span>
      · {{ __('staff.priority') }}: {{ ucfirst($task->priority) }}
    </p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.tasks') }}">{{ __('staff.back_to_tasks') }}</a>
  </div>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.task_details') }}</h2></div>
  <div class="table-scroll">
    <table class="tbl">
      <tbody>
        <tr><th style="width:220px">{{ __('staff.task_type') }}</th><td>{{ ucfirst($task->type) }}</td></tr>
        <tr><th>{{ __('staff.due') }}</th><td>{{ $task->due_at?->format('M j, Y g:i A') ?? '—' }}</td></tr>
        <tr><th>{{ __('staff.task_description') }}</th><td>{{ $task->description ?: '—' }}</td></tr>
        <tr><th>{{ __('staff.completion_notes') }}</th><td>{{ $task->completion_notes ?: '—' }}</td></tr>
        <tr><th>{{ __('staff.review_notes') }}</th><td>{{ $task->review_notes ?: '—' }}</td></tr>
        <tr><th>{{ __('staff.submitted_at') }}</th><td>{{ $task->submitted_at?->format('M j, Y g:i A') ?? '—' }}</td></tr>
        <tr><th>{{ __('staff.reviewed_by') }}</th><td>{{ $task->reviewer?->name ?? '—' }} @if($task->reviewed_at)({{ $task->reviewed_at->format('M j, Y g:i A') }})@endif</td></tr>
        @if($task->attachment_path)
          <tr><th>{{ __('staff.task_attachment') }}</th><td><a href="{{ route('staff.tasks.attachment', [$task, 'attachment']) }}">{{ __('staff.download') }}</a></td></tr>
        @endif
        @if($task->submission_attachment_path)
          <tr><th>{{ __('staff.submission_attachment') }}</th><td><a href="{{ route('staff.tasks.attachment', [$task, 'submission']) }}">{{ __('staff.download') }}</a></td></tr>
        @endif
      </tbody>
    </table>
  </div>
</div>

@if((int) $task->user_id === (int) $user->id && in_array($task->status, ['open', 'in_progress', 'returned'], true))
<div class="card">
  <div class="card-title"><h2>{{ __('staff.submit_for_review') }}</h2></div>
  <form method="POST" action="{{ route('staff.tasks.submit', $task) }}" enctype="multipart/form-data">
    @csrf
    <label class="f" for="completion-notes">{{ __('staff.completion_notes') }} *</label>
    <textarea id="completion-notes" name="completion_notes" rows="3" required maxlength="2000"></textarea>
    <label class="f" for="submission-file">{{ __('staff.attachment') }}</label>
    <input id="submission-file" type="file" name="attachment" class="small" accept=".jpg,.jpeg,.png,.webp,.pdf">
    <div style="margin-top:12px"><button class="btn orange" type="submit">{{ __('staff.submit_for_review') }}</button></div>
  </form>
</div>
@endif

<div class="card">
  <div class="card-title"><h2>{{ __('staff.history') }}</h2></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.table_date') }}</th><th>{{ __('staff.table_action') }}</th><th>{{ __('staff.table_actor') }}</th><th>{{ __('staff.table_details') }}</th></tr></thead>
      <tbody>
      @forelse($history as $entry)
        <tr>
          <td>{{ $entry->created_at?->format('M j, Y g:i A') }}</td>
          <td>{{ str_replace(['staff.', '_'], ['', ' '], $entry->action) }}</td>
          <td>{{ $entry->user?->name ?? __('staff.system') }}</td>
          <td class="small">{{ $entry->details ? json_encode($entry->details) : '—' }}</td>
        </tr>
      @empty
        <tr><td colspan="4">{{ __('staff.no_history') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
