<?php

namespace App\Providers;

use App\Models\Shipment;
use App\Models\SupportTicket;
use App\Models\TrackingEvent;
use App\Observers\ShipmentObserver;
use App\Observers\TicketObserver;
use App\Observers\TrackingEventObserver;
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

        // Tracking notifications: scan creation + shipment status/delivered_at
        // changes fan out to subscribers and (optionally) the shipment owner.
        TrackingEvent::observe(TrackingEventObserver::class);
        Shipment::observe(ShipmentObserver::class);

        // Support tickets: every source (public contact form, support page,
        // logged-in ticket create) notifies admins in-app + ops Telegram.
        SupportTicket::observe(TicketObserver::class);

        $request = request();
        if ($request->hasSession()) {
            $locale = (string) $request->session()->get('locale', '');
            if (in_array($locale, ['en', 'es'], true)) {
                app()->setLocale($locale);
            }
        }
    }
}
