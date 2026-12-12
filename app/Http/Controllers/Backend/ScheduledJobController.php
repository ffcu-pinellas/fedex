<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CronLog;
use App\Models\ScheduledJob;
use App\Services\CronService;
use Illuminate\Http\Request;

class ScheduledJobController extends Controller
{
    public function index()
    {
        return view('admin.jobs.index', [
            'jobs' => ScheduledJob::orderBy('name')->get(),
            'handlers' => CronService::HANDLERS,
            'logs' => CronLog::latest()->take(30)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/', 'unique:scheduled_jobs,name'],
            'label' => ['required', 'string', 'max:255'],
            'job_key' => ['required', 'string', 'in:' . implode(',', array_keys(CronService::HANDLERS))],
            'interval_minutes' => ['required', 'integer', 'min:1', 'max:10080'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        ScheduledJob::create($data);
        AuditLog::record('scheduled_job.created', null, ['name' => $data['name']]);
        return back()->with('success', 'Scheduled job created.');
    }

    public function update(Request $request, ScheduledJob $job)
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:255'],
            'job_key' => ['required', 'string', 'in:' . implode(',', array_keys(CronService::HANDLERS))],
            'interval_minutes' => ['required', 'integer', 'min:1', 'max:10080'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $job->update($data);
        AuditLog::record('scheduled_job.updated', null, ['name' => $job->name]);
        return back()->with('success', 'Scheduled job updated.');
    }

    public function destroy(ScheduledJob $job)
    {
        AuditLog::record('scheduled_job.deleted', null, ['name' => $job->name]);
        $job->delete();
        return back()->with('success', 'Scheduled job deleted.');
    }

    public function runNow(ScheduledJob $job, CronService $cron)
    {
        $output = $cron->runJob($job);
        AuditLog::record('scheduled_job.run_now', null, ['name' => $job->name]);
        return back()->with('success', "Job {$job->name} ran: " . $output);
    }
}
