@extends('layouts.portal')
@section('title', __('staff.task_details'))
@section('content')
@php
  $actionLabels = [
    'staff.task_created' => __('staff.task_created'),
    'staff.task_update' => __('staff.task_update'),
    'staff.task_submitted' => __('staff.task_submitted'),
    'staff.task_approved' => __('staff.task_approved'),
    'staff.task_returned' => __('staff.task_returned'),
  ];
  $detailLabels = [
    'title' => __('staff.task_title'),
    'status' => __('staff.table_status'),
    'notes' => __('staff.review_notes'),
  ];
  $detailText = function ($details) use ($detailLabels) {
      $parts = [];
      foreach ((array) $details as $key => $value) {
          if ($key === 'assignee_id' || $value === null || $value === '') {
              continue;
          }
          if ($key === 'status') {
              $value = ucwords(str_replace('_', ' ', (string) $value));
          }
          $label = $detailLabels[$key] ?? ucwords(str_replace('_', ' ', (string) $key));
          $parts[] = $label . ': ' . (is_scalar($value) ? $value : json_encode($value));
      }
      return $parts ? implode(' · ', $parts) : '—';
  };
@endphp
<div class="page-head">
  <div>
    <h1 class="page">{{ $task->title }}</h1>
    <p class="subtitle" style="margin-bottom:0">
      {{ __('staff.table_assignee') }}: <b>{{ $task->user?->name }}</b>
      · <span class="badge">{{ ucwords(str_replace('_', ' ', $task->status)) }}</span>
      · {{ __('staff.priority') }}: {{ ucfirst($task->priority) }}
    </p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.tasks') }}">{{ __('staff.back_to_tasks') }}</a>
  </div>
</div>
@include('staff._nav')

<div class="card">
  <div class="card-title"><h2>{{ __('staff.task_details') }}</h2></div>
  <dl class="kv">
    <div><dt>{{ __('staff.task_type') }}</dt><dd>{{ ucfirst($task->type) }}</dd></div>
    <div><dt>{{ __('staff.due') }}</dt><dd>{{ $task->due_at?->format('M j, Y g:i A') ?? '—' }}</dd></div>
    <div><dt>{{ __('staff.task_description') }}</dt><dd>{{ $task->description ?: '—' }}</dd></div>
    <div><dt>{{ __('staff.completion_notes') }}</dt><dd>{{ $task->completion_notes ?: '—' }}</dd></div>
    <div><dt>{{ __('staff.review_notes') }}</dt><dd>{{ $task->review_notes ?: '—' }}</dd></div>
    <div><dt>{{ __('staff.submitted_at') }}</dt><dd>{{ $task->submitted_at?->format('M j, Y g:i A') ?? '—' }}</dd></div>
    <div><dt>{{ __('staff.reviewed_by') }}</dt><dd>{{ $task->reviewer?->name ?? '—' }} @if($task->reviewed_at)({{ $task->reviewed_at->format('M j, Y g:i A') }})@endif</dd></div>
    @if($task->attachment_path)
      <div><dt>{{ __('staff.task_attachment') }}</dt><dd><a href="{{ route('staff.tasks.attachment', [$task, 'attachment']) }}">{{ __('staff.download') }}</a></dd></div>
    @endif
    @if($task->submission_attachment_path)
      <div><dt>{{ __('staff.submission_attachment') }}</dt><dd><a href="{{ route('staff.tasks.attachment', [$task, 'submission']) }}">{{ __('staff.download') }}</a></dd></div>
    @endif
  </dl>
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
    <div style="margin-top:14px"><button class="btn orange" type="submit">{{ __('staff.submit_for_review') }}</button></div>
  </form>
</div>
@endif

<div class="card flush">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('staff.history') }}</h2>
      <span class="badge">{{ $history->count() }}</span>
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead><tr><th>{{ __('staff.table_date') }}</th><th>{{ __('staff.table_action') }}</th><th>{{ __('staff.table_actor') }}</th><th>{{ __('staff.table_details') }}</th></tr></thead>
      <tbody>
      @forelse($history as $entry)
        <tr>
          <td class="small">{{ $entry->created_at?->format('M j, Y g:i A') }}</td>
          <td>{{ $actionLabels[$entry->action] ?? ucwords(str_replace(['staff.', '_'], ['', ' '], $entry->action)) }}</td>
          <td>{{ $entry->user?->name ?? __('staff.system') }}</td>
          <td class="small">{{ $detailText($entry->details) }}</td>
        </tr>
      @empty
        <tr><td colspan="4">{{ __('staff.no_history') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
