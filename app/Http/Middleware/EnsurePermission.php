<?php

namespace App\Http\Middleware;

use App\Services\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->guest(route('portal.login'));
        }
        if ($user->isSuperAdmin()) {
            return $next($request);
        }
        /** @var PermissionService $svc */
        $svc = app(PermissionService::class);
        foreach ($permissions as $perm) {
            if ($svc->can($user, $perm)) {
                return $next($request);
            }
        }
        abort(403, 'You do not have permission to perform this action.');
    }
}
