<h1 class="page">{{ $template->exists ? 'Edit' : 'New' }} email template</h1>

<form method="POST" action="{{ $template->exists ? route('admin.email-templates.update', $template) : route('admin.email-templates.store') }}">
    @csrf
    @if($template->exists) @method('PUT') @endif
    <div class="card">
        @unless($template->exists)
        <label class="f">Code (e.g. shipment_created)</label>
        <input type="text" name="code" value="{{ old('code', $template->code) }}" required>
        @endunless
        <label class="f">Name</label>
        <input type="text" name="name" value="{{ old('name', $template->name) }}" required>
        <label class="f">Subject (<code>{{ "{{var}}" }}</code> placeholders allowed)</label>
        <input type="text" name="subject" value="{{ old('subject', $template->subject) }}" required>
        <label class="f">Body (HTML)</label>
        <textarea name="body_html" rows="12" required>{{ old('body_html', $template->body_html) }}</textarea>
        <label class="f"><input type="checkbox" name="is_active" value="1" {{ old('is_active', $template->is_active) ? 'checked' : '' }}> Active</label>
        <p class="small">Available variables include: name, tracking_number, status, service, route, recipient_name, code, minutes, subject, reply, event, location, message, url, app_name.</p>
        <div style="display:flex;gap:8px;margin-top:12px">
            <button class="btn orange" type="submit">Save template</button>
            <a class="btn light" href="{{ route('admin.email-templates.index') }}">Cancel</a>
        </div>
    </div>
</form>
