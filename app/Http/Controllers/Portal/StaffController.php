<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Shipment;
use App\Models\StaffDetail;
use App\Models\StaffLedgerEntry;
use App\Models\StaffLoginLog;
use App\Models\StaffMessage;
use App\Models\StaffPayoutRequest;
use App\Models\StaffPosition;
use App\Models\StaffTask;
use App\Models\StaffTimeLog;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Staff portal: clock, messages, tasks, ledger/payouts, profile, timesheet.
 *
 * Money is integer cents everywhere; earnings use a rate snapshot taken at
 * clock-in. Mutations are transactional and audited (AuditLog also feeds the
 * existing activity-notification pipeline). Every action is capability-gated by
 * role permission OR staff position permission.
 */
class StaffController extends Controller
{
    private const CHAT_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'txt', 'csv', 'doc', 'docx', 'xls', 'xlsx'];

    private const DOCUMENT_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    /** @var array<int, StaffDetail|null> */
    private array $detailCache = [];

    // ----------------------------------------------------------------- authorisation

    private function can(User $user, string $permission): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        /** @var PermissionService $svc */
        $svc = app(PermissionService::class);

        return $svc->can($user, $permission)
            || in_array($permission, StaffDetail::positionPermissionKeys($user), true);
    }

    private function requirePerm(User $user, string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            if ($this->can($user, $permission)) {
                return;
            }
        }

        abort(403, 'You do not have permission to perform this action.');
    }

    // ----------------------------------------------------------------- helpers

    private function detail(User $user): ?StaffDetail
    {
        if (! array_key_exists($user->id, $this->detailCache)) {
            $this->detailCache[$user->id] = StaffDetail::with('position')->where('user_id', $user->id)->first();
        }

        return $this->detailCache[$user->id];
    }

    private function rateCents(User $user): int
    {
        $detail = $this->detail($user);
        if ($detail && $detail->hourly_rate !== null) {
            return $detail->hourlyRateCents();
        }

        return StaffLedgerEntry::toCents($user->hourly_rate);
    }

    private function openLog(User $user): ?StaffTimeLog
    {
        return StaffTimeLog::where('user_id', $user->id)->whereNull('clock_out')->latest('clock_in')->first();
    }

    private function notify(User $user, string $title, string $body = '', array $data = []): void
    {
        try {
            UserNotification::create([
                'user_id' => $user->id,
                'type' => 'staff',
                'title' => $title,
                'body' => $body,
                'data' => $data,
            ]);
        } catch (\Throwable) {
            // Notifications must never break the payroll action.
        }
    }

    private function recordLogin(User $user, Request $request): void
    {
        if (session('staff_portal_login_logged')) {
            return;
        }

        try {
            StaffLoginLog::create([
                'user_id' => $user->id,
                'logged_in_at' => now(),
                'ip' => \App\Support\ClientIp::fromRequest($request),
                'location' => null,
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);
        } catch (\Throwable) {
            // best effort
        }

        session(['staff_portal_login_logged' => true]);
    }

    private function storeUpload(Request $request, string $field, string $directory, array $extensions, int $maxKb = 10240): ?array
    {
        if (! $request->hasFile($field)) {
            return null;
        }

        $validator = validator(
            ['upload' => $request->file($field)],
            ['upload' => ['file', 'max:' . $maxKb, 'mimes:' . implode(',', $extensions)]]
        );
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $file = $request->file($field);
        $path = $file->store($directory, 'local');

        return [
            'path' => $path,
            'name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
        ];
    }

    private function unreadMessages(User $user): int
    {
        return StaffMessage::where('recipient_id', $user->id)->whereNull('read_at')->count();
    }

    // ----------------------------------------------------------------- dashboard

    public function dashboard(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.clock');
        $this->recordLogin($user, $request);

        $now = now();
        $open = $this->openLog($user);
        $detail = $this->detail($user);
        $balance = StaffLedgerEntry::summaryFor($user);

        $todaySeconds = StaffTimeLog::workedSecondsFor($user, $now->copy()->startOfDay(), $now->copy()->endOfDay());
        $weekSeconds = StaffTimeLog::workedSecondsFor($user, $now->copy()->startOfWeek(), $now->copy()->endOfWeek());
        $todayCents = StaffTimeLog::earnedCentsFor($user, $now->copy()->startOfDay(), $now->copy()->endOfDay());
        $weekCents = StaffTimeLog::earnedCentsFor($user, $now->copy()->startOfWeek(), $now->copy()->endOfWeek());

        $myTasks = StaffTask::where('user_id', $user->id)
            ->whereNotIn('status', ['done'])
            ->orderByRaw("CASE WHEN due_at IS NULL THEN 1 ELSE 0 END")
            ->orderBy('due_at')
            ->limit(10)
            ->get();

        $canReview = $this->can($user, 'staff.tasks.review');
        $reviewQueue = $canReview
            ? StaffTask::with('user')->where('status', 'review')->where('user_id', '!=', $user->id)->latest()->limit(10)->get()
            : collect();

        $clockedIn = StaffTimeLog::with('user')->whereNull('clock_out')->latest('clock_in')->limit(20)->get();
        $recentLogs = StaffTimeLog::where('user_id', $user->id)->latest('clock_in')->limit(10)->get();
        $unread = $this->unreadMessages($user);
        $pendingPayouts = StaffPayoutRequest::where('user_id', $user->id)->whereIn('status', ['pending', 'approved'])->latest()->get();

        return view('staff.dashboard', [
            'user' => $user,
            'detail' => $detail,
            'open' => $open,
            'elapsedSeconds' => $open ? $open->workedSeconds() : 0,
            'todaySeconds' => $todaySeconds,
            'weekSeconds' => $weekSeconds,
            'todayCents' => $todayCents,
            'weekCents' => $weekCents,
            'balance' => $balance,
            'myTasks' => $myTasks,
            'reviewQueue' => $reviewQueue,
            'clockedIn' => $clockedIn,
            'recentLogs' => $recentLogs,
            'unread' => $unread,
            'pendingPayouts' => $pendingPayouts,
            'nextPayDate' => $detail?->next_pay_date,
            'positions' => StaffPosition::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    // ----------------------------------------------------------------- clock

    public function clockIn(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.clock');

        $data = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $log = DB::transaction(function () use ($user, $request, $data) {
            // Serialise per user so two parallel requests cannot open two shifts.
            User::whereKey($user->id)->lockForUpdate()->first();

            $open = StaffTimeLog::where('user_id', $user->id)->whereNull('clock_out')->lockForUpdate()->first();
            if ($open) {
                throw ValidationException::withMessages(['clock' => 'You are already clocked in.']);
            }

            return StaffTimeLog::create([
                'user_id' => $user->id,
                'clock_in' => now(),
                'status' => 'clocked_in',
                'ip_in' => \App\Support\ClientIp::fromRequest($request),
                'lat_in' => $data['lat'] ?? null,
                'lng_in' => $data['lng'] ?? null,
                'hourly_rate_cents_snapshot' => $this->rateCents($user),
                'earned_cents' => 0,
                'duration_seconds' => 0,
                'break_seconds' => 0,
            ]);
        });

        AuditLog::record('staff.clock_in', $log, [
            'hourly_rate_cents' => $log->hourly_rate_cents_snapshot,
            'ip' => \App\Support\ClientIp::fromRequest($request),
            'lat' => $data['lat'] ?? null,
            'lng' => $data['lng'] ?? null,
        ], $user);
        $this->notify($user, __('staff.notify_clocked_in_title'), __('staff.notify_clocked_in_body', ['time' => now()->format('g:i A')]));

        return back()->with('success', __('staff.flash_clocked_in', ['time' => now()->format('g:i A')]));
    }

    public function clockOut(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.clock');

        $data = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $log = DB::transaction(function () use ($user, $request, $data) {
            $log = StaffTimeLog::where('user_id', $user->id)->whereNull('clock_out')->lockForUpdate()->first();
            if (! $log) {
                throw ValidationException::withMessages(['clock' => 'You are not clocked in.']);
            }

            $now = now();
            $breakSeconds = (int) $log->break_seconds;
            if ($log->status === 'on_break' && $log->break_start) {
                $breakSeconds += max(0, (int) $log->break_start->diffInSeconds($now));
            }

            $log->break_seconds = $breakSeconds;
            $log->break_minutes = intdiv($breakSeconds, 60);
            $log->break_start = null;
            $log->break_end = $log->status === 'on_break' ? $now : $log->break_end;
            $log->clock_out = $now;
            $log->status = 'clocked_out';
            $log->ip_out = \App\Support\ClientIp::fromRequest($request);
            $log->lat_out = $data['lat'] ?? null;
            $log->lng_out = $data['lng'] ?? null;
            if (! $log->hourly_rate_cents_snapshot) {
                $log->hourly_rate_cents_snapshot = $this->rateCents($user);
            }
            $log->recalculate();
            $log->save();

            return $log->fresh();
        });

        AuditLog::record('staff.clock_out', $log, [
            'duration_seconds' => $log->duration_seconds,
            'earned_cents' => $log->earned_cents,
            'break_seconds' => $log->break_seconds,
            'ip' => \App\Support\ClientIp::fromRequest($request),
        ], $user);
        $this->notify($user, __('staff.notify_clocked_out_title'), __('staff.notify_clocked_out_body', [
            'worked' => $this->humanSeconds($log->duration_seconds),
            'earned' => StaffLedgerEntry::formatCents($log->earned_cents),
        ]));

        return back()->with('success', __('staff.flash_clocked_out', [
            'worked' => $this->humanSeconds($log->duration_seconds),
            'earned' => StaffLedgerEntry::formatCents($log->earned_cents),
        ]));
    }

    public function breakStart(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.clock');

        $log = DB::transaction(function () use ($user) {
            $log = StaffTimeLog::where('user_id', $user->id)->whereNull('clock_out')->lockForUpdate()->first();
            if (! $log || $log->status !== 'clocked_in') {
                throw ValidationException::withMessages(['clock' => 'No active shift to break from.']);
            }
            $log->update(['break_start' => now(), 'status' => 'on_break']);

            return $log->fresh();
        });

        AuditLog::record('staff.break_start', $log, [], $user);

        return back()->with('success', __('staff.flash_break_started'));
    }

    public function breakEnd(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.clock');

        $log = DB::transaction(function () use ($user) {
            $log = StaffTimeLog::where('user_id', $user->id)->whereNull('clock_out')->lockForUpdate()->first();
            if (! $log || $log->status !== 'on_break' || ! $log->break_start) {
                throw ValidationException::withMessages(['clock' => 'You are not on break.']);
            }

            $seconds = (int) $log->break_seconds + max(0, (int) $log->break_start->diffInSeconds(now()));
            $log->update([
                'break_seconds' => $seconds,
                'break_minutes' => intdiv($seconds, 60),
                'break_start' => null,
                'break_end' => now(),
                'status' => 'clocked_in',
            ]);

            return $log->fresh();
        });

        AuditLog::record('staff.break_end', $log, ['break_seconds' => $log->break_seconds], $user);

        return back()->with('success', __('staff.flash_break_ended', ['minutes' => $log->break_minutes]));
    }

    private function humanSeconds(int $seconds): string
    {
        return intdiv($seconds, 3600) . 'h ' . intdiv($seconds % 3600, 60) . 'm';
    }

    // ----------------------------------------------------------------- messages

    public function chat(Request $request)
    {
        return $this->messages($request);
    }

    public function messages(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.chat');

        [$partner, $messages] = $this->conversation($request, $user);
        $staff = $this->chatPartners($user);
        $unread = $this->unreadMessages($user);
        $assignedOfficerId = $this->detail($user)?->assigned_officer_id;

        return view('staff.messages', compact('user', 'staff', 'partner', 'messages', 'unread', 'assignedOfficerId'));
    }

    public function messagesPoll(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.chat');

        $data = $request->validate([
            'with' => ['nullable', 'integer'],
            'after' => ['nullable', 'integer', 'min:0'],
        ]);

        $partner = null;
        if (! empty($data['with'])) {
            $partner = User::whereIn('role', ['officer', 'admin', 'super_admin'])
                ->where('is_active', true)
                ->findOrFail((int) $data['with']);
            abort_if((int) $partner->id === (int) $user->id, 422, 'Invalid conversation.');
        }

        $query = $partner
            ? StaffMessage::with('sender')->where(function ($q) use ($user, $partner) {
                $q->where(fn ($w) => $w->where('sender_id', $user->id)->where('recipient_id', $partner->id))
                    ->orWhere(fn ($w) => $w->where('sender_id', $partner->id)->where('recipient_id', $user->id));
            })
            : StaffMessage::with('sender')->whereNull('recipient_id');

        $messages = $query->where('id', '>', (int) ($data['after'] ?? 0))->orderBy('id')->limit(100)->get();

        if ($partner) {
            StaffMessage::where('recipient_id', $user->id)
                ->where('sender_id', $partner->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }

        return response()->json([
            'messages' => $messages->map(fn (StaffMessage $message) => $message->toPollArray())->values(),
            'unread' => $this->unreadMessages($user),
        ]);
    }

    public function chatSend(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.chat');

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'recipient_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $upload = $this->storeUpload($request, 'file', 'staff-chat/' . $user->id, self::CHAT_EXTENSIONS);

        abort_unless(! empty($data['body']) || $upload, 422, 'Write a message or attach a file.');

        $recipient = null;
        if (! empty($data['recipient_id'])) {
            $recipient = User::findOrFail($data['recipient_id']);
            abort_unless($recipient->isStaff() && $recipient->is_active, 422, 'You can only message active staff.');
        }

        $message = StaffMessage::create([
            'sender_id' => $user->id,
            'recipient_id' => $recipient?->id,
            'body' => $data['body'] ?? null,
            'file_path' => $upload['path'] ?? null,
            'file_name' => $upload['name'] ?? null,
            'file_mime' => $upload['mime'] ?? null,
            'file_size' => $upload['size'] ?? null,
        ]);

        if ($recipient) {
            $this->notify($recipient, __('staff.notify_new_message_title', ['name' => $user->name]), \Illuminate\Support\Str::limit((string) $message->body, 120));
        }

        AuditLog::record('staff.message_sent', $message, ['recipient_id' => $recipient?->id, 'attachment' => (bool) $upload], $user);

        return redirect()->to(route('staff.messages', $recipient ? ['with' => $recipient->id] : []))
            ->with('success', __('staff.flash_message_sent'));
    }

    public function attachment(Request $request, StaffMessage $message)
    {
        abort_unless($message->canBeViewedBy($request->user()), 403);

        if (! $message->file_path || ! Storage::disk('local')->exists($message->file_path)) {
            abort(404);
        }

        return Storage::disk('local')->download($message->file_path, $message->file_name ?: basename($message->file_path));
    }

    private function chatPartners(User $user)
    {
        return User::whereIn('role', ['officer', 'admin', 'super_admin'])
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'position']);
    }

    private function conversation(Request $request, User $user): array
    {
        $withId = (int) $request->query('with', 0);
        $partner = null;
        if ($withId) {
            $partner = User::whereIn('role', ['officer', 'admin', 'super_admin'])
                ->where('is_active', true)
                ->where('id', '!=', $user->id)
                ->findOrFail($withId);
        }

        $messages = $partner
            ? StaffMessage::with('sender')
                ->where(fn ($q) => $q->where(fn ($w) => $w->where('sender_id', $user->id)->where('recipient_id', $partner->id))
                    ->orWhere(fn ($w) => $w->where('sender_id', $partner->id)->where('recipient_id', $user->id)))
                ->orderBy('id')
                ->limit(200)
                ->get()
            : StaffMessage::with('sender')->whereNull('recipient_id')->orderBy('id')->limit(200)->get();

        if ($partner) {
            StaffMessage::where('recipient_id', $user->id)
                ->where('sender_id', $partner->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }

        return [$partner, $messages];
    }

    // ----------------------------------------------------------------- tasks

    public function tasks(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.tasks');

        $status = (string) $request->query('status', '');
        $mine = StaffTask::where('user_id', $user->id)
            ->when($status !== '' && in_array($status, StaffTask::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->latest()
            ->get();

        $canReview = $this->can($user, 'staff.tasks.review');
        $canAssign = $this->can($user, 'staff.tasks.assign') || $user->isAdmin();
        $team = $canReview
            ? StaffTask::with('user')->latest()->limit(50)->get()
            : StaffTask::with('user')->where('user_id', $user->id)->latest()->limit(50)->get();

        $staff = $canAssign
            ? User::whereIn('role', ['officer', 'admin', 'super_admin'])->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role', 'position'])
            : collect([$user]);

        return view('staff.tasks', compact('user', 'mine', 'team', 'staff', 'canReview', 'canAssign', 'status'));
    }

    public function taskShow(Request $request, StaffTask $task)
    {
        $user = $request->user();
        abort_unless(
            (int) $task->user_id === (int) $user->id || $user->isAdmin() || $this->can($user, 'staff.tasks.review'),
            403
        );

        $history = AuditLog::where('subject_type', StaffTask::class)
            ->where('subject_id', $task->id)
            ->with('user')
            ->latest()
            ->limit(50)
            ->get();

        return view('staff.task-show', compact('task', 'history', 'user'));
    }

    public function taskStore(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.tasks');

        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_at' => ['nullable', 'date'],
            'type' => ['nullable', 'in:' . implode(',', StaffTask::TYPES)],
            'priority' => ['nullable', 'in:' . implode(',', StaffTask::PRIORITIES)],
        ]);

        $assignee = User::findOrFail($data['user_id'] ?? $user->id);
        abort_unless($assignee->isStaff(), 422, 'Tasks can only be assigned to staff.');

        $isSelf = (int) $assignee->id === (int) $user->id;
        if (! $isSelf) {
            $this->requirePerm($user, 'staff.tasks.assign');
        }

        $task = StaffTask::create([
            'user_id' => $assignee->id,
            'created_by' => $user->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'due_at' => $data['due_at'] ?? null,
            'type' => $data['type'] ?? 'general',
            'priority' => $data['priority'] ?? 'normal',
            'status' => 'open',
        ]);

        AuditLog::record('staff.task_created', $task, ['title' => $task->title, 'assignee_id' => $task->user_id], $user);
        if (! $isSelf) {
            $this->notify($assignee, __('staff.notify_task_assigned_title'), $task->title);
        }

        return back()->with('success', __('staff.flash_task_created'));
    }

    public function taskUpdate(Request $request, StaffTask $task)
    {
        $user = $request->user();
        $isOwner = (int) $task->user_id === (int) $user->id;
        abort_unless($isOwner || $user->isAdmin() || $this->can($user, 'staff.tasks.review'), 403);

        $data = $request->validate(['status' => ['required', 'in:open,in_progress,done']]);

        if ($task->status === 'review') {
            throw ValidationException::withMessages(['status' => 'This task is awaiting review and cannot be changed here.']);
        }
        if ($data['status'] === 'done' && ! in_array($task->status, ['approved'], true) && ! $user->isAdmin()) {
            throw ValidationException::withMessages(['status' => 'Submit the task for review before marking it done.']);
        }

        $task->update([
            'status' => $data['status'],
            'completed_at' => $data['status'] === 'done' ? now() : null,
        ]);
        AuditLog::record('staff.task_update', $task, ['status' => $data['status']], $user);

        return back()->with('success', __('staff.flash_task_updated'));
    }

    public function taskSubmit(Request $request, StaffTask $task)
    {
        $user = $request->user();
        abort_unless((int) $task->user_id === (int) $user->id, 403);

        $data = $request->validate([
            'completion_notes' => ['required', 'string', 'max:2000'],
        ]);
        $upload = $this->storeUpload($request, 'attachment', 'staff-task-submissions/' . $user->id, self::DOCUMENT_EXTENSIONS);

        $task->submitForReview($user, $data['completion_notes'], $upload['path'] ?? null);

        if ($task->created_by && (int) $task->created_by !== (int) $user->id) {
            $creator = User::find($task->created_by);
            if ($creator) {
                $this->notify($creator, __('staff.notify_task_submitted_title'), $task->title);
            }
        }

        return back()->with('success', __('staff.flash_task_submitted'));
    }

    public function taskReview(Request $request, StaffTask $task)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.tasks.review');

        $data = $request->validate([
            'decision' => ['required', 'in:approved,returned'],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $task->applyReview($user, $data['decision'], $data['review_notes'] ?? null);

        $assignee = User::find($task->user_id);
        if ($assignee && (int) $assignee->id !== (int) $user->id) {
            $this->notify($assignee, __('staff.notify_task_reviewed_title', ['status' => $data['decision']]), $task->title);
        }

        return back()->with('success', __('staff.flash_task_reviewed', ['status' => $data['decision']]));
    }

    public function taskAttachment(Request $request, StaffTask $task, string $field)
    {
        $user = $request->user();
        abort_unless(
            (int) $task->user_id === (int) $user->id || $user->isAdmin() || $this->can($user, 'staff.tasks.review'),
            403
        );
        abort_unless(in_array($field, ['attachment', 'submission'], true), 404);

        $path = $field === 'attachment' ? $task->attachment_path : $task->submission_attachment_path;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->download($path);
    }

    // ----------------------------------------------------------------- team

    public function team(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.chat');

        $staff = User::whereIn('role', ['officer', 'admin', 'super_admin'])->orderBy('name')->get();
        $onDuty = StaffTimeLog::whereNull('clock_out')->pluck('user_id')->all();
        $details = StaffDetail::with('position')->whereIn('user_id', $staff->pluck('id'))->get()->keyBy('user_id');
        $positions = StaffPosition::where('is_active', true)->orderBy('name')->get();

        return view('staff.team', compact('user', 'staff', 'onDuty', 'details', 'positions'));
    }

    // ----------------------------------------------------------------- ledger / payouts

    public function payouts(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.payouts.request');

        $balance = StaffLedgerEntry::summaryFor($user);
        $entries = StaffLedgerEntry::with('creator')->where('user_id', $user->id)->latest('id')->limit(100)->get();
        $mine = StaffPayoutRequest::where('user_id', $user->id)->latest('id')->get();
        $canReview = $user->isAdmin() || $this->can($user, 'staff.payouts.review');
        $pending = $canReview
            ? StaffPayoutRequest::with('user')->where('status', 'pending')->oldest('id')->get()
            : collect();

        return view('staff.payouts', [
            'user' => $user,
            'detail' => $this->detail($user),
            'balance' => $balance,
            'entries' => $entries,
            'mine' => $mine,
            'pending' => $pending,
            'canReview' => $canReview,
            'suggestedCents' => $balance['available_cents'],
        ]);
    }

    public function payoutStore(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.payouts.request');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $cents = StaffLedgerEntry::toCents($data['amount']);
        $balance = StaffLedgerEntry::summaryFor($user);
        if ($cents < 1) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount of at least $0.01.']);
        }
        if ($cents > $balance['available_cents']) {
            throw ValidationException::withMessages([
                'amount' => 'Requested amount exceeds your available balance of ' . StaffLedgerEntry::formatCents($balance['available_cents']) . '.',
            ]);
        }

        $payout = DB::transaction(function () use ($user, $data, $cents) {
            $payout = StaffPayoutRequest::create([
                'user_id' => $user->id,
                'amount' => StaffLedgerEntry::formatAmount($cents),
                'amount_cents' => $cents,
                'period_start' => $data['period_start'] ?? null,
                'period_end' => $data['period_end'] ?? null,
                'status' => 'pending',
                'method' => $this->detail($user)?->payment_method ?? 'paycheck',
                'notes' => $data['notes'] ?? null,
            ]);

            $hold = StaffLedgerEntry::create([
                'user_id' => $user->id,
                'type' => 'payout_hold',
                'amount_cents' => $cents,
                'paid_cents' => 0,
                'status' => 'pending',
                'description' => 'Hold for payout request #' . $payout->id,
                'entry_date' => now()->toDateString(),
                'created_by' => $user->id,
            ]);

            $payout->update(['ledger_entry_id' => $hold->id]);

            return $payout;
        });

        AuditLog::record('staff.payout_requested', $payout, ['amount_cents' => $cents], $user);
        $this->notify($user, __('staff.notify_payout_requested_title'), __('staff.notify_payout_requested_body', [
            'amount' => StaffLedgerEntry::formatCents($cents),
        ]));

        return back()->with('success', __('staff.flash_payout_requested'));
    }

    public function payoutReview(Request $request, StaffPayoutRequest $payout)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.payouts.review');
        abort_if((int) $payout->user_id === (int) $user->id, 403, 'You cannot review your own payout request.');

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected,paid'],
            'method' => ['nullable', 'in:paycheck,direct_deposit'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $upload = $this->storeUpload($request, 'proof', 'staff-payout-proofs', self::DOCUMENT_EXTENSIONS);

        $settled = StaffPayoutRequest::settle($user, $payout, $data['decision'], [
            'method' => $data['method'] ?? null,
            'notes' => $data['notes'] ?? null,
            'rejection_reason' => $data['rejection_reason'] ?? null,
            'proof_path' => $upload['path'] ?? null,
        ]);

        $staff = User::find($settled->user_id);
        if ($staff) {
            $this->notify($staff, __('staff.notify_payout_reviewed_title', ['status' => $settled->status]), __('staff.notify_payout_reviewed_body', [
                'amount' => StaffLedgerEntry::formatCents($settled->amountCents()),
            ]));
        }

        return back()->with('success', __('staff.flash_payout_reviewed', ['status' => $settled->status]));
    }

    public function paystub(Request $request, StaffPayoutRequest $payout)
    {
        $user = $request->user();
        abort_unless((int) $payout->user_id === (int) $user->id || $user->isAdmin(), 403);

        $target = User::findOrFail($payout->user_id);
        $detail = StaffDetail::with('position')->where('user_id', $target->id)->first();

        $from = $payout->period_start ? $payout->period_start->copy()->startOfDay() : $payout->created_at->copy()->startOfWeek();
        $to = $payout->period_end ? $payout->period_end->copy()->endOfDay() : $payout->created_at->copy()->endOfWeek();

        $grossCents = StaffTimeLog::earnedCentsFor($target, $from, $to);
        $heldCents = StaffLedgerEntry::where('user_id', $target->id)->where('type', 'payout_hold')->where('amount_cents', $payout->amountCents())->sum('amount_cents');
        $netCents = $payout->amountCents();
        $deductionsCents = max(0, $grossCents - $netCents);

        return view('staff.paystub', [
            'payout' => $payout,
            'staff' => $target,
            'detail' => $detail,
            'periodStart' => $from,
            'periodEnd' => $to,
            'grossCents' => $grossCents,
            'heldCents' => (int) $heldCents,
            'deductionsCents' => $deductionsCents,
            'netCents' => $netCents,
        ]);
    }

    // ----------------------------------------------------------------- profile / timesheet

    public function profile(Request $request)
    {
        $user = $request->user();

        return view('staff.profile', [
            'user' => $user,
            'detail' => $this->detail($user),
            'positions' => StaffPosition::where('is_active', true)->orderBy('name')->get(),
            'paymentMethods' => StaffDetail::PAYMENT_METHODS,
            'paySchedules' => StaffDetail::PAY_SCHEDULES,
        ]);
    }

    public function profileUpdate(Request $request)
    {
        $user = $request->user();

        // NOTE: hourly_rate is deliberately not validated/accepted — staff can
        // never change their own pay rate. Admins do that in the staff console.
        $data = $request->validate([
            'payment_method' => ['required', 'in:' . implode(',', StaffDetail::PAYMENT_METHODS)],
            'pay_schedule' => ['required', 'in:' . implode(',', StaffDetail::PAY_SCHEDULES)],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_number' => ['nullable', 'string', 'max:40'],
            'bank_routing_number' => ['nullable', 'string', 'max:20'],
            'check_payable_to' => ['nullable', 'string', 'max:160'],
            'check_address' => ['nullable', 'string', 'max:500'],
        ]);

        $detail = StaffDetail::firstOrCreate(['user_id' => $user->id], ['is_active' => true]);

        $detail->payment_method = $data['payment_method'];
        $detail->pay_schedule = $data['pay_schedule'];
        $detail->bank_name = $data['bank_name'] ?? null;
        $detail->check_payable_to = $data['check_payable_to'] ?? null;
        $detail->check_address = $data['check_address'] ?? null;

        if (! empty($data['bank_account_number'])) {
            $digits = preg_replace('/\D+/', '', $data['bank_account_number']) ?: '';
            $detail->bank_account_number = $digits;
            $detail->bank_account_last4 = substr($digits, -4);
        }
        if (! empty($data['bank_routing_number'])) {
            $detail->bank_routing_number = preg_replace('/\D+/', '', $data['bank_routing_number']) ?: null;
        }

        $detail->save();
        $this->detailCache = [];

        AuditLog::record('staff.payment_profile_updated', $detail, [
            'payment_method' => $detail->payment_method,
            'pay_schedule' => $detail->pay_schedule,
            'has_account' => (bool) $detail->bank_account_last4,
        ], $user);

        return back()->with('success', __('staff.flash_profile_updated'));
    }

    public function timesheet(Request $request)
    {
        $user = $request->user();

        $weekStart = $request->query('week')
            ? \Illuminate\Support\Carbon::parse((string) $request->query('week'))->startOfWeek()
            : now()->startOfWeek();
        $weekEnd = $weekStart->copy()->endOfWeek();

        $logs = StaffTimeLog::where('user_id', $user->id)
            ->whereBetween('clock_in', [$weekStart, $weekEnd])
            ->orderBy('clock_in')
            ->get();

        $totalSeconds = (int) $logs->sum(fn (StaffTimeLog $log) => $log->workedSeconds());
        $totalCents = (int) $logs->sum(fn (StaffTimeLog $log) => $log->computedEarnedCents());

        // Group by day for the timesheet table.
        $byDay = $logs->groupBy(fn (StaffTimeLog $log) => $log->clock_in->toDateString());

        return view('staff.timesheet', [
            'user' => $user,
            'detail' => $this->detail($user),
            'logs' => $logs,
            'byDay' => $byDay,
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'totalSeconds' => $totalSeconds,
            'totalCents' => $totalCents,
            'prevWeek' => $weekStart->copy()->subWeek()->toDateString(),
            'nextWeek' => $weekStart->copy()->addWeek()->toDateString(),
        ]);
    }

    // ----------------------------------------------------------------- courier mode

    /** Dedicated courier/driver screen: huge buttons, scan-first, designed for phones. */
    public function courier(Request $request)
    {
        $user = $request->user();
        $this->requirePerm($user, 'staff.clock');

        $queue = Shipment::with('service')
            ->whereIn('status', ['label_created', 'in_transit', 'out_for_delivery'])
            ->where(fn ($q) => $q->whereNull('officer_id')->orWhere('officer_id', $user->id)->orWhere('officer_id', 0))
            ->latest()->limit(30)->get();
        $mine = Shipment::with('service')->where('officer_id', $user->id)->whereIn('status', ['label_created', 'in_transit', 'out_for_delivery'])->latest()->limit(30)->get();
        $deliveredToday = Shipment::where('officer_id', $user->id)->where('status', 'delivered')->whereDate('updated_at', today())->count();
        $open = $this->openLog($user);

        return view('staff.courier', compact('user', 'queue', 'mine', 'deliveredToday', 'open'));
    }
}
