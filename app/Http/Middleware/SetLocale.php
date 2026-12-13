<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = null;

        if ($request->hasSession()) {
            $locale = $request->session()->get('locale');
        }

        if (!in_array($locale, ['en', 'es'], true)) {
            $user = $request->user();
            $locale = ($user && in_array($user->preferred_locale ?? null, ['en', 'es'], true))
                ? $user->preferred_locale
                : 'en';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
