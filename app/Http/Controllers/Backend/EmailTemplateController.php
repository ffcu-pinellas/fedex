<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EmailTemplate;
use App\Services\MailerService;
use Illuminate\Http\Request;

class EmailTemplateController extends Controller
{
    public function index()
    {
        return view('admin.email-templates.index', [
            'templates' => EmailTemplate::orderBy('code')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.email-templates.create', ['template' => new EmailTemplate()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/', 'unique:email_templates,code'],
            'name' => ['required', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $tpl = EmailTemplate::create($data);
        AuditLog::record('email_template.created', null, ['code' => $tpl->code]);
        return redirect()->route('admin.email-templates.index')->with('success', 'Email template created.');
    }

    public function edit(EmailTemplate $template)
    {
        return view('admin.email-templates.edit', ['template' => $template]);
    }

    public function update(Request $request, EmailTemplate $template)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $template->update($data);
        AuditLog::record('email_template.updated', null, ['code' => $template->code]);
        return redirect()->route('admin.email-templates.index')->with('success', 'Email template updated.');
    }

    public function destroy(EmailTemplate $template)
    {
        AuditLog::record('email_template.deleted', null, ['code' => $template->code]);
        $template->delete();
        return back()->with('success', 'Email template deleted. (Lifecycle mail falls back to built-in copy.)');
    }

    public function test(Request $request, MailerService $mailer)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'exists:email_templates,code'],
            'recipient' => ['required', 'email'],
        ]);
        $mailer->sendTemplate($data['code'], $data['recipient'], [
            'name' => 'Test User',
            'app_name' => config('app.name'),
            'tracking_number' => '281397569145',
            'status' => 'Out for Delivery',
            'service' => 'Priority Overnight',
            'route' => 'Memphis, TN → Indianapolis, IN',
            'recipient_name' => 'Test Recipient',
            'code' => '123456',
            'minutes' => '10',
            'subject' => 'Support ticket subject',
            'reply' => 'This is a sample support reply.',
            'event' => 'Arrived at facility',
            'location' => 'Indianapolis, IN',
            'message' => 'Sample message',
            'url' => url('/reset-password/sample'),
        ]);
        AuditLog::record('email_template.test_sent', null, ['code' => $data['code'], 'recipient' => $data['recipient']]);
        return back()->with('success', 'Test email (' . $data['code'] . ') queued/sent to ' . $data['recipient'] . '. Check Admin → Email Logs in settings or the mail log.');
    }
}
