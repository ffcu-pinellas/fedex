@extends('layouts.portal')
@section('title', 'Team')
@section('content')
<div class="card">
  <h2 style="margin-top:0">Team directory</h2>
  <p class="small">Positions and departments are set by an administrator (Admin → Users &amp; Staff → open a person).</p>
  <table>
    <thead><tr><th>Name</th><th>Role</th><th>Position</th><th>Department</th><th>On duty</th><th></th></tr></thead>
    <tbody>
    @foreach($staff as $s)
      <tr>
        <td><b>{{ $s->name }}</b><br><span class="small">{{ $s->email }}</span></td>
        <td>{{ ucfirst($s->role) }}</td>
        <td>{{ $s->position ?: '—' }}</td>
        <td>{{ $s->department ?: '—' }}</td>
        <td>@if(in_array($s->id, $onDuty))<span class="badge">Clocked in</span>@else<span class="small">Off duty</span>@endif</td>
        <td>@if($s->id !== auth()->id())<a href="{{ route('staff.chat', ['with' => $s->id]) }}">Message</a>@endif</td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>
@endsection
