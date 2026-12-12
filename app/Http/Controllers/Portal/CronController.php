<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\Setting;
use App\Services\CronService;
use App\Services\MailerService;
use Illuminate\Http\Request;

class CronController extends Controller
{
    /** External scheduler entry: GET/POST /cron/trigger?secret=... */
    public function trigger(Request $request, CronService $cron, MailerService $mailer)
    {
        $expected = (string) (env('CRON_SECRET') ?: Setting::getValue('cron_secret', ''));
        $given = (string) ($request->query('secret') ?: $request->header('X-Cron-Secret', ''));
        if ($expected === '' || !hash_equals($expected, $given)) {
            return response('Forbidden', 403);
        }
        // Always drain queued mail promptly, then any due scheduled jobs.
        $mail = $mailer->drainQueue(50);
        $lines = $cron->runDue();
        $out = array_merge(["mail_drain: processed {$mail} queued email(s)."], $lines);
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'output' => $out]);
        }
        return response(implode("\n", $out) . "\n", 200, ['Content-Type' => 'text/plain']);
    }

    /** Email open-tracking pixel: GET /t/o/{token} */
    public function pixel(string $token)
    {
        try {
            $log = EmailLog::where('token', $token)->first();
            if ($log && !$log->opened_at) {
                $log->forceFill(['opened_at' => now(), 'status' => $log->status === 'sent' ? 'opened' : $log->status])->save();
            }
        } catch (\Throwable) {
        }
        // 1x1 transparent GIF
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        return response($gif, 200, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store']);
    }
}
