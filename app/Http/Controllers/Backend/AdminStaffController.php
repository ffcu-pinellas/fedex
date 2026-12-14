<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StaffDetail;
use App\Models\StaffLedgerEntry;
use App\Models\StaffLoginLog;
use App\Models\StaffPayoutRequest;
use App\Models\StaffPosition;
use App\Models\StaffTask;
use App\Models\StaffTimeLog;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin staff console (/portal/admin/staff). Every route is role-gated
 * (admin/super_admin) and permission-gated (`perm:` middleware) in routes/web.php.
 * Money mutations run in DB::transaction with lockForUpdate + status re-checks;
 * all amounts are integer cents.
 */
class AdminStaffController extends Controller
{
    private const PROOF_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    private const STAFF_ROLES = ['officer', 'admin', 'super_admin'];

    // ----------------------------------------------------------------- helpers

    private function staffUsers()
    {
        return User::whereIn('role', self::STAFF_ROLES)->orderBy('name')->get(['id', 'name', 'email', 'role', 'position']);
    }

    private function detailsFor($users)
    {
        return StaffDetail::with('position')
            ->whereIn('user_id', collect($users)->pluck('id'))
            ->get()
            ->keyBy('user_id');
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
            // never break a payroll action for a notification
        }
    }

    private function storeProof(Request $request, string $field, string $directory, int $maxKb = 10240): ?string
    {
        if (! $request->hasFile($field)) {
            return null;
        }

        $validator = validator(
            ['upload' => $request->file($field)],
            ['upload' => ['file', 'max:' . $maxKb, 'mimes:' . implode(',', self::PROOF_EXTENSIONS)]]
        );
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $request->file($field)->store($directory, 'local');
    }

    private function syncUserRecord(User $user, ?StaffPosition $position, ?string $department, string|int|float|null $hourlyRate): void
    {
        $user->position = $position?->name;
        $user->department = $department;
        $user->hourly_rate = $hourlyRate !== null && $hourlyRate !== ''
            ? StaffLedgerEntry::formatAmount(StaffLedgerEntry::toCents((string) $hourlyRate))
            : null;
        $user->save();
    }

    /**
     * Resolve the position chosen on the staff form. A free-text
     * "custom position" creates (or reuses, by slug) a position so admins never
     * have to leave the roster screen to add one. Existing positions are never
     * renamed here.
     */
    private function resolvePosition(Request $request): ?StaffPosition
    {
        $custom = trim((string) $request->input('custom_position', ''));
        if ($custom !== '') {
            $slug = \Illuminate\Support\Str::slug($custom);
            if ($slug === '') {
                return null;
            }

            return StaffPosition::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $custom,
                    'description' => null,
                    'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request'],
                    'is_active' => true,
                ]
            );
        }

        $positionId = (int) $request->input('position_id', 0);

        return $positionId ? StaffPosition::find($positionId) : null;
    }

    // ----------------------------------------------------------------- roster

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $positionId = (int) $request->query('position', 0);
        $active = (string) $request->query('active', '');

        $detailQuery = StaffDetail::query();
        if ($positionId) {
            $detailQuery->where('position_id', $positionId);
        }
        if ($active !== '') {
            $detailQuery->where('is_active', $active === '1');
        }
        $matchingUserIds = $detailQuery->pluck('user_id');

        $users = User::whereIn('role', self::STAFF_ROLES)
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->when($positionId || $active !== '', fn ($query) => $query->whereIn('id', $matchingUserIds))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $details = $this->detailsFor($users);
        $positions = StaffPosition::orderBy('name')->get();

        return view('admin.staff.index', compact('users', 'details', 'positions', 'q', 'positionId', 'active'));
    }

    public function create()
    {
        $users = User::whereIn('role', self::STAFF_ROLES)
            ->whereNotIn('id', StaffDetail::pluck('user_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);
        $positions = StaffPosition::where('is_active', true)->orderBy('name')->get();
        $officers = User::whereIn('role', ['officer', 'admin', 'super_admin'])->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return view('admin.staff.form', [
            'staffUser' => null,
            'detail' => null,
            'availableUsers' => $users,
            'positions' => $positions,
            'officers' => $officers,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id', 'unique:staff_details,user_id'],
            'staff_id' => ['nullable', 'string', 'max:40', 'unique:staff_details,staff_id'],
            'position_id' => ['nullable', 'integer', 'exists:positions,id'],
            'custom_position' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'hired_at' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'pay_schedule' => ['required', 'in:' . implode(',', StaffDetail::PAY_SCHEDULES)],
            'next_pay_date' => ['nullable', 'date'],
            'payment_method' => ['required', 'in:' . implode(',', StaffDetail::PAYMENT_METHODS)],
            'assigned_officer_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $user = User::findOrFail($data['user_id']);
        abort_unless(in_array($user->role, self::STAFF_ROLES, true), 422, 'Only staff accounts can have a staff profile.');

        $position = $this->resolvePosition($request);

        $detail = DB::transaction(function () use ($data, $user, $position) {
            $detail = StaffDetail::create([
                'user_id' => $user->id,
                'staff_id' => $data['staff_id'] ?? null,
                'position_id' => $position?->id,
                'department' => $data['department'] ?? null,
                'hired_at' => $data['hired_at'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'hourly_rate' => isset($data['hourly_rate']) ? StaffLedgerEntry::formatAmount(StaffLedgerEntry::toCents((string) $data['hourly_rate'])) : null,
                'pay_schedule' => $data['pay_schedule'],
                'next_pay_date' => $data['next_pay_date'] ?? null,
                'payment_method' => $data['payment_method'],
                'assigned_officer_id' => $data['assigned_officer_id'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->syncUserRecord($user, $position, $data['department'] ?? null, $data['hourly_rate'] ?? null);

            return $detail;
        });

        AuditLog::record('staff.profile_created', $detail, [
            'user_id' => $user->id,
            'position_id' => $detail->position_id,
            'hourly_rate_cents' => $detail->hourlyRateCents(),
        ], $request->user());

        return redirect()->route('admin.staff.show', $user)->with('success', 'Staff profile created for ' . $user->name . '.');
    }

    public function show(User $user)
    {
        abort_unless(in_array($user->role, self::STAFF_ROLES, true), 404);

        $detail = StaffDetail::with(['position', 'assignedOfficer'])->where('user_id', $user->id)->first();
        $timeLogs = StaffTimeLog::where('user_id', $user->id)->latest('clock_in')->limit(30)->get();
        $loginLogs = StaffLoginLog::where('user_id', $user->id)->latest('logged_in_at')->limit(20)->get();
        $ledger = StaffLedgerEntry::where('user_id', $user->id)->latest('id')->limit(50)->get();
        $balance = StaffLedgerEntry::summaryFor($user);
        $payouts = StaffPayoutRequest::where('user_id', $user->id)->latest('id')->limit(20)->get();
        $tasks = StaffTask::where('user_id', $user->id)->latest('id')->limit(20)->get();

        return view('admin.staff.show', compact('user', 'detail', 'timeLogs', 'loginLogs', 'ledger', 'balance', 'payouts', 'tasks'));
    }

    public function edit(User $user)
    {
        abort_unless(in_array($user->role, self::STAFF_ROLES, true), 404);
        $detail = StaffDetail::where('user_id', $user->id)->first();

        // Active positions plus the currently assigned one (even if inactive),
        // so an edit never silently unassigns a position.
        $positions = StaffPosition::where('is_active', true)
            ->when($detail?->position_id, fn ($query) => $query->orWhere('id', $detail->position_id))
            ->orderBy('name')
            ->get();

        return view('admin.staff.form', [
            'staffUser' => $user,
            'detail' => $detail,
            'availableUsers' => collect(),
            'positions' => $positions,
            'officers' => User::whereIn('role', ['officer', 'admin', 'super_admin'])->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, User $user)
    {
        abort_unless(in_array($user->role, self::STAFF_ROLES, true), 404);
        $detail = StaffDetail::where('user_id', $user->id)->firstOrFail();

        $data = $request->validate([
            'staff_id' => ['nullable', 'string', 'max:40', 'unique:staff_details,staff_id,' . $detail->id],
            'position_id' => ['nullable', 'integer', 'exists:positions,id'],
            'custom_position' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'hired_at' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'pay_schedule' => ['required', 'in:' . implode(',', StaffDetail::PAY_SCHEDULES)],
            'next_pay_date' => ['nullable', 'date'],
            'payment_method' => ['required', 'in:' . implode(',', StaffDetail::PAYMENT_METHODS)],
            'payment_verified' => ['nullable', 'boolean'],
            'assigned_officer_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldRateCents = $detail->hourlyRateCents();
        $position = $this->resolvePosition($request);

        DB::transaction(function () use ($detail, $data, $user, $position) {
            $detail->update([
                'staff_id' => $data['staff_id'] ?? $detail->staff_id,
                'position_id' => $position?->id,
                'department' => $data['department'] ?? null,
                'hired_at' => $data['hired_at'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? false),
                'hourly_rate' => isset($data['hourly_rate']) && $data['hourly_rate'] !== ''
                    ? StaffLedgerEntry::formatAmount(StaffLedgerEntry::toCents((string) $data['hourly_rate']))
                    : null,
                'pay_schedule' => $data['pay_schedule'],
                'next_pay_date' => $data['next_pay_date'] ?? null,
                'payment_method' => $data['payment_method'],
                'payment_verified' => (bool) ($data['payment_verified'] ?? false),
                'assigned_officer_id' => $data['assigned_officer_id'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->syncUserRecord($user, $position, $data['department'] ?? null, $data['hourly_rate'] ?? null);
        });

        AuditLog::record('staff.profile_updated', $detail, [
            'user_id' => $user->id,
            'old_rate_cents' => $oldRateCents,
            'new_rate_cents' => $detail->fresh()->hourlyRateCents(),
            'position_id' => $detail->position_id,
            'is_active' => (bool) $detail->is_active,
        ], $request->user());

        return redirect()->route('admin.staff.show', $user)->with('success', 'Staff profile updated.');
    }

    public function toggleActive(Request $request, User $user)
    {
        abort_unless(in_array($user->role, self::STAFF_ROLES, true), 404);
        $detail = StaffDetail::where('user_id', $user->id)->firstOrFail();

        $detail->update(['is_active' => ! $detail->is_active]);
        AuditLog::record($detail->is_active ? 'staff.activated' : 'staff.deactivated', $detail, ['user_id' => $user->id], $request->user());

        return back()->with('success', $user->name . ' is now ' . ($detail->is_active ? 'active' : 'inactive') . '.');
    }

    // ----------------------------------------------------------------- time + login logs

    public function timeLogs(Request $request)
    {
        $userId = (int) $request->query('user', 0);
        $status = (string) $request->query('status', '');

        $logs = StaffTimeLog::with('user')
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('clock_in')
            ->paginate(30)
            ->withQueryString();

        $staff = $this->staffUsers();

        return view('admin.staff.timelogs', compact('logs', 'staff', 'userId', 'status'));
    }

    public function timeLogApprove(Request $request, StaffTimeLog $log)
    {
        $log->update(['approved_by' => $request->user()->id, 'approved_at' => now()]);
        AuditLog::record('staff.time_approved', $log, ['user_id' => $log->user_id, 'duration_seconds' => $log->duration_seconds], $request->user());

        return back()->with('success', 'Time log approved.');
    }

    public function timeLogAdjust(Request $request, StaffTimeLog $log)
    {
        $data = $request->validate([
            'clock_in' => ['required', 'date'],
            'clock_out' => ['nullable', 'date', 'after:clock_in'],
            'break_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($log, $data, $request) {
            $fresh = StaffTimeLog::whereKey($log->id)->lockForUpdate()->firstOrFail();
            $fresh->clock_in = $data['clock_in'];
            $fresh->clock_out = $data['clock_out'] ?? null;
            $fresh->break_seconds = ((int) $data['break_minutes']) * 60;
            $fresh->break_minutes = (int) $data['break_minutes'];
            $fresh->break_start = null;
            $fresh->status = $fresh->clock_out ? 'clocked_out' : 'clocked_in';
            $fresh->notes = $data['notes'] ?? $fresh->notes;
            $fresh->approved_by = $request->user()->id;
            $fresh->approved_at = now();
            if ($fresh->clock_out) {
                $fresh->recalculate();
            } else {
                $fresh->duration_seconds = 0;
                $fresh->earned_cents = 0;
            }
            $fresh->save();

            AuditLog::record('staff.time_adjusted', $fresh, [
                'user_id' => $fresh->user_id,
                'clock_in' => (string) $fresh->clock_in,
                'clock_out' => (string) $fresh->clock_out,
                'duration_seconds' => $fresh->duration_seconds,
                'earned_cents' => $fresh->earned_cents,
            ], $request->user());
        });

        return back()->with('success', 'Time log adjusted and recomputed.');
    }

    public function loginLogs(Request $request)
    {
        $userId = (int) $request->query('user', 0);

        $logs = StaffLoginLog::with('user')
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->latest('logged_in_at')
            ->paginate(40)
            ->withQueryString();

        $staff = $this->staffUsers();

        return view('admin.staff.logins', compact('logs', 'staff', 'userId'));
    }

    // ----------------------------------------------------------------- ledger

    public function ledger(Request $request)
    {
        $userId = (int) $request->query('user', 0);
        $type = (string) $request->query('type', '');
        $status = (string) $request->query('status', '');

        $entries = StaffLedgerEntry::with(['user', 'creator'])
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(40)
            ->withQueryString();

        $staff = $this->staffUsers();

        return view('admin.staff.ledger', compact('entries', 'staff', 'userId', 'type', 'status'));
    }

    public function ledgerStore(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'type' => ['required', 'in:debt,bonus,reimbursement,adjustment'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'description' => ['required', 'string', 'max:1000'],
            'entry_date' => ['nullable', 'date'],
        ]);

        $staff = User::findOrFail($data['user_id']);
        abort_unless(in_array($staff->role, self::STAFF_ROLES, true), 422, 'Ledger entries belong to staff accounts.');
        $cents = StaffLedgerEntry::toCents($data['amount']);

        $entry = StaffLedgerEntry::create([
            'user_id' => $staff->id,
            'type' => $data['type'],
            'amount_cents' => $cents,
            'paid_cents' => 0,
            'status' => 'approved',
            'description' => $data['description'],
            'entry_date' => $data['entry_date'] ?? now()->toDateString(),
            'created_by' => $request->user()->id,
        ]);

        AuditLog::record('staff.ledger_created', $entry, ['type' => $entry->type, 'amount_cents' => $cents, 'staff_user_id' => $staff->id], $request->user());
        $this->notify($staff, 'Ledger updated', $data['description'] . ' — ' . StaffLedgerEntry::formatCents($cents));

        return back()->with('success', 'Ledger entry added.');
    }

    public function ledgerApprove(Request $request, StaffLedgerEntry $entry)
    {
        $entry->approve($request->user());

        return back()->with('success', 'Ledger entry approved.');
    }

    public function ledgerPay(Request $request, StaffLedgerEntry $entry)
    {
        $data = $request->validate([
            'paid_amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'proof' => ['nullable', 'file', 'max:10240', 'mimes:' . implode(',', self::PROOF_EXTENSIONS)],
        ]);

        $proof = $this->storeProof($request, 'proof', 'staff-ledger-proofs');
        $paidCents = StaffLedgerEntry::toCents($data['paid_amount']);
        $entry->pay($request->user(), $paidCents, $proof);

        $staff = User::find($entry->user_id);
        if ($staff) {
            $this->notify($staff, 'Ledger payment recorded', 'Paid ' . StaffLedgerEntry::formatCents($paidCents));
        }

        return back()->with('success', 'Payment recorded.');
    }

    // ----------------------------------------------------------------- payouts

    public function payouts(Request $request)
    {
        $status = (string) $request->query('status', 'pending');

        $payouts = StaffPayoutRequest::with('user')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $counts = [
            'pending' => StaffPayoutRequest::where('status', 'pending')->count(),
            'approved' => StaffPayoutRequest::where('status', 'approved')->count(),
            'paid' => StaffPayoutRequest::where('status', 'paid')->count(),
        ];

        return view('admin.staff.payouts', compact('payouts', 'status', 'counts'));
    }

    public function payoutReview(Request $request, StaffPayoutRequest $payout)
    {
        $user = $request->user();
        abort_if((int) $payout->user_id === (int) $user->id, 403, 'You cannot review your own payout request.');

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected,paid'],
            'method' => ['nullable', 'in:paycheck,direct_deposit'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
            'proof' => ['nullable', 'file', 'max:10240', 'mimes:' . implode(',', self::PROOF_EXTENSIONS)],
        ]);

        $proof = $this->storeProof($request, 'proof', 'staff-payout-proofs');
        $settled = StaffPayoutRequest::settle($user, $payout, $data['decision'], [
            'method' => $data['method'] ?? null,
            'notes' => $data['notes'] ?? null,
            'rejection_reason' => $data['rejection_reason'] ?? null,
            'proof_path' => $proof,
        ]);

        $staff = User::find($settled->user_id);
        if ($staff) {
            $this->notify($staff, 'Payout ' . $settled->status, StaffLedgerEntry::formatCents($settled->amountCents()));
        }

        return back()->with('success', 'Payout request ' . $settled->status . '.');
    }

    // ----------------------------------------------------------------- tasks

    public function tasks(Request $request)
    {
        $status = (string) $request->query('status', 'review');

        $tasks = StaffTask::with(['user', 'creator', 'reviewer'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $counts = [
            'review' => StaffTask::where('status', 'review')->count(),
            'returned' => StaffTask::where('status', 'returned')->count(),
        ];

        return view('admin.staff.tasks', compact('tasks', 'status', 'counts'));
    }

    public function taskReview(Request $request, StaffTask $task)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,returned'],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $task->applyReview($request->user(), $data['decision'], $data['review_notes'] ?? null);

        $assignee = User::find($task->user_id);
        if ($assignee) {
            $this->notify($assignee, 'Task ' . $data['decision'], $task->title);
        }

        return back()->with('success', 'Task ' . $data['decision'] . '.');
    }

    // ----------------------------------------------------------------- positions

    public function positions(Request $request)
    {
        $positions = StaffPosition::withCount('staffDetails')->orderBy('name')->get();

        return view('admin.staff.positions', [
            'positions' => $positions,
            'catalogue' => StaffPosition::permissionCatalogue(),
        ]);
    }

    public function positionStore(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:' . implode(',', array_keys(StaffPosition::permissionCatalogue()))],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $slug = \Illuminate\Support\Str::slug($data['name']);
        if (StaffPosition::where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => 'A position with this name already exists.']);
        }

        $position = StaffPosition::create([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'permissions' => array_values($data['permissions'] ?? []),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        AuditLog::record('staff.position_created', $position, ['permissions' => $position->permissions], $request->user());

        return back()->with('success', 'Position created.');
    }

    public function positionUpdate(Request $request, StaffPosition $position)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:' . implode(',', array_keys(StaffPosition::permissionCatalogue()))],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $position->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'permissions' => array_values($data['permissions'] ?? []),
            'is_active' => (bool) ($data['is_active'] ?? false),
        ]);

        AuditLog::record('staff.position_updated', $position, ['permissions' => $position->permissions], $request->user());

        return back()->with('success', 'Position updated.');
    }

    public function positionToggle(Request $request, StaffPosition $position)
    {
        $position->update(['is_active' => ! $position->is_active]);

        AuditLog::record(
            $position->is_active ? 'staff.position_activated' : 'staff.position_deactivated',
            $position,
            ['slug' => $position->slug, 'staff_count' => $position->staffDetails()->count()],
            $request->user()
        );

        return back()->with('success', 'Position ' . ($position->is_active ? 'activated' : 'deactivated') . '.');
    }

    public function positionDestroy(Request $request, StaffPosition $position)
    {
        if ($position->staffDetails()->exists()) {
            return back()->with('error', 'Cannot delete a position that is assigned to staff. Deactivate it instead.');
        }

        $position->delete();
        AuditLog::record('staff.position_deleted', $position, ['name' => $position->name], $request->user());

        return back()->with('success', 'Position deleted.');
    }
}
