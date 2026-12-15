<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\MfaService;
use App\Services\TelegramService;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index()
    {
        return view('admin.settings.index', [
            'settings' => Setting::orderBy('section')->orderBy('key')->get()->groupBy('section'),
            'mfaSuspendedUntil' => app(MfaService::class)->globalSuspensionUntil(),
            'mfaMode' => app(MfaService::class)->mode(),
        ]);
    }

    public function update(Request $request)
    {
        // Add a brand-new key.
        if ($request->filled('add_key')) {
            $data = $request->validate([
                'add_key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/', 'unique:settings,key'],
                'add_value' => ['nullable', 'string', 'max:2000'],
                'add_type' => ['required', 'in:string,text,bool,number,secret'],
                'add_section' => ['required', 'string', 'max:60'],
            ]);
            Setting::setValue($data['add_key'], $data['add_value'] ?? '', $data['add_type'], $data['add_section']);
            AuditLog::record('settings.created', null, ['key' => $data['add_key']]);
            return back()->with('success', 'Setting "' . $data['add_key'] . '" created.');
        }

        $data = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $changed = [];
        foreach ($data['settings'] as $key => $value) {
            $setting = Setting::where('key', $key)->first();
            if (!$setting) continue;
            // Secret fields: blank submission keeps the stored secret.
            if ($setting->type === 'secret' && ($value === null || $value === '')) {
                continue;
            }
            Setting::setValue($key, $value ?? '', $setting->type, $setting->section);
            $changed[] = $key;
        }
        AuditLog::record('settings.updated', null, ['keys' => $changed]);
        return back()->with('success', 'Settings saved (' . count($changed) . ' updated).');
    }

    public function deleteKey(Request $request)
    {
        $data = $request->validate(['key' => ['required', 'string', 'exists:settings,key']]);
        Setting::where('key', $data['key'])->delete();
        Setting::flushCache();
        AuditLog::record('settings.deleted', null, ['key' => $data['key']]);
        return back()->with('success', 'Setting "' . $data['key'] . '" deleted.');
    }

    public function telegramTest(Request $request, TelegramService $telegram)
    {
        if (! $telegram->enabled()) {
            return back()->withErrors(['telegram' => 'Telegram is not enabled. Set telegram_enabled=1, telegram_bot_token and telegram_chat_id (or telegram_admin_chat_ids) first.']);
        }
        if ($telegram->token() === '' || $telegram->chats() === []) {
            return back()->withErrors(['telegram' => 'Telegram is missing its bot token or allowed chat id. Configure both settings, then try again.']);
        }
        $id = $telegram->sendTestMessage();
        AuditLog::record('telegram_test', null, ['message_id' => $id]);
        return $id
            ? back()->with('success', 'Test message sent to ' . count($telegram->chats()) . ' allowed chat(s).')
            : back()->withErrors(['telegram' => 'Telegram send failed — check the bot token, chat id and that the bot has started a conversation.']);
    }

    public function telegramSetWebhook(Request $request, TelegramService $telegram)
    {
        $url = url('/api/telegram/webhook');
        $ok = $telegram->setWebhook($url);
        AuditLog::record('telegram_webhook_set', null, ['url' => $url, 'ok' => $ok]);
        return back()->with($ok ? 'success' : 'error', $ok ? 'Webhook registered: ' . $url : 'Webhook registration failed — check telegram_bot_token.');
    }

    public function telegramDeleteWebhook(Request $request, TelegramService $telegram)
    {
        $ok = $telegram->deleteWebhook();
        return back()->with($ok ? 'success' : 'error', $ok ? 'Webhook deleted.' : 'Could not delete webhook (token missing?).');
    }

    /** Temporarily turn two-step verification off for everyone (auto-resumes). */
    public function mfaGlobalSuspend(Request $request, MfaService $mfa)
    {
        $data = $request->validate(['hours' => ['required', 'integer', 'min:1', 'max:8760']]);
        $until = $mfa->suspendGlobally((int) $data['hours']);
        AuditLog::record('mfa.globally_suspended', null, ['hours' => (int) $data['hours'], 'until' => $until->toDateTimeString()], $request->user());
        return back()->with('success', 'Two-step verification is temporarily OFF for everyone until ' . $until->format('Y-m-d H:i') . '. It resumes automatically.');
    }

    /** End a global MFA suspension immediately. */
    public function mfaGlobalResume(Request $request, MfaService $mfa)
    {
        $mfa->resumeGlobally();
        AuditLog::record('mfa.globally_resumed', null, [], $request->user());
        return back()->with('success', 'Two-step verification is back ON for everyone.');
    }
}
