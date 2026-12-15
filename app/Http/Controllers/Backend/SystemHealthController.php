<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CronLog;
use App\Models\ScheduledJob;
use App\Models\Setting;
use App\Models\User;
use App\Services\BackupService;
use App\Services\ImageThumbnailService;
use App\Services\MailerService;
use App\Services\StorageHousekeepingService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin → System health: one screen answering "is everything wired up?"
 * (database latency, cron due/last runs, mail chain + test send, Telegram
 * ping, backup age, storage totals, app/PHP basics), plus the device
 * smoke-test checklist and stored-file housekeeping actions.
 */
class SystemHealthController extends Controller
{
    /** Fixed passkey/TOTP device smoke-test items. */
    public const SMOKE_ITEMS = [
        'passkey_register' => 'Register a passkey on a real device',
        'passkey_login' => 'Sign in with the passkey (passwordless)',
        'totp_enable' => 'Enable TOTP authenticator + scan QR',
        'totp_challenge' => 'Pass the TOTP challenge at next sign-in',
        'recovery_codes' => 'Save + use a recovery code',
        'email_otp_fallback' => 'Email OTP fallback challenge',
        'pin_challenge' => 'PIN challenge (staff)',
    ];

    public function __construct(
        private BackupService $backups,
        private TelegramService $telegram,
        private MailerService $mailer,
        private StorageHousekeepingService $storage,
    ) {}

    private function smokeTests(): array
    {
        $stored = json_decode((string) Setting::getValue('device_smoke_tests', '[]'), true);
        $stored = is_array($stored) ? $stored : [];
        $byKey = [];
        foreach ($stored as $row) {
            if (is_array($row) && isset($row['key'])) {
                $byKey[(string) $row['key']] = $row;
            }
        }
        $out = [];
        foreach (self::SMOKE_ITEMS as $key => $label) {
            $row = $byKey[$key] ?? null;
            $out[] = [
                'key' => $key,
                'label' => $label,
                'status' => $row['status'] ?? 'pending',
                'at' => $row['at'] ?? null,
                'by' => $row['by'] ?? null,
            ];
        }

        return $out;
    }

    public function index(Request $request)
    {
        // DB latency (timed SELECT 1)
        $dbMs = null;
        $dbOk = false;
        $dbError = null;
        try {
            $t0 = microtime(true);
            DB::select('SELECT 1');
            $dbMs = round((microtime(true) - $t0) * 1000, 1);
            $dbOk = true;
        } catch (\Throwable $e) {
            $dbError = \Illuminate\Support\Str::limit($e->getMessage(), 200);
        }

        $cronSecret = trim((string) (env('CRON_SECRET') ?: Setting::getValue('cron_secret', '')));
        $cronConfigured = $cronSecret !== '' || Schema::hasTable('scheduled_jobs');
        $jobs = Schema::hasTable('scheduled_jobs')
            ? ScheduledJob::orderBy('name')->get()
            : collect();
        $dueCount = $jobs->filter(fn ($j) => $j->isDue())->count();
        $lastCron = Schema::hasTable('cron_logs') ? CronLog::latest('id')->first() : null;

        $backupStatus = $this->backups->status();

        $telegramMe = null;
        if ($this->telegram->token() !== '') {
            try {
                $telegramMe = $this->telegram->getMe();
            } catch (\Throwable) {
                $telegramMe = null;
            }
        }

        $recentMail = Schema::hasTable('email_logs')
            ? DB::table('email_logs')->orderByDesc('id')->limit(5)->get(['id', 'recipient', 'subject', 'status', 'created_at'])
            : collect();

        return view('admin.system-health.index', [
            'dbMs' => $dbMs,
            'dbOk' => $dbOk,
            'dbError' => $dbError,
            'dbDriver' => DB::connection()->getDriverName(),
            'cronConfigured' => $cronConfigured,
            'cronSecretSet' => $cronSecret !== '',
            'jobs' => $jobs,
            'dueCount' => $dueCount,
            'lastCron' => $lastCron,
            'backupStatus' => $backupStatus,
            'mailChain' => $this->mailer->chain(),
            'mailQueueEnabled' => $this->mailer->queueEnabled(),
            'resendSet' => trim((string) Setting::getValue('resend_api_key', '')) !== '',
            'brevoSet' => trim((string) Setting::getValue('brevo_api_key', '')) !== '',
            'recentMail' => $recentMail,
            'telegramEnabled' => $this->telegram->enabled(),
            'telegramTokenSet' => $this->telegram->token() !== '',
            'telegramChats' => $this->telegram->chats(),
            'telegramMe' => $telegramMe,
            'telegramSecretSet' => $this->telegram->webhookSecret() !== '',
            'storage' => $this->storage->report(),
            'smokeTests' => $this->smokeTests(),
            'appEnv' => config('app.env'),
            'appDebug' => (bool) config('app.debug'),
            'appKeySet' => trim((string) config('app.key')) !== '',
            'phpVersion' => PHP_VERSION,
            'orphanGraceDays' => (int) (Setting::getValue('stored_files_orphan_grace_days', '7') ?: 7),
        ]);
    }

