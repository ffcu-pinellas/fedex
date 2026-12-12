<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\PermissionService;
use Illuminate\Http\Request;

class PermissionController extends Controller
{
    private const EDITABLE_ROLES = ['admin', 'officer', 'user'];

    public function __construct(private PermissionService $permissions) {}

    public function index()
    {
        $matrices = [];
        foreach (self::EDITABLE_ROLES as $role) {
            $matrices[$role] = $this->permissions->matrix($role);
        }
        return view('admin.permissions.index', ['matrices' => $matrices]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'role' => ['required', 'string', 'in:' . implode(',', self::EDITABLE_ROLES)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);
        $role = $data['role'];
        $wanted = $data['permissions'] ?? [];
        foreach (array_keys(PermissionService::CATALOGUE) as $perm) {
            if (in_array($perm, $wanted, true)) {
                $this->permissions->grant($role, $perm);
            } else {
                $this->permissions->revoke($role, $perm);
            }
        }
        AuditLog::record('permissions.updated', null, ['role' => $role, 'count' => count($wanted)]);
        return back()->with('success', "Permissions for role '{$role}' updated.");
    }
}
