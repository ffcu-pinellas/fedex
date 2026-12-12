<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user) {
            $timeout = (int) (Setting::getValue('inactivity_minutes', '60') ?: 60);
            if ($timeout > 0) {
                $last = (int) (session('last_activity_at') ?: 0);
                $path = trim($request->path(), '/');
                $isChallenge = str_starts_with($path, 'portal/security');
                if ($last > 0 && !$isChallenge && (time() - $last) > ($timeout * 60)) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                    if ($request->expectsJson()) {
                        return response()->json(['message' => 'Session expired due to inactivity.'], 401);
                    }
                    return redirect()->route('portal.login')->with('error', 'You were signed out after a period of inactivity. Please sign in again.');
                }
            }
            session(['last_activity_at' => time()]);
        }
        return $next($request);
    }
}
