<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /** Locales the UI ships with. */
    private const SUPPORTED = ['en', 'es'];

    public function handle(Request $request, Closure $next): Response
    {
        // Resolution order: session choice -> authenticated user preference ->
        // ?lang=en|es on public pages (validated, never persisted) -> app default.
        $locale = null;

        if ($request->hasSession()) {
            $locale = $request->session()->get('locale');
        }

        if (!in_array($locale, self::SUPPORTED, true)) {
            $preferred = $request->user()?->preferred_locale;
            if (in_array($preferred, self::SUPPORTED, true)) {
                $locale = $preferred;
            }
        }

        if (!in_array($locale, self::SUPPORTED, true)) {
            $query = $request->query('lang');
            if (is_string($query) && in_array($query, self::SUPPORTED, true)) {
                $locale = $query;
            }
        }

        if (!in_array($locale, self::SUPPORTED, true)) {
            $default = config('app.locale');
            $locale = in_array($default, self::SUPPORTED, true) ? $default : 'en';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}

