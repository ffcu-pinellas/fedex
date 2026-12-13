<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Shipment;
use App\Models\StaffMessage;
use App\Models\StaffPayoutRequest;
use App\Models\StaffTask;
use App\Models\StaffTimeLog;
use App\Models\User;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    private function openLog(User $user): ?StaffTimeLog
    {
        return StaffTimeLog::where('user_id', $user->id)->whereNull('clock_out')->latest()->first();
    }

    public function dashboard(Request $request)
    {
        $user = $request->user();
        $open = $this->openLog($user);
        $todayMinutes = $this->minutesBetween($user, now()->startOfDay(), now()->endOfDay());
        $weekMinutes = $this->minutesBetween($user, now()->startOfWeek(), now()->endOfWeek());
        $clockedIn = StaffTimeLog::whereNull('clock_out')->with('user')->latest()->get();
        $myTasks = StaffTask::where('user_id', $user->id)->where('status', '!=', 'done')->latest()->get();
        $unread = StaffMessage::where('recipient_id', $user->id)->whereNull('read_at')->count()
            + StaffMessage::whereNull('recipient_id')->where('sender_id', '!=', $user->id)->where('created_at', '>', $user->created_at)->count();
        $recentLogs = StaffTimeLog::where('user_id', $user->id)->latest()->limit(10)->get();
        return view('staff.dashboard', compact('user', 'open', 'todayMinutes', 'weekMinutes', 'clockedIn', 'myTasks', 'unread', 'recentLogs'));
    }

    private function minutesBetween(User $user, $from, $to): int
    {
        $logs = StaffTimeLog::where('user_id', $user->id)->whereBetween('clock_in', [$from, $to])->get();
        return $logs->sum(fn ($l) => $l->workedMinutes());
    }

    public function clockIn(Request $request)
    {
        $user = $request->user();
        abort_if($this->openLog($user), 422, 'You are already clocked in.');
        $log = StaffTimeLog::create([
            'user_id' => $user->id,
            'clock_in' => now(),
            'status' => 'clocked_in',
            'ip_in' => $request->ip(),
        ]);
        AuditLog::record('staff.clock_in', $log, ['position' => $user->position], $user);
        return back()->with('success', 'Clocked in at ' . now()->format('g:i A') . '.');
    }

    public function clockOut(Request $request)
    {
        $user = $request->user();
        $log = $this->openLog($user);
        abort_unless($log, 422, 'You are not clocked in.');
        if ($log->status === 'on_break' && $log->break_start) {
            $log->break_minutes += (int) $log->break_start->diffInMinutes(now());
            $log->break_start = null;
        }
        $log->update(['clock_out' => now(), 'status' => 'clocked_out', 'ip_out' => $request->ip()]);
        AuditLog::record('staff.clock_out', $log, ['minutes' => $log->workedMinutes()], $user);
        return back()->with('success', 'Clocked out. Worked ' . $this->humanMinutes($log->workedMinutes()) . ' this shift.');
    }

    public function breakStart(Request $request)
    {
        $log = $this->openLog($request->user());
        abort_unless($log && $log->status === 'clocked_in', 422, 'No active shift to break from.');
        $log->update(['break_start' => now(), 'status' => 'on_break']);
        AuditLog::record('staff.break_start', $log, [], $request->user());
        return back()->with('success', 'Break started.');
    }

    public function breakEnd(Request $request)
    {
        $log = $this->openLog($request->user());
        abort_unless($log && $log->status === 'on_break' && $log->break_start, 422, 'You are not on break.');
        $log->break_minutes += (int) $log->break_start->diffInMinutes(now());
        $log->update(['break_start' => null, 'break_end' => now(), 'status' => 'clocked_in']);
        AuditLog::record('staff.break_end', $log, ['break_minutes' => $log->break_minutes], $request->user());
        return back()->with('success', 'Break ended. Total break time this shift: ' . $log->break_minutes . ' minutes.');
    }

    private function humanMinutes(int $m): string
    {
        return intdiv($m, 60) . 'h ' . ($m % 60) . 'm';
    }

    public function chat(Request $request)
    {
        $user = $request->user();
        $staff = User::whereIn('role', ['officer', 'admin', 'super_admin'])->where('is_active', true)->orderBy('name')->get();
        $withId = (int) $request->query('with', 0);
        $partner = $withId ? $staff->firstWhere('id', $withId) : null;

        $messages = $partner
            ? StaffMessage::with('sender')->where(fn ($q) => $q->where(fn ($w) => $w->where('sender_id', $user->id)->where('recipient_id', $partner->id))->orWhere(fn ($w) => $w->where('sender_id', $partner->id)->where('recipient_id', $user->id)))->oldest()->limit(200)->get()
            : StaffMessage::with('sender')->whereNull('recipient_id')->oldest()->limit(200)->get();

        StaffMessage::where('recipient_id', $user->id)->whereNull('read_at')
            ->when($partner, fn ($q) => $q->where('sender_id', $partner->id))
            ->update(['read_at' => now()]);

        return view('staff.chat', compact('user', 'staff', 'partner', 'messages'));
    }

    public function chatSend(Request $request)
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'recipient_id' => ['nullable', 'integer', 'exists:users,id'],
            'file' => ['nullable', 'file', 'max:10240'],
        ]);
        abort_unless(!empty($data['body']) || $request->hasFile('file'), 422, 'Write a message or attach a file.');
        $path = $name = null;
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $path = $file->store('staff-chat/' . $request->user()->id, 'local');
            $name = $file->getClientOriginalName();
        }
        StaffMessage::create([
            'sender_id' => $request->user()->id,
            'recipient_id' => $data['recipient_id'] ?? null,
            'body' => $data['body'] ?? null,
            'file_path' => $path,
            'file_name' => $name,
        ]);
        $to = !empty($data['recipient_id']) ? '&with=' . $data['recipient_id'] : '';
        return redirect('/portal/staff/chat?' . ltrim($to, '&'))->with('success', 'Message sent.');
    }

    public function tasks(Request $request)
    {
        $user = $request->user();
        $staff = User::whereIn('role', ['officer', 'admin', 'super_admin'])->where('is_active', true)->orderBy('name')->get();
        $mine = StaffTask::where('user_id', $user->id)->latest()->get();
        $team = $user->isStaff() ? StaffTask::with('user')->where('status', '!=', 'done')->latest()->limit(30)->get() : collect();
        return view('staff.tasks', compact('user', 'staff', 'mine', 'team'));
    }

    public function taskStore(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_at' => ['nullable', 'date'],
        ]);
        abort_unless($request->user()->isStaff() && ($data['user_id'] === $request->user()->id || $request->user()->isAdmin()), 403);
        $task = StaffTask::create($data + ['created_by' => $request->user()->id, 'status' => 'open']);
        AuditLog::record('staff.task_created', $task, ['title' => $task->title, 'assignee_id' => $task->user_id], $request->user());
        return back()->with('success', 'Task created.');
    }

    public function taskUpdate(Request $request, StaffTask $task)
    {
        abort_unless($task->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $data = $request->validate(['status' => ['required', 'in:open,in_progress,done']]);
        $task->fill($data);
        if ($data['status'] === 'done') $task->completed_at = now();
        $task->save();
        AuditLog::record('staff.task_update', $task, ['status' => $data['status']], $request->user());
        return back()->with('success', 'Task updated.');
    }

    public function team(Request $request)
    {
        $staff = User::whereIn('role', ['officer', 'admin', 'super_admin'])->orderBy('name')->get();
        $onDuty = StaffTimeLog::whereNull('clock_out')->pluck('user_id')->all();
        return view('staff.team', compact('staff', 'onDuty'));
    }

    public function payouts(Request $request)
    {
        $user = $request->user();
        $mine = StaffPayoutRequest::where('user_id', $user->id)->latest()->get();
        $suggested = 0;
        if ($user->hourly_rate) {
            $mins = $this->minutesBetween($user, now()->startOfWeek(), now());
            $suggested = round($mins / 60 * (float) $user->hourly_rate, 2);
        }
        $pending = $user->isAdmin()
            ? StaffPayoutRequest::with('user')->where('status', 'pending')->latest()->get()
            : collect();
        return view('staff.payouts', compact('user', 'mine', 'suggested', 'pending'));
    }

    public function payoutStore(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $req = StaffPayoutRequest::create($data + ['user_id' => $request->user()->id, 'status' => 'pending']);
        AuditLog::record('staff.payout_request', $req, ['amount' => (string) $req->amount], $request->user());
        return back()->with('success', 'Payout request submitted for review.');
    }

    public function payoutReview(Request $request, StaffPayoutRequest $payout)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected,paid'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $payout->fill($data + ['reviewed_by' => $request->user()->id]);
        $payout->save();
        AuditLog::record('staff.payout_review', $payout, ['status' => $data['status'], 'amount' => (string) $payout->amount], $request->user());
        return back()->with('success', 'Payout request marked ' . $data['status'] . '.');
    }

    /** Dedicated courier/driver screen: huge buttons, scan-first, designed for phones. */
    public function courier(Request $request)
    {
        $user = $request->user();
        $queue = Shipment::with('service')
            ->whereIn('status', ['label_created', 'in_transit', 'out_for_delivery'])
            ->where(fn ($q) => $q->whereNull('officer_id')->orWhere('officer_id', $user->id)->orWhere('officer_id', 0))
            ->latest()->limit(30)->get();
        $mine = Shipment::with('service')->where('officer_id', $user->id)->whereIn('status', ['label_created', 'in_transit', 'out_for_delivery'])->latest()->limit(30)->get();
        $deliveredToday = Shipment::where('officer_id', $user->id)->where('status', 'delivered')->whereDate('updated_at', today())->count();
        return view('staff.courier', compact('user', 'queue', 'mine', 'deliveredToday'));
    }
}
