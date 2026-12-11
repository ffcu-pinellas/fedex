<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->guest(route('portal.login'));
        }
        if ($user->role === 'super_admin') {
            return $next($request);
        }
        if (in_array($user->role, $roles, true)) {
            return $next($request);
        }
        abort(403, 'You do not have permission to access this area.');
    }
}
