@extends('layouts.portal')
@section('title', __('staff.tasks_title'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.tasks_title') }}</h1>
    <p class="subtitle">{{ __('staff.tasks_subtitle') }}</p>
  </div>
  <div class="actions">
    <a class="btn light" href="{{ route('staff.dashboard') }}">{{ __('staff.nav_dashboard') }}</a>
    <a class="btn light" href="{{ route('staff.messages') }}">{{ __('staff.nav_messages') }}</a>
  </div>
</div>

<div class="card">
  <div class="card-title">
    <h2>{{ __('staff.my_tasks') }}</h2>
    <form method="GET" action="{{ route('staff.tasks') }}" style="display:flex;gap:8px;align-items:center">
      <select name="status" onchange="this.form.submit()" aria-label="{{ __('staff.filter_status') }}">
        <option value="">{{ __('staff.all_statuses') }}</option>
        @foreach(\App\Models\StaffTask::STATUSES as $taskStatus)
          <option value="{{ $taskStatus }}" {{ $status === $taskStatus ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $taskStatus)) }}</option>
        @endforeach
      </select>
    </form>
  </div>

  @forelse($mine as $task)
    <div style="border:1px solid var(--line);border-radius:8px;padding:14px 16px;margin-top:12px">
      <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
        <div style="flex:1;min-width:220px">
          <b>{{ $task->title }}</b>
          <span class="badge {{ $task->status === 'returned' ? 'red' : ($task->status === 'approved' ? 'green' : '') }}">{{ ucwords(str_replace('_', ' ', $task->status)) }}</span>
          <span class="badge grey">{{ ucfirst($task->type) }}</span>
          @if($task->priority !== 'normal')<span class="badge {{ $task->priority === 'urgent' ? 'red' : 'amber' }}">{{ ucfirst($task->priority) }}</span>@endif
          @if($task->description)<div class="small" style="margin-top:4px">{{ $task->description }}</div>@endif
          @if($task->due_at)<div class="small">{{ __('staff.due') }} {{ $task->due_at->format('M j, Y g:i A') }}</div>@endif
          @if($task->review_notes)<div class="small" style="margin-top:4px"><b>{{ __('staff.review_notes') }}:</b> {{ $task->review_notes }}</div>@endif
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <a class="btn light sm" href="{{ route('staff.tasks.show', $task) }}">{{ __('staff.history') }}</a>
          @if(in_array($task->status, ['open', 'in_progress', 'returned'], true))
            <form method="POST" action="{{ route('staff.tasks.submit', $task) }}" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
              @csrf
              <input type="text" name="completion_notes" placeholder="{{ __('staff.completion_notes') }}" required style="min-width:180px">
              <input type="file" name="attachment" class="small" accept=".jpg,.jpeg,.png,.webp,.pdf">
              <button class="btn sm orange" type="submit">{{ __('staff.submit_for_review') }}</button>
            </form>
          @endif
          @if(! in_array($task->status, ['review', 'done'], true))
            <form method="POST" action="{{ route('staff.tasks.update', $task) }}" class="inline-form">
              @csrf
              <select name="status" aria-label="{{ __('staff.table_status') }}">
                @foreach(['open', 'in_progress'] as $taskStatus)
                  <option value="{{ $taskStatus }}" {{ $task->status === $taskStatus ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $taskStatus)) }}</option>
                @endforeach
                @if($task->status === 'approved')<option value="done">{{ __('staff.mark_done') }}</option>@endif
              </select>
              <button class="btn sm" type="submit">{{ __('staff.update') }}</button>
            </form>
          @endif
        </div>
      </div>
    </div>
  @empty
    <p class="small">{{ __('staff.no_tasks') }}</p>
  @endforelse
</div>

@if($canReview && $team->isNotEmpty())
<div class="card">
  <div class="card-title"><h2>{{ __('staff.review_queue') }}</h2></div>
  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_assignee') }}</th>
          <th>{{ __('staff.table_task') }}</th>
          <th>{{ __('staff.table_submitted') }}</th>
          <th>{{ __('staff.table_actions') }}</th>
        </tr>
      </thead>
      <tbody>
      @foreach($team->where('status', 'review') as $task)
        <tr>
          <td>{{ $task->user?->name }}</td>
          <td><b>{{ $task->title }}</b>@if($task->completion_notes)<div class="small">{{ $task->completion_notes }}</div>@endif</td>
          <td>{{ $task->submitted_at?->format('M j, g:i A') ?? '—' }}</td>
          <td>
            <form method="POST" action="{{ route('staff.tasks.review', $task) }}" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
              @csrf
              <input type="text" name="review_notes" placeholder="{{ __('staff.review_notes') }}" style="min-width:160px">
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

<div class="card">
  <div class="card-title"><h2>{{ __('staff.create_task') }}</h2></div>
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
    <div style="margin-top:12px"><button class="btn orange" type="submit">{{ __('staff.create_task') }}</button></div>
  </form>
</div>
@endsection
