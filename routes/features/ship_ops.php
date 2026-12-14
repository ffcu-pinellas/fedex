<?php

/**
 * Ship-ops feature routes (POD editing lives in routes/features/delivery.php).
 *
 * Auto-included by routes/web.php before the mirror fallback. Paths are written
 * in full because the include happens at the top level (outside the /portal
 * group), mirroring routes/features/delivery.php and tracking.php.
 *
 * Tracking invalidation + restore:
 *   POST /portal/admin/shipments/{shipment}/invalidate   admin.shipments.invalidate
 *   POST /portal/admin/shipments/{shipment}/restore      admin.shipments.restore
 *
 * The admin tracking-number list already has invalidate / reactivate buttons
 * (routes/web.php registers the same method + URI earlier). Those routes are
 * re-registered here so they go through ShipmentInvalidationService and keep
 * the tracking_numbers row, the shipment and the audit log in sync. As with
 * routes/features/tracking_notify.php, the later registration is the effective
 * handler while the public URL + route names stay unchanged.
 *
 * Guard: admin/super_admin, plus officers holding the shipment status/edit
 * permission (allowed by the ship-ops brief). Customers are rejected by the
 * role middleware; CSRF is part of the web group. The Telegram control surface
 * calls ShipmentInvalidationService directly and is not routed here.
 */

use App\Http\Controllers\Backend\ShipmentInvalidationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'mfa', 'role:super_admin,admin,officer', 'perm:shipments.status,shipments.edit'])
    ->prefix('portal/admin')
    ->group(function () {
        Route::post('/shipments/{shipment}/invalidate', [ShipmentInvalidationController::class, 'invalidate'])
            ->name('admin.shipments.invalidate');
        Route::post('/shipments/{shipment}/restore', [ShipmentInvalidationController::class, 'restore'])
            ->name('admin.shipments.restore');

        // Tracking-number list actions (overrides the legacy handlers in
        // routes/web.php so both surfaces invalidate/restore through the service).
        Route::post('/tracking-numbers/{trackingNumber}/invalidate', [ShipmentInvalidationController::class, 'invalidateTrackingNumber'])
            ->name('admin.tracking.invalidate');
        Route::post('/tracking-numbers/{trackingNumber}/reactivate', [ShipmentInvalidationController::class, 'reactivateTrackingNumber'])
            ->middleware('role:super_admin')
            ->name('admin.tracking.reactivate');
    });
