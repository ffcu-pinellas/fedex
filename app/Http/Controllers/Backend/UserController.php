<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LoginActivity;
use App\Models\User;
use App\Services\UserDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::withCount(['shipments', 'assignedShipments'])->latest();
        if ($request->filled('role')) $query->where('role', $request->string('role'));
        if ($request->filled('q')) {
            $q = trim($request->string('q'));
            $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
        }
        return view('admin.users.index', [
            'users' => $query->paginate(20)->withQueryString(),
            'supervisors' => User::whereIn('role', ['super_admin', 'admin'])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:' . implode(',', User::ROLES)],
            'branch' => ['nullable', 'string', 'max:100'],
            'supervisor_id' => ['nullable', 'exists:users,id'],
            'password' => ['nullable', 'string', AuthController::passwordRule()],
        ]);
        if ($data['role'] === 'super_admin' && ! $request->user()->isSuperAdmin()) {
            return back()->withErrors(['role' => 'Only a Super-Admin can create another Super-Admin.']);
        }
        $data['password'] = Hash::make($data['password'] ?: Str::random(16));
        $data['is_active'] = true;
        $user = User::create($data);
        AuditLog::record('user.created', $user, ['role' => $user->role]);
        return back()->with('success', 'Account created for ' . $user->name . ' (' . $user->role . ').');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:' . implode(',', User::ROLES)],
            'branch' => ['nullable', 'string', 'max:100'],
            'supervisor_id' => ['nullable', 'exists:users,id'],
        ]);
        if ($user->isSuperAdmin() && ! $request->user()->isSuperAdmin()) {
            return back()->withErrors(['role' => 'Only a Super-Admin can edit a Super-Admin.']);
        }
        if ($data['role'] === 'super_admin' && ! $request->user()->isSuperAdmin()) {
            return back()->withErrors(['role' => 'Only a Super-Admin can grant Super-Admin.']);
        }
        $user->update($data);
        AuditLog::record('user.updated', $user);
        return back()->with('success', 'Account updated.');
    }

    public function toggleActive(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->withErrors(['user' => 'You cannot suspend your own account.']);
        }
        if ($user->isSuperAdmin()) {
            return back()->withErrors(['user' => 'A Super-Admin account cannot be suspended.']);
        }
        $user->update(['is_active' => ! $user->is_active]);
        AuditLog::record($user->is_active ? 'user.activated' : 'user.suspended', $user);
        return back()->with('success', $user->name . ($user->is_active ? ' activated.' : ' suspended.'));
    }

    public function resetPassword(User $user)
    {
        $temp = Str::random(12);
        $user->forceFill([
            'password' => Hash::make($temp),
            'otp_code' => null,
            'otp_expires_at' => null,
        ])->save();
        AuthController::revokeUserSessions($user);
        AuditLog::record('user.password_reset_by_admin', $user);
        return back()->with('success', 'Temporary password for ' . $user->email . ': ' . $temp . ' — share it securely; user should change it after login.');
    }

    public function show(User $user)
    {
        $user->loadCount(['shipments', 'assignedShipments', 'documents']);

        $incomingQuery = \App\Models\Shipment::with('service')
            ->where(fn ($w) => $w->where('recipient_email', $user->email)
                ->orWhere(fn ($w2) => $w2->where('recipient_name', $user->name)->where('user_id', '!=', $user->id)))
            ->where('user_id', '!=', $user->id);
        $incoming = (clone $incomingQuery)->latest()->take(10)->get();

        $ticketQuery = \App\Models\SupportTicket::where(function ($w) use ($user) {
            $w->where('user_id', $user->id)->orWhere('email', $user->email);
        });
        $tickets = (clone $ticketQuery)->latest()->take(10)->get();
        $payments = \App\Models\PaymentCapture::with('shipment')->where('user_id', $user->id)->latest()->take(10)->get();
        $templates = $user->templates()->latest()->get();

        $stats = [
            'shipments' => (int) $user->shipments_count,
            'active' => $user->shipments()->whereNotIn('status', ['delivered', 'cancelled', 'returned'])->count(),
            'delivered' => $user->shipments()->where('status', 'delivered')->count(),
            'incoming' => (clone $incomingQuery)->count(),
            'claims_open' => \App\Models\Claim::where('user_id', $user->id)->whereIn('status', ['open', 'in_review'])->count(),
            'tickets_open' => (clone $ticketQuery)->whereIn('status', ['open', 'in_progress'])->count(),
            'charged' => (float) \App\Models\PaymentCapture::where('user_id', $user->id)->where('status', 'charged')->sum('amount'),
            'templates' => $templates->count(),
            'documents' => (int) $user->documents_count,
        ];

        return view('admin.users.show', [
            'account' => $user,
            'recentShipments' => $user->shipments()->with('service')->latest()->take(10)->get(),
            'activities' => LoginActivity::where('user_id', $user->id)->latest()->take(15)->get(),
            'audit' => AuditLog::with('user')
                ->where(function ($w) use ($user) {
                    $w->where('user_id', $user->id)
                        ->orWhere(fn ($w2) => $w2->where('subject_type', User::class)->where('subject_id', $user->id));
                })
                ->latest()->take(20)->get(),
            'passkeys' => $user->webAuthnCredentials()->get(),
            'templates' => $templates,
            'incomingShipments' => $incoming,
            'userClaims' => \App\Models\Claim::where('user_id', $user->id)->latest()->take(10)->get(),
            'userTickets' => $tickets,
            'userPayments' => $payments,
            'stats' => $stats,
            'supervisors' => User::whereIn('role', ['super_admin', 'admin'])->orderBy('name')->get(),
            'services' => \App\Models\Service::orderBy('sort_order')->get(),
        ]);
    }

    /** Permanent hard deletion with tombstone (typed-email confirmation). */
    public function destroy(Request $request, User $user, UserDeletionService $deleter)
    {
        $data = $request->validate([
            'confirm_email' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        if (mb_strtolower(trim($data['confirm_email'])) !== mb_strtolower(trim($user->email))) {
            return back()->withErrors(['confirm_email' => 'The confirmation email does not match this account.']);
        }
        $result = $deleter->delete($user, $request->user(), $data['reason'] ?? null);
        if (!$result['ok']) {
            return back()->withErrors(['user' => $result['message']]);
        }
        return redirect()->route('admin.users.index')->with('success', $result['message'] . ' The email now receives a deleted-account error at sign-in/registration until restored or purged.');
    }

    public function forceLogout(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->withErrors(['user' => 'You cannot force-logout your own session here.']);
        }
        AuthController::revokeUserSessions($user);
        AuditLog::record('user.force_logout', $user);
        return back()->with('success', 'All sessions for ' . $user->email . ' were revoked.');
    }

    public function impersonate(Request $request, User $user)
    {
        $actor = $request->user();
        if ($user->id === $actor->id) {
            return back()->withErrors(['user' => 'You cannot impersonate yourself.']);
        }
        if (!$user->is_active) {
            return back()->withErrors(['user' => 'Suspended accounts cannot be impersonated.']);
        }
        if ($user->isSuperAdmin() && !$actor->isSuperAdmin()) {
            return back()->withErrors(['user' => 'Only a Super-Admin can impersonate a Super-Admin.']);
        }
        if ($request->session()->has('impersonator_id')) {
            return back()->withErrors(['user' => 'Stop the current impersonation first.']);
        }
        $request->session()->put('impersonator_id', $actor->id);
        $request->session()->put('impersonator_name', $actor->name);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('mfa_verified_for', $user->id);
        AuditLog::record('user.impersonation_started', $user, ['impersonator_id' => $actor->id]);
        return redirect($user->dashboardPath())->with('success', 'Now viewing as ' . $user->name . ' (' . $user->email . '). Stop impersonation any time from the banner.');
    }

    public function stopImpersonation(Request $request)
    {
        $impersonatorId = $request->session()->get('impersonator_id');
        if (!$impersonatorId) {
            return redirect()->route('portal.login');
        }
        $admin = User::find($impersonatorId);
        AuditLog::record('user.impersonation_stopped', $admin);
        $request->session()->forget(['impersonator_id', 'impersonator_name', 'mfa_verified_for']);
        if (!$admin) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('portal.login');
        }
        Auth::login($admin);
        $request->session()->regenerate();
        $request->session()->put('mfa_verified_for', $admin->id);
        return redirect($admin->dashboardPath())->with('success', 'Impersonation stopped. You are back as ' . $admin->name . '.');
    }
}
