<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        // Public quote calculator: read-only, throttled, called by fetch from the guest wizard.
        $middleware->validateCsrfTokens(except: ['portal/api/quote-public']);
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('admin*') || $request->is('portal/admin*')) {
                return url('/admin/login');
            }
            if ($request->is('staff*') || $request->is('portal/officer*') || $request->is('portal/staff*')) {
                return url('/staff/login');
            }
            return route('portal.login');
        });
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->dashboardPath());
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'secure' => \App\Http\Middleware\SecureHeaders::class,
            'mfa' => \App\Http\Middleware\MfaChallenge::class,
            'perm' => \App\Http\Middleware\EnsurePermission::class,
            'activity' => \App\Http\Middleware\TrackActivity::class,
        ]);
        $middleware->append(\App\Http\Middleware\SecureHeaders::class);
        $middleware->append(\App\Http\Middleware\TrackActivity::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\SetLocale::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\SetWebAuthnRpId::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
