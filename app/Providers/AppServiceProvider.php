<?php

namespace App\Providers;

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
        $request = request();
        if ($request->hasSession()) {
            $locale = (string) $request->session()->get('locale', '');
            if (in_array($locale, ['en', 'es'], true)) {
                app()->setLocale($locale);
            }
        }
    }
}
