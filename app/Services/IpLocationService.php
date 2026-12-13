<?php

namespace App\Services;

use App\Models\IpGeolocation;
use Illuminate\Support\Facades\Http;

class IpLocationService
{
    /** Human-readable location for an IP (cached in DB). Private IPs short-circuit. */
    public function locationFor(?string $ip): string
    {
        if (!$ip) return 'Unknown location';
        if (in_array($ip, ['127.0.0.1', '::1'], true) || preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|0\.)/', $ip)) {
            return 'Local/private network';
        }
        try {
            $row = IpGeolocation::find($ip);
            if ($row && $row->location) return $row->location;
            $resp = Http::timeout(3)->get('http://ip-api.com/json/' . urlencode($ip), ['fields' => 'status,city,regionName,country']);
            $loc = 'Unknown location';
            if ($resp->successful() && $resp->json('status') === 'success') {
                $parts = array_filter([$resp->json('city'), $resp->json('regionName'), $resp->json('country')]);
                if ($parts) $loc = implode(', ', $parts);
            }
            IpGeolocation::updateOrCreate(['ip' => $ip], ['location' => $loc]);
            return $loc;
        } catch (\Throwable) {
            return 'Unknown location';
        }
    }

    /** Format a one-line activity summary for Telegram (admin/ops only). */
    public function notifyActivity(string $action, $user = null, array $details = [], $subject = null): void
    {
        try {
            if (str_starts_with($action, 'telegram_')) return;
            $telegram = app(TelegramService::class);
            if (!$telegram->enabled()) return;
            if (\App\Models\Setting::getValue('telegram_activity_notifications', '1') !== '1') return;

            $ip = request()?->ip();
            $loc = $this->locationFor($ip);
            $who = $user ? trim(($user->name ?? '') . ' <' . ($user->email ?? '') . '>') : 'Guest/system';
            $lines = ['🔔 FedEx activity: ' . $action];
            $lines[] = 'Who: ' . $who . ($user && isset($user->role) ? ' (' . $user->role . ')' : '');
            $lines[] = 'IP: ' . ($ip ?: '—') . ' · Location: ' . $loc;
            if ($subject) {
                $label = $subject->tracking_number ?? $subject->email ?? ('#' . ($subject->getKey() ?? ''));
                $lines[] = 'Record: ' . class_basename($subject) . ' ' . $label;
            }
            $flat = [];
            foreach ($details as $k => $v) {
                if (is_array($v)) $v = implode(',', array_slice($v, 0, 5));
                $v = mb_substr((string) $v, 0, 120);
                if ($v !== '' && !preg_match('/pass|pin|otp|secret|token|card|number/i', (string) $k)) $flat[] = $k . ': ' . $v;
            }
            if ($flat) $lines[] = 'Details: ' . implode(' · ', array_slice($flat, 0, 8));
            $lines[] = 'When: ' . now()->format('Y-m-d H:i');
            $telegram->send(implode("\n", $lines));
        } catch (\Throwable) {
        }
    }
}
