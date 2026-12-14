<?php

/**
 * Delivery feature routes (C1 delivery changes, C3 POD admin editing, G8 backups).
 *
 * Included by routes/web.php before the mirror fallback. Paths are written in
 * full because the include happens at the top level (outside the /portal
 * prefix group). routes/web.php is intentionally left untouched.
 */

use App\Http\Controllers\Backend\BackupController;
use App\Http\Controllers\Backend\DeliveryChangeAdminController;
use App\Http\Controllers\Backend\ShipmentPodController;
use App\Http\Controllers\Portal\DeliveryChangeController;
use Illuminate\Support\Facades\Route;

// ---- C1: customer submits a delivery change request (owner only) -----------
Route::middleware(['auth', 'mfa', 'role:user'])
    ->post('/portal/user/shipments/{shipment}/delivery-change', [DeliveryChangeController::class, 'store'])
    ->name('user.shipments.delivery-change.store');

// ---- C1: operations review queue, detail, approve / decline, settings ------
// Viewing and deciding is open to super_admin, admin and officer (matches the
// operations roles); changing the settings panel is restricted to admins.
Route::middleware(['auth', 'mfa', 'role:super_admin,admin,officer'])
    ->prefix('portal/admin/delivery-changes')
    ->name('admin.delivery-changes.')
    ->group(function () {
        Route::get('/', [DeliveryChangeAdminController::class, 'index'])->name('index');
        Route::post('/settings', [DeliveryChangeAdminController::class, 'updateSettings'])
            ->middleware('role:super_admin,admin')->name('settings');
        Route::get('/{deliveryChange}', [DeliveryChangeAdminController::class, 'show'])
            ->whereNumber('deliveryChange')->name('show');
        Route::post('/{deliveryChange}/approve', [DeliveryChangeAdminController::class, 'approve'])
            ->whereNumber('deliveryChange')->name('approve');
        Route::post('/{deliveryChange}/decline', [DeliveryChangeAdminController::class, 'decline'])
            ->whereNumber('deliveryChange')->name('decline');
    });

// ---- C3: admin POD editing (photo/signature/location/signer/dates) ---------
Route::middleware(['auth', 'mfa', 'role:super_admin,admin,officer', 'perm:shipments.pod'])
    ->post('/portal/admin/shipments/{shipment}/pod', [ShipmentPodController::class, 'update'])
    ->name('admin.shipments.pod.update');

// ---- G8: backup restore test (run backup + download reuse the existing -----
// /portal/admin/backups routes from routes/web.php so old links keep working).
Route::middleware(['auth', 'mfa', 'role:super_admin,admin', 'perm:backup.manage'])
    ->post('/portal/admin/backups/restore-test', [BackupController::class, 'restoreTest'])
    ->name('admin.backups.restore-test');
