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
        return view('admin.backups.index', ['backups' => $this->backups->list()]);
    }

    public function trigger(Request $request)
    {
        $r = $this->backups->create();
        AuditLog::record('backup.created', null, ['file' => $r['name'], 'tables' => $r['tables']]);
        if ($request->boolean('send_telegram')) {
            $this->telegram->sendDocument($r['path'], "Manual backup {$r['name']}");
        }
        return back()->with('success', "Backup created: {$r['name']} ({$r['tables']} tables, " . number_format($r['size']) . ' bytes).');
    }

    public function download(string $name)
    {
        $path = $this->backups->pathFor($name);
        if (!$path) abort(404);
        AuditLog::record('backup.downloaded', null, ['file' => basename($path)]);
        return response()->download($path);
    }
}
