<?php

namespace App\Services;

use App\Models\CronLog;
use App\Models\DeletedAccount;
use App\Models\ScheduledJob;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\SupportTicket;
use App\Models\TrackingNumber;
use App\Models\User;

class CronService
{
    public const HANDLERS = [
        'mail_drain' => 'Drain queued email',
        'stale_shipments' => 'Alert on stale shipments (>48h)',
        'pool_low' => 'Alert when tracking pool is low',
        'weekly_backup' => 'Create database backup',
        'daily_digest' => 'Daily operations digest',
        'unread_digest' => 'Unread notification digest',
        'tombstone_purge' => 'Purge old deleted-account records',
        'stored_files_purge' => 'Purge orphaned stored files',
    ];

    public function __construct(
        private MailerService $mailer,
        private NotifyService $notify,
        private BackupService $backup,
        private TelegramService $telegram,
    ) {}

    public function seedJobs(): void
    {
        $defaults = [
            ['mail_drain', 5], ['stale_shipments', 60], ['pool_low', 60],
            ['weekly_backup', 10080], ['daily_digest', 1440], ['unread_digest', 1440], ['tombstone_purge', 1440], ['stored_files_purge', 1440],
        ];
        foreach ($defaults as [$key, $mins]) {
            ScheduledJob::updateOrCreate(['name' => $key], [
                'label' => self::HANDLERS[$key] ?? $key,
                'job_key' => $key,
                'interval_minutes' => $mins,
                'is_active' => true,
            ]);
        }
    }

    /** Run one job now; updates last_run + cron log. Returns output text. */
    public function runJob(ScheduledJob $job): string
    {
        $start = microtime(true);
        try {
            $output = $this->dispatch($job->job_key);
            $status = 'success';
        } catch (\Throwable $e) {
            $output = 'ERROR: ' . $e->getMessage();
            $status = 'failed';
        }
        $ms = (int) round((microtime(true) - $start) * 1000);
        $job->forceFill(['last_run_at' => now(), 'last_status' => $status, 'last_output' => $output])->save();
        CronLog::create(['job_name' => $job->name, 'status' => $status, 'output' => $output, 'duration_ms' => $ms]);
        return $output;
    }

    /** Run every due active job. Returns lines. */
    public function runDue(): array
    {
        $lines = [];
        ScheduledJob::where('is_active', true)->get()->each(function ($job) use (&$lines) {
            if ($job->isDue()) {
                $lines[] = $job->name . ': ' . $this->runJob($job);
            }
        });
        return $lines;
    }

    public function dispatch(string $key): string
    {
        return match ($key) {
            'mail_drain' => 'Processed ' . $this->mailer->drainQueue(50) . ' queued email(s).',
            'stale_shipments' => $this->staleShipments(),
            'pool_low' => $this->poolLow(),
            'weekly_backup' => $this->weeklyBackup(),
            'daily_digest' => $this->dailyDigest(),
            'unread_digest' => $this->unreadDigest(),
            'tombstone_purge' => $this->tombstonePurge(),
            'stored_files_purge' => $this->storedFilesPurge(),
            default => 'Unknown job: ' . $key,
        };
    }

    private function staleShipments(): string
    {
        $stale = Shipment::whereNotIn('status', ['delivered', 'cancelled', 'returned'])
            ->where('updated_at', '<', now()->subHours(48))
            ->where('created_at', '<', now()->subHours(48))
            ->count();
        if ($stale > 0) {
            $this->notify->pushAdmins('exception', "Stale shipments: {$stale}", "{$stale} shipment(s) have had no update for over 48 hours.", true);
        }
        return "{$stale} stale shipment(s).";
    }

    private function poolLow(): string
    {
        $threshold = max(0, (int) Setting::getValue('pool_low_threshold', '10'));
        $available = TrackingNumber::where('status', 'available')->count();
        if ($available <= $threshold) {
            $this->notify->pushAdmins('pool_low', "Tracking pool low: {$available}", "Only {$available} available tracking number(s) remain (threshold {$threshold}). Generate more from Admin → Tracking.", true);
            return "Pool low: {$available} available.";
        }
        return "Pool OK: {$available} available.";
    }

    private function weeklyBackup(): string
    {
        // Encrypted archive only; the passphrase never leaves the admin Backups page.
        $r = $this->backup->createEncryptedArchive('scheduled');
        $this->notify->telegramEvent('backup', "Scheduled encrypted backup created: {$r['name']} ({$r['tables']} tables, {$r['customers']} customers, {$r['shipments']} shipments).");
        return "Encrypted backup {$r['name']} ({$r['size']} bytes, {$r['tables']} tables, {$r['customers']} customers, {$r['shipments']} shipments).";
    }

    private function dailyDigest(): string
    {
        $shipmentsToday = Shipment::whereDate('created_at', today())->count();
        $openTickets = SupportTicket::where('status', 'open')->count();
        $exceptions = Shipment::where('status', 'exception')->count();
        $pool = TrackingNumber::where('status', 'available')->count();
        $text = "Daily digest\nShipments today: {$shipmentsToday}\nOpen tickets: {$openTickets}\nExceptions: {$exceptions}\nTracking pool: {$pool}";
        $this->notify->pushAdmins('digest', 'Daily digest', $text, true);
        return str_replace("\n", ' | ', $text);
    }

    private function unreadDigest(): string
    {
        $users = User::whereHas('notifications', fn ($q) => $q->whereNull('read_at'))->count();
        if ($users > 0 && $this->telegram->enabled()) {
            $this->notify->telegramEvent('digest', "Unread notifications: {$users} user(s) have unread items.");
        }
        return "{$users} user(s) with unread notifications.";
    }

    private function tombstonePurge(): string
    {
        $n = DeletedAccount::where('deleted_at', '<', now()->subDays(90))->delete();
        return "Purged {$n} deleted-account record(s) older than 90 days.";
    }

    private function storedFilesPurge(): string
    {
        $n = app(StorageHousekeepingService::class)->purgeOrphans();
        return "Purged {$n} orphaned stored file(s).";
    }
}
