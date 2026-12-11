@extends('layouts.portal')
@section('title', 'Settings')
@section('content')
<h1 class="page">Settings</h1>
<p class="subtitle">Database-backed configuration — changes apply immediately, no redeploy. Secrets stay in Render environment variables.</p>

<form method="POST" action="{{ route('admin.settings.update') }}">
  @csrf
  @foreach($settings as $section => $items)
  <div class="card">
    <h2 style="margin-top:0;color:var(--purple-dark);text-transform:capitalize">{{ $section }}</h2>
    @foreach($items as $s)
      <label class="f">{{ ucwords(str_replace('_',' ',$s->key)) }} <span class="small">({{ $s->key }})</span></label>
      @if($s->type === 'bool')
        <select name="settings[{{ $s->key }}]">
          <option value="1" {{ $s->boolValue() ? 'selected' : '' }}>Enabled</option>
          <option value="0" {{ $s->boolValue() ? '' : 'selected' }}>Disabled</option>
        </select>
      @elseif($s->type === 'text')
        <textarea name="settings[{{ $s->key }}]" rows="3">{{ $s->value }}</textarea>
      @else
        <input type="text" name="settings[{{ $s->key }}]" value="{{ $s->value }}">
      @endif
    @endforeach
  </div>
  @endforeach
  <button class="btn orange" type="submit">Save Settings</button>
</form>
@endsection
