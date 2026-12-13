@extends('layouts.portal')
@section('title', 'Staff Tasks')
@section('content')
<div class="card">
  <h2 style="margin-top:0">My tasks</h2>
  @forelse($mine as $t)
    <div style="border:1px solid #dfe0e8;border-radius:4px;padding:14px 16px;margin-top:12px;display:flex;gap:12px;flex-wrap:wrap;align-items:center">
      <div style="flex:1;min-width:220px">
        <b>{{ $t->title }}</b> <span class="badge">{{ ucwords(str_replace('_',' ',$t->status)) }}</span>
        @if($t->description)<div class="small">{{ $t->description }}</div>@endif
        @if($t->due_at)<div class="small">Due {{ $t->due_at->format('M j, Y g:i A') }}</div>@endif
      </div>
      <form method="POST" action="{{ route('staff.tasks.update', $t) }}" style="display:flex;gap:8px;align-items:center">
        @csrf
        <select name="status">
          @foreach(['open','in_progress','done'] as $st)<option value="{{ $st }}" {{ $t->status === $st ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$st)) }}</option>@endforeach
        </select>
        <button class="btn">Update</button>
      </form>
    </div>
  @empty<p>No tasks assigned to you.</p>@endforelse

  <h3 style="color:var(--purple-dark);margin-top:28px">Create a task</h3>
  <form method="POST" action="{{ route('staff.tasks.store') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">Assign to</label>
        <select name="user_id">@foreach($staff as $s)<option value="{{ $s->id }}" {{ $s->id === $user->id ? 'selected' : '' }}>{{ $s->name }}@if($s->position) ({{ $s->position }})@endif</option>@endforeach</select></div>
      <div><label class="f">Title *</label><input type="text" name="title" required></div>
      <div><label class="f">Due</label><input type="datetime-local" name="due_at"></div>
    </div>
    <label class="f">Details</label>
    <textarea name="description" rows="3"></textarea>
    <div style="margin-top:12px"><button class="btn orange">Create task</button></div>
  </form>

  @if($team->isNotEmpty())
  <h3 style="color:var(--purple-dark);margin-top:28px">Team open tasks</h3>
  @foreach($team as $t)<div class="small" style="margin-top:6px"><b>{{ $t->user->name }}</b>: {{ $t->title }} <span class="badge">{{ ucwords(str_replace('_',' ',$t->status)) }}</span></div>@endforeach
  @endif
</div>
@endsection
