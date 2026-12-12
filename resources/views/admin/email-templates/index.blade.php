@extends('layouts.portal')
@section('title', 'Email templates')
@section('content')
<h1 class="page">Email templates</h1>
<p class="subtitle">Lifecycle emails are fully editable here. Placeholders look like <code>@{{ tracking_number }}</code>. Delivery uses the chain in Settings → Mail (Resend → Brevo → SMTP). Opens are tracked per message.</p>

<a class="btn orange sm" href="{{ route('admin.email-templates.create') }}">+ New template</a>

<div class="card">
    <h2 style="margin-top:0">Send a test email</h2>
    <form method="POST" action="{{ route('admin.email-templates.test') }}">
        @csrf
        <div class="frow">
            <div><label class="f">Template</label>
                <select name="code">@foreach($templates as $t)<option value="{{ $t->code }}">{{ $t->code }} — {{ $t->name }}</option>@endforeach</select></div>
            <div><label class="f">Send to</label><input type="email" name="recipient" value="{{ auth()->user()->email }}" required></div>
        </div>
        <button class="btn sm" style="margin-top:10px">Send test</button>
    </form>
</div>

<div class="card" style="padding:0;overflow-x:auto">
<table class="tbl">
    <tr><th>Code</th><th>Name</th><th>Subject</th><th>Active</th><th>Actions</th></tr>
    @forelse($templates as $t)
    <tr>
        <td><code>{{ $t->code }}</code></td><td>{{ $t->name }}</td><td>{{ $t->subject }}</td>
        <td>{{ $t->is_active ? 'Yes' : 'No' }}</td>
        <td>
            <a class="btn sm light" href="{{ route('admin.email-templates.edit', $t) }}">Edit</a>
            <form method="POST" action="{{ route('admin.email-templates.destroy', $t) }}" style="display:inline" onsubmit="return confirm('Delete template {{ $t->code }}?')">@csrf @method('DELETE')<button class="btn sm light">Delete</button></form>
        </td>
    </tr>
    @empty<tr><td colspan="5">No templates yet — create one or re-seed (built-in fallbacks still send).</td></tr>@endforelse
</table>
</div>
@endsection
