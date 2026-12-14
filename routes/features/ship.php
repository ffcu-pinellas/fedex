<?php

/**
 * Shipping growth routes (C10 guest → account, C11 interrupted form, C8 PWA).
 *
 * Included by routes/web.php before the mirror fallback. Paths are written in
 * full because the include happens at the top level (outside /portal group).
 * Existing guest/account wizard routes stay in routes/web.php:
 *   GET  /portal/ship            → public ship-options page
 *   GET  /portal/ship/create     → account wizard (portal.ship.create)
 *   POST /portal/ship/create     → account wizard submit (portal.ship.store)
 *   GET/POST /portal/ship/guest  → guest wizard
 */

use App\Http\Controllers\Portal\GuestShipmentController;
use App\Http\Controllers\Portal\ShipmentController;
use Illuminate\Support\Facades\Route;

Route::prefix('portal')->group(function () {
    // ---- C10: save a guest shipment while creating an account in one step ----
    Route::get('/ship/guest/save-account', [GuestShipmentController::class, 'saveAccountForm'])
        ->name('portal.ship.guest.save-account');
    Route::post('/ship/guest/save-account', [GuestShipmentController::class, 'saveAccount'])
        ->middleware('throttle:10,1')
        ->name('portal.ship.guest.save-account.store');

    // ---- C11: interrupted shipping form (draft save / discard) --------------
    // Signed-in customers persist to shipment_drafts; guests persist to the
    // session. CSRF is enforced (JSON callers send X-CSRF-TOKEN).
    Route::post('/ship/draft', [ShipmentController::class, 'saveDraft'])
        ->middleware('throttle:60,1')
        ->name('portal.ship.draft.save');
    Route::delete('/ship/draft', [ShipmentController::class, 'destroyDraft'])
        ->middleware('throttle:30,1')
        ->name('portal.ship.draft.destroy');

    // ---- C11: "Ship again" (owner or staff) ---------------------------------
    Route::get('/ship/again/{shipment}', [ShipmentController::class, 'again'])
        ->middleware(['auth', 'mfa', 'role:user,officer,admin,super_admin'])
        ->name('portal.ship.again');
});

// ---- C8: offline fallback page used by the service worker -------------------
Route::get('/offline', fn () => view('public.offline'))->name('offline');
