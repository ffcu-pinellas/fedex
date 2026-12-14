<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The app ships no Tailwind/Vite build, so use the portal-styled
        // paginator for every ->links() call instead of Laravel's Tailwind view.
        Paginator::defaultView('pagination.portal');
        Paginator::defaultSimpleView('pagination.portal');

        $request = request();
        if ($request->hasSession()) {
            $locale = (string) $request->session()->get('locale', '');
            if (in_array($locale, ['en', 'es'], true)) {
                app()->setLocale($locale);
            }
        }
    }
}
