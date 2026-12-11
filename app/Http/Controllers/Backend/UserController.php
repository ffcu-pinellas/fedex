<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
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
            'password' => ['nullable', 'string', 'min:8'],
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
        $user->update(['password' => Hash::make($temp)]);
        AuditLog::record('user.password_reset_by_admin', $user);
        return back()->with('success', 'Temporary password for ' . $user->email . ': ' . $temp . ' — share it securely; user should change it after login.');
    }
}