    /** Send a test email through the configured chain to the signed-in admin. */
    public function mailTest(Request $request)
    {
        $to = trim((string) $request->user()->email);
        if ($to === '') {
            return back()->withErrors(['health' => 'Your account has no email address on file.']);
        }
        try {
            $log = $this->mailer->sendPlain($to, 'System health test — ' . config('app.name'), '<p>This is a system-health test email sent from Admin → System health.</p><p>If you received this, the mail chain (' . e(implode(', ', $this->mailer->chain())) . ') is delivering.</p>', 'health_test');
        } catch (\Throwable $e) {
            return back()->withErrors(['health' => 'Test email failed: ' . \Illuminate\Support\Str::limit($e->getMessage(), 200)]);
        }
        AuditLog::record('system_health.mail_tested', null, ['to' => $to, 'status' => $log?->status]);

        return back()->with('success', $log && $log->status === 'sent'
            ? "Test email sent to {$to}."
            : "Test email queued/attempted for {$to} (status: {$log?->status}). Check recent mail below or Admin → email logs.");
    }

    /** Ping Telegram (getMe) and optionally send a test message to the ops chat. */
    public function telegramPing(Request $request)
    {
        if ($this->telegram->token() === '') {
            return back()->withErrors(['health' => 'No Telegram bot token is configured.']);
        }
        $me = null;
        try {
            $me = $this->telegram->getMe();
        } catch (\Throwable $e) {
            return back()->withErrors(['health' => 'Telegram ping failed: ' . \Illuminate\Support\Str::limit($e->getMessage(), 200)]);
        }
        AuditLog::record('system_health.telegram_pinged', null, ['bot' => $me['username'] ?? null]);

        return back()->with('success', $me
            ? 'Telegram ping OK — bot @' . ($me['username'] ?? '?') . ' is reachable.'
            : 'Telegram ping failed — the bot token was rejected or the API is unreachable.');
    }

    /** Mark one device smoke-test item passed (admin-guided, recorded with who/when). */
    public function smokeMark(Request $request)
    {
        $data = $request->validate(['key' => ['required', 'in:' . implode(',', array_keys(self::SMOKE_ITEMS))]]);
        $tests = $this->smokeTests();
        $tests = array_values(array_filter($tests, fn ($t) => $t['key'] !== $data['key']));
        $tests[] = [
            'key' => $data['key'],
            'label' => self::SMOKE_ITEMS[$data['key']],
            'status' => 'passed',
            'at' => now()->toDateTimeString(),
            'by' => $request->user()?->email,
        ];
        Setting::setValue('device_smoke_tests', json_encode($tests, JSON_UNESCAPED_SLASHES), 'text', 'system');
        Setting::flushCache();
        AuditLog::record('security.device_test_marked', null, ['key' => $data['key'], 'label' => self::SMOKE_ITEMS[$data['key']]]);

        return back()->with('success', 'Marked passed: ' . self::SMOKE_ITEMS[$data['key']] . '.');
    }

    /** Backfill ~800px WebP thumbnails for stored images that lack one. */
    public function thumbnails()
    {
        [$made, $skipped] = app(ImageThumbnailService::class)->backfill();
        AuditLog::record('storage.thumbnails_backfilled', null, ['made' => $made, 'skipped' => $skipped]);

        return back()->with('success', "Thumbnail backfill complete: {$made} created, {$skipped} skipped (already had one or not an image).");
    }

    /** Run the orphan purge now (same logic as the scheduled stored_files_purge job). */
    public function purgeOrphans()
    {
        $n = $this->storage->purgeOrphans();
        AuditLog::record('storage.orphans_purged', null, ['deleted' => $n]);

        return back()->with('success', "Orphan purge complete: {$n} unreferenced file(s) deleted.");
    }
}
