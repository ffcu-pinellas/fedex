<?php

namespace App\Http\Middleware;

use App\Services\MfaService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MfaChallenge
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user) {
            return $next($request);
        }

        $path = trim($request->path(), '/');
        $allowed = [
            'portal/security', 'portal/security/challenge',
            'portal/logout', 'logout',
            'webauthn/register', 'webauthn/login',
        ];
        foreach ($allowed as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return $next($request);
            }
        }

        if ((int) session('mfa_verified_for') === (int) $user->id) {
            return $next($request);
        }

        /** @var MfaService $mfa */
        $mfa = app(MfaService::class);
        if ($mfa->challengeEnforced($user)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Two-step verification required.'], 428);
            }
            return redirect()->route('portal.security.challenge');
        }

        return $next($request);
    }
}
