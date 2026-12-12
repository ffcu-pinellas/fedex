<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    public function enabled(): bool
    {
        return Setting::getValue('sms_enabled', '0') === '1'
            && trim((string) Setting::getValue('twilio_sid', '')) !== ''
            && trim((string) Setting::getValue('twilio_token', '')) !== ''
            && trim((string) Setting::getValue('twilio_from', '')) !== '';
    }

    public function send(string $to, string $message): bool
    {
        if (!$this->enabled() || trim($to) === '') return false;
        $sid = (string) Setting::getValue('twilio_sid', '');
        $token = (string) Setting::getValue('twilio_token', '');
        $from = (string) Setting::getValue('twilio_from', '');
        try {
            $resp = Http::withBasicAuth($sid, $token)
                ->asForm()
                ->timeout(20)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                    'To' => $to,
                    'From' => $from,
                    'Body' => mb_substr($message, 0, 320),
                ]);
            if (!$resp->successful()) {
                Log::warning('sms send failed', ['status' => $resp->status(), 'body' => $resp->body()]);
            }
            return $resp->successful();
        } catch (\Throwable $e) {
            Log::warning('sms send exception', ['error' => $e->getMessage()]);
            return false;
        }
    }
}
