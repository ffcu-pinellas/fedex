<h1 class="page">{{ $template->exists ? 'Edit' : 'New' }} {{ __('ui.admin.email-templates.email_template') }}</h1>

<form method="POST" action="{{ $template->exists ? route('admin.email-templates.update', $template) : route('admin.email-templates.store') }}">
    @csrf
    @if($template->exists) @method('PUT') @endif
    <div class="card">
        @unless($template->exists)
        <label class="f">{{ __('ui.admin.email-templates.code_e_g_shipment_created') }}</label>
        <input type="text" name="code" value="{{ old('code', $template->code) }}" required>
        @endunless
        <label class="f">Name</label>
        <input type="text" name="name" value="{{ old('name', $template->name) }}" required>
        <label class="f">{{ __('ui.admin.email-templates.subject') }}<code>@{{var}}</code> {{ __('ui.admin.email-templates.placeholders_allowed') }}</label>
        <input type="text" name="subject" value="{{ old('subject', $template->subject) }}" required>
        <label class="f">{{ __('ui.admin.email-templates.body_html') }}</label>
        <textarea name="body_html" rows="12" required>{{ old('body_html', $template->body_html) }}</textarea>
        <label class="f"><input type="checkbox" name="is_active" value="1" {{ old('is_active', $template->is_active) ? 'checked' : '' }}> {{ __('ui.common.status.active') }}</label>
        <p class="small">{{ __('ui.admin.email-templates.available_variables_include_name_tracking_numb') }}</p>
        <div style="display:flex;gap:8px;margin-top:12px">
            <button class="btn orange" type="submit">{{ __('ui.common.actions.save_template') }}</button>
            <a class="btn light" href="{{ route('admin.email-templates.index') }}">{{ __('ui.common.actions.cancel') }}</a>
        </div>
    </div>
</form>
