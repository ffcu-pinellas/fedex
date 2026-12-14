<?php

namespace App\Providers;

use App\Models\Shipment;
use App\Models\SupportTicket;
use App\Models\TrackingEvent;
use App\Observers\ShipmentObserver;
use App\Observers\TicketObserver;
use App\Observers\TrackingEventObserver;
use App\Support\DatabaseFilesystemAdapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem as FlysystemFilesystem;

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

        // Back the "local" disk with the database (stored_files table):
        // Render containers lose their filesystem on every redeploy,
        // which used to wipe POD photos/signatures, event photos, claim
        // evidence and every other local-disk upload. Storage::fake()
        // in tests still overrides this with a real temp directory.
        Storage::extend('local', function ($app, $config) {
            $adapter = new DatabaseFilesystemAdapter;
            $flysystem = new FlysystemFilesystem($adapter, $config['flysystem'] ?? []);

            return new FilesystemAdapter($flysystem, $adapter, $config);
        });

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
