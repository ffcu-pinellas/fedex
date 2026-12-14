@extends('layouts.portal')
@section('title', __('staff.tasks_title'))
@section('content')
@php
  $reviewTasks = collect($team)->where('status', 'review');
@endphp
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.tasks_title') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('staff.tasks_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn orange" href="#create-task">{{ __('staff.new_task') }}</a>
  </div>
</div>
@include('staff._nav')

<div class="card">
  <div class="card-title">
    <h2>{{ __('staff.my_tasks') }}</h2>
    <form method="GET" action="{{ route('staff.tasks') }}">
      <label class="sr-only" for="task-status-filter">{{ __('staff.filter_status') }}</label>
      <select id="task-status-filter" name="status" onchange="this.form.submit()">
        <option value="">{{ __('staff.all_statuses') }}</option>
        @foreach(\App\Models\StaffTask::STATUSES as $taskStatus)
          <option value="{{ $taskStatus }}" {{ $status === $taskStatus ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $taskStatus)) }}</option>
        @endforeach
      </select>
    </form>
  </div>

  @if($mine->isEmpty())
    <p class="small" style="margin:0">{{ __('staff.no_tasks') }}</p>
  @else
    <div class="task-list">
      @foreach($mine as $task)
        <article class="task-item">
          <div class="task-item-head">
            <b>{{ $task->title }}</b>
            <span class="badge {{ $task->status === 'returned' ? 'red' : ($task->status === 'approved' ? 'green' : '') }}">{{ ucwords(str_replace('_', ' ', $task->status)) }}</span>
            <span class="badge grey">{{ ucfirst($task->type) }}</span>
            @if($task->priority !== 'normal')<span class="badge {{ $task->priority === 'urgent' ? 'red' : 'amber' }}">{{ ucfirst($task->priority) }}</span>@endif
          </div>
          @if($task->description)<p class="small" style="margin:6px 0 0">{{ $task->description }}</p>@endif
          @if($task->due_at || $task->review_notes)
            <div class="task-item-meta">
              @if($task->due_at)<span>{{ __('staff.due') }} {{ $task->due_at->format('M j, Y g:i A') }}</span>@endif
              @if($task->review_notes)<span><b>{{ __('staff.review_notes') }}:</b> {{ $task->review_notes }}</span>@endif
            </div>
          @endif
          <div class="task-item-actions">
            <a class="btn light sm" href="{{ route('staff.tasks.show', $task) }}">{{ __('staff.details') }}</a>
            @if(! in_array($task->status, ['review', 'done'], true))
              <form method="POST" action="{{ route('staff.tasks.update', $task) }}" class="inline-form">
                @csrf
                <label class="sr-only" for="task-status-{{ $task->id }}">{{ __('staff.table_status') }}</label>
                <select id="task-status-{{ $task->id }}" name="status" aria-label="{{ __('staff.table_status') }}">
                  @foreach(['open', 'in_progress'] as $taskStatus)
                    <option value="{{ $taskStatus }}" {{ $task->status === $taskStatus ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $taskStatus)) }}</option>
                  @endforeach
                  @if($task->status === 'approved')<option value="done">{{ __('staff.mark_done') }}</option>@endif
                </select>
                <button class="btn sm" type="submit">{{ __('staff.update') }}</button>
              </form>
            @endif
          </div>
          @if(in_array($task->status, ['open', 'in_progress', 'returned'], true))
            <details class="task-submit">
              <summary>{{ __('staff.submit_for_review') }}</summary>
              <form method="POST" action="{{ route('staff.tasks.submit', $task) }}" enctype="multipart/form-data">
                @csrf
                <label class="f" for="task-notes-{{ $task->id }}">{{ __('staff.completion_notes') }} *</label>
                <textarea id="task-notes-{{ $task->id }}" name="completion_notes" rows="2" required maxlength="2000"></textarea>
                <label class="f" for="task-file-{{ $task->id }}">{{ __('staff.attachment') }}</label>
                <input id="task-file-{{ $task->id }}" type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf">
                <div style="margin-top:10px"><button class="btn sm orange" type="submit">{{ __('staff.submit_for_review') }}</button></div>
              </form>
            </details>
          @endif
        </article>
      @endforeach
    </div>
  @endif
