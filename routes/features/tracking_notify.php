<?php

use App\Http\Controllers\Backend\TrackingNotificationController;
use App\Http\Controllers\Portal\TrackingNotifyController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tracking notifications ("Notify me" + admin controls)
|--------------------------------------------------------------------------
| Auto-included by routes/web.php before the portable mirror fallback, so the
| routes below inherit the web middleware group (session + CSRF). The public
| "Notify me" form added to the tracking views posts to portal.track.notify.
|
| Do not add the sidebar link here: the shared portal layout is owned by the
| shell/header feature and links to /portal/admin/tracking-notifications.
*/

// Public "Notify me" sign-up (number|tracking, email, phone, channels[], events[]).
Route::post('/portal/track/notify', [TrackingNotifyController::class, 'notify'])
    ->middleware('throttle:10,1')
    ->name('portal.track.notify');

// Token unsubscribe. routes/web.php registers the same method + URI earlier
// (PublicController::unsubscribeTrack); feature files load afterwards and
// RouteCollection keys routes by method + URI, so this route is the effective
// handler. It keeps the same URL and route name (portal.track.unsubscribe) but
// disables the row (active=false + unsubscribed_at) instead of deleting it.
Route::get('/portal/track/unsubscribe/{token}', [TrackingNotifyController::class, 'unsubscribe'])
    ->name('portal.track.unsubscribe');

// Admin controls: same guard style as the other /portal/admin pages.
Route::middleware(['auth', 'mfa', 'role:super_admin,admin'])
    ->prefix('portal/admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/tracking-notifications', [TrackingNotificationController::class, 'index'])
            ->name('tracking-notifications.index');
        Route::post('/tracking-notifications', [TrackingNotificationController::class, 'update'])
            ->name('tracking-notifications.update');
        Route::post('/tracking-notifications/test', [TrackingNotificationController::class, 'test'])
            ->name('tracking-notifications.test');
        Route::post('/tracking-notifications/subscribers/{subscription}/unsubscribe', [TrackingNotificationController::class, 'unsubscribeSubscriber'])
            ->name('tracking-notifications.subscribers.unsubscribe');
        Route::delete('/tracking-notifications/subscribers/{subscription}', [TrackingNotificationController::class, 'destroySubscriber'])
            ->name('tracking-notifications.subscribers.destroy');
    });
