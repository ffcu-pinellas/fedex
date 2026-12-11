<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $query = AuditLog::with('user')->latest();
        if ($request->filled('action')) $query->where('action', 'like', '%' . trim($request->string('action')) . '%');
        if ($request->filled('user_id')) $query->where('user_id', $request->integer('user_id'));
        return view('admin.audit.index', ['logs' => $query->paginate(30)->withQueryString()]);
    }

    public function export(): StreamedResponse
    {
        $rows = AuditLog::with('user')->latest()->take(5000)->get();
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'when', 'actor', 'role', 'action', 'subject', 'ip']);
            foreach ($rows as $r) {
                fputcsv($out, [$r->id, $r->created_at, $r->user?->email, $r->actor_role, $r->action, trim(($r->subject_type ?? '') . '#' . ($r->subject_id ?? '')), $r->ip]);
            }
            fclose($out);
        }, 'audit-log.csv', ['Content-Type' => 'text/csv']);
    }
}
