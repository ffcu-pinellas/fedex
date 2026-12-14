<?php

namespace App\Http\Middleware;

use App\Models\StaffDetail;
use App\Services\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff capability gate: passes when ANY requested permission is granted either
 * by the user's role (permissions table / role_permissions) OR by their staff
 * position (positions.permissions JSON). Super-admins always pass.
 *
 * Registered per-route by class name (routes/web.php), e.g.
 *   ->middleware(EnsureStaffPermission::class.':staff.payouts.request')
 */
class EnsureStaffPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->guest('/staff/login');
        }
        if (! $user->isStaff()) {
            abort(403, 'You do not have access to the staff portal.');
        }
        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        /** @var PermissionService $svc */
        $svc = app(PermissionService::class);
        $positionPermissions = StaffDetail::positionPermissionKeys($user);

        foreach ($permissions as $permission) {
            if ($svc->can($user, $permission) || in_array($permission, $positionPermissions, true)) {
                return $next($request);
            }
        }

        abort(403, 'You do not have permission to perform this action.');
    }
}
