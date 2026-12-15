<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\BackupService;
use App\Services\TelegramService;
use Illuminate\Http\Request;

class BackupController extends Controller
{
    public function __construct(private BackupService $backups, private TelegramService $telegram) {}

    public function index()
    {
        return view('admin.backups.index', [
            'backups' => $this->backups->list(),
            'status' => $this->backups->status(),
        ]);
    }

    /**
     * "Run backup now": creates an encrypted archive and records a backup run.
     * Telegram (when ticked) only ever receives the encrypted archive; the
     * passphrase is never sent or logged.
     */
    public function trigger(Request $request)
    {
        try {
            $r = $this->backups->createEncryptedArchive('manual');
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['backup' => 'Backup failed: ' . \Illuminate\Support\Str::limit($e->getMessage(), 200)]);
        }

        AuditLog::record('backup.created', null, [
            'file' => $r['name'],
            'encrypted' => true,
            'size' => $r['size'],
            'tables' => $r['tables'],
            'customers' => $r['customers'],
            'shipments' => $r['shipments'],
        ]);

        $sent = false;
        if ($request->boolean('send_telegram')) {
            try {
                // Encrypted archive only — never the passphrase, never plaintext SQL.
                $contents = isset($r['disk_path']) ? $this->backups->readContents($r['name']) : null;
                $sent = $contents !== null && $contents !== ''
                    ? (bool) $this->telegram->sendDocumentContents($contents, $r['name'], "Encrypted backup {$r['name']} — open with the passphrase shown on Admin → Backups.")
                    : (bool) $this->telegram->sendDocument($r['path'], "Encrypted backup {$r['name']} — open with the passphrase shown on Admin → Backups.");
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $msg = "Encrypted backup created: {$r['name']} ({$r['tables']} tables, {$r['customers']} customers, {$r['shipments']} shipments, " . number_format($r['size']) . ' bytes).';
        if ($request->boolean('send_telegram')) {
            $msg .= $sent
                ? ' Encrypted archive sent to the Telegram ops chat.'
                : ' Telegram send failed — check the bot settings; the backup is saved locally.';
        }

        return back()->with('success', $msg);
    }

    /** Decrypt + verify the newest encrypted archive without touching the live DB. */
    public function restoreTest()
    {
        $result = $this->backups->restoreTest();

        AuditLog::record('backup.restore_tested', null, [
            'ok' => (bool) $result['ok'],
            'archive' => $result['archive'] ?? null,
            'integrity' => $result['integrity'] ?? [],
            'dump_counts' => $result['dump_counts'] ?? [],
            'live_counts' => $result['live_counts'] ?? [],
            'message' => $result['message'] ?? '',
        ]);

        return $result['ok']
            ? back()->with('success', 'Restore test passed: ' . $result['message'])
            : back()->withErrors(['backup' => 'Restore test failed: ' . ($result['message'] ?? 'unknown error')]);
    }

    public function download(string $name)
    {
        $path = $this->backups->pathFor($name);
        if (! $path) {
            abort(404);
        }
        $safe = basename($name);
        AuditLog::record('backup.downloaded', null, ['file' => $safe, 'encrypted' => str_ends_with($safe, BackupService::ARCHIVE_EXT)]);

        if (str_starts_with($path, 'backups/')) {
            return \Illuminate\Support\Facades\Storage::disk('local')->download($path, $safe);
        }

        return response()->download($path);
    }
}
