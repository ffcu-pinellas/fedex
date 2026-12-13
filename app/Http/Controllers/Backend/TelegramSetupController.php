<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\TelegramService;
use Illuminate\Http\Request;

class TelegramSetupController extends Controller
{
    public function setup(TelegramService $telegram)
    {
        $me = null;
        $status = ['enabled' => $telegram->enabled()];
        try { $me = $telegram->getMe(); } catch (\Throwable) { $me = null; }
        return view('admin.telegram.setup', [
            'telegram' => $telegram,
            'me' => $me,
            'status' => $status,
            'tokenSet' => filled(Setting::getValue('telegram_bot_token', '') ?: env('TELEGRAM_BOT_TOKEN')),
            'chatSet' => filled(Setting::getValue('telegram_chat_id', '') ?: env('TELEGRAM_CHAT_ID')),
            'adminChats' => Setting::getValue('telegram_admin_chat_ids', ''),
            'secretSet' => filled(Setting::getValue('telegram_webhook_secret', '')),
            'activityOn' => Setting::getValue('telegram_activity_notifications', '1') === '1',
            'webhookUrl' => url('/api/telegram/webhook'),
        ]);
    }
}
