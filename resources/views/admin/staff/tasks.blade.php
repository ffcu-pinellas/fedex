@extends('layouts.portal')
@section('title', __('staff.nav_task_review'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.nav_task_review') }}</h1>
    <p class="subtitle">{{ __('staff.task_review_subtitle') }}</p>
  </div>
</div>
@include('admin.staff._nav')

<div class="grid">
  <div class="kpi orange">
    <span class="small" style="color:#fff2e2">{{ __('staff.review_queue') }}</span>
    <b style="font-size:26px">{{ $counts['review'] }}</b>
  </div>
  <div class="kpi">
    <span class="small" style="color:#e8dcf5">{{ __('staff.returned') }}</span>
    <b style="font-size:26px">{{ $counts['returned'] }}</b>
  </div>
</div>

<div class="card">
  <div class="card-title">
    <h2>{{ __('staff.tasks_title') }}</h2>
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      @foreach(['review', 'returned', 'approved', 'open', 'done', ''] as $tab)
        <a class="btn sm {{ $status === $tab ? 'orange' : 'light' }}" href="{{ route('admin.staff.tasks', $tab === '' ? [] : ['status' => $tab]) }}">{{ $tab === '' ? __('staff.all') : ucwords(str_replace('_', ' ', $tab)) }}</a>
      @endforeach
    </div>
  </div>

  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_assignee') }}</th>
          <th>{{ __('staff.table_task') }}</th>
          <th>{{ __('staff.table_submitted') }}</th>
          <th>{{ __('staff.table_status') }}</th>
          <th>{{ __('staff.table_actions') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($tasks as $task)
        <tr>
          <td><a href="{{ route('admin.staff.show', $task->user_id) }}">{{ $task->user?->name ?? '—' }}</a></td>
          <td>
            <b>{{ $task->title }}</b> <span class="badge grey">{{ ucfirst($task->type) }}</span>
            @if($task->completion_notes)<div class="small">{{ $task->completion_notes }}</div>@endif
            @if($task->submission_attachment_path)
              <div class="small"><a href="{{ route('staff.tasks.attachment', [$task, 'submission']) }}">{{ __('staff.submission_attachment') }}</a></div>
            @endif
          </td>
          <td>{{ $task->submitted_at?->format('M j, g:i A') ?? '—' }}</td>
          <td><span class="badge">{{ ucwords(str_replace('_', ' ', $task->status)) }}</span>@if($task->review_notes)<div class="small">{{ $task->review_notes }}</div>@endif</td>
          <td>
            @if($task->status === 'review')
              <form method="POST" action="{{ route('admin.staff.tasks.review', $task) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                @csrf
                <input type="text" name="review_notes" placeholder="{{ __('staff.review_notes') }}" style="min-width:160px">
                <button class="btn sm" name="decision" value="approved" type="submit">{{ __('staff.approve') }}</button>
                <button class="btn sm light" name="decision" value="returned" type="submit">{{ __('staff.return') }}</button>
              </form>
            @else
              <a class="btn sm light" href="{{ route('staff.tasks.show', $task) }}">{{ __('staff.history') }}</a>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="5">{{ __('staff.no_tasks') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div style="margin-top:14px">{{ $tasks->links() }}</div>
</div>
@endsection
