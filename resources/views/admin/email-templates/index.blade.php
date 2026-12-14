@extends('layouts.portal')
@section('title', __('ui.common.nav.email_templates'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.email_templates') }}</h1>
<p class="subtitle">{{ __('ui.admin.email-templates.lifecycle_emails_are_fully_editable_here_place') }} <code>@{{ tracking_number }}</code>. Delivery uses the chain in Settings → Mail (Resend → Brevo → SMTP). Opens are tracked per message.</p>

<a class="btn orange sm" href="{{ route('admin.email-templates.create') }}">{{ __('ui.admin.email-templates.new_template') }}</a>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.admin.email-templates.send_a_test_email') }}</h2>
    <form method="POST" action="{{ route('admin.email-templates.test') }}">
        @csrf
        <div class="frow">
            <div><label class="f">{{ __('ui.common.fields.template') }}</label>
                <select name="code">@foreach($templates as $t)<option value="{{ $t->code }}">{{ $t->code }} — {{ $t->name }}</option>@endforeach</select></div>
            <div><label class="f">{{ __('ui.admin.email-templates.send_to') }}</label><input type="email" name="recipient" value="{{ auth()->user()->email }}" required></div>
        </div>
        <button class="btn sm" style="margin-top:10px">{{ __('ui.common.actions.send_test') }}</button>
    </form>
</div>

<div class="card" style="padding:0;overflow-x:auto">
<div class="table-scroll">
<table class="tbl">
    <tr><th>Code</th><th>Name</th><th>Subject</th><th>{{ __('ui.common.status.active') }}</th><th>{{ __('ui.common.fields.actions') }}</th></tr>
    @forelse($templates as $t)
    <tr>
        <td><code>{{ $t->code }}</code></td><td>{{ $t->name }}</td><td>{{ $t->subject }}</td>
        <td>{{ $t->is_active ? 'Yes' : 'No' }}</td>
        <td>
            <a class="btn sm light" href="{{ route('admin.email-templates.edit', $t) }}">Edit</a>
            <form method="POST" action="{{ route('admin.email-templates.destroy', $t) }}" style="display:inline" onsubmit="return confirm('Delete template {{ $t->code }}?')">@csrf @method('DELETE')<button class="btn sm light">{{ __('ui.common.actions.delete') }}</button></form>
        </td>
    </tr>
    @empty<tr><td colspan="5">{{ __('ui.admin.email-templates.no_templates_yet_create_one_or_re_seed_built_i') }}</td></tr>@endforelse
</table>
</div>
</div>
@endsection