</div>

@if($canReview && $reviewTasks->isNotEmpty())
<div class="card flush" id="review-queue">
  <div class="card-pad">
    <div class="card-title">
      <h2>{{ __('staff.review_queue') }}</h2>
      <span class="badge amber">{{ $reviewTasks->count() }}</span>
    </div>
  </div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_assignee') }}</th>
          <th>{{ __('staff.table_task') }}</th>
          <th>{{ __('staff.table_submitted') }}</th>
          <th class="actions">{{ __('staff.table_actions') }}</th>
        </tr>
      </thead>
      <tbody>
      @foreach($reviewTasks as $task)
        <tr>
          <td>{{ $task->user?->name }}</td>
          <td><b>{{ $task->title }}</b>@if($task->completion_notes)<div class="small">{{ $task->completion_notes }}</div>@endif</td>
          <td class="small">{{ $task->submitted_at?->format('M j, g:i A') ?? '—' }}</td>
          <td class="actions">
            <form method="POST" action="{{ route('staff.tasks.review', $task) }}" class="inline-form">
              @csrf
              <label class="sr-only" for="review-notes-{{ $task->id }}">{{ __('staff.review_notes') }}</label>
              <input id="review-notes-{{ $task->id }}" type="text" name="review_notes" placeholder="{{ __('staff.review_notes') }}">
              <button class="btn sm" name="decision" value="approved" type="submit">{{ __('staff.approve') }}</button>
              <button class="btn sm light" name="decision" value="returned" type="submit">{{ __('staff.return') }}</button>
            </form>
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>
@endif

<div class="card" id="create-task">
  <div class="card-title"><h2>{{ __('staff.new_task') }}</h2></div>
  <form method="POST" action="{{ route('staff.tasks.store') }}">
    @csrf
    <div class="frow3">
      <div>
        <label class="f" for="task-user">{{ __('staff.assign_to') }}</label>
        @if($canAssign)
          <select id="task-user" name="user_id">
            @foreach($staff as $member)
              <option value="{{ $member->id }}" {{ (int) $member->id === (int) $user->id ? 'selected' : '' }}>{{ $member->name }}@if($member->position) ({{ $member->position }})@endif</option>
            @endforeach
          </select>
        @else
          <input type="hidden" name="user_id" value="{{ $user->id }}">
          <input type="text" value="{{ $user->name }}" readonly>
        @endif
      </div>
      <div>
        <label class="f" for="task-title">{{ __('staff.task_title') }} *</label>
        <input id="task-title" type="text" name="title" required maxlength="255">
      </div>
      <div>
        <label class="f" for="task-due">{{ __('staff.due') }}</label>
        <input id="task-due" type="datetime-local" name="due_at">
      </div>
    </div>
    <div class="frow3">
      <div>
        <label class="f" for="task-type">{{ __('staff.task_type') }}</label>
        <select id="task-type" name="type">
          @foreach(\App\Models\StaffTask::TYPES as $type)
            <option value="{{ $type }}">{{ ucfirst($type) }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="f" for="task-priority">{{ __('staff.priority') }}</label>
        <select id="task-priority" name="priority">
          @foreach(\App\Models\StaffTask::PRIORITIES as $priority)
            <option value="{{ $priority }}" {{ $priority === 'normal' ? 'selected' : '' }}>{{ ucfirst($priority) }}</option>
          @endforeach
        </select>
      </div>
    </div>
    <label class="f" for="task-description">{{ __('staff.task_description') }}</label>
    <textarea id="task-description" name="description" rows="3" maxlength="2000"></textarea>
    <div style="margin-top:14px"><button class="btn orange" type="submit">{{ __('staff.create_task') }}</button></div>
  </form>
</div>
@endsection
