<?php

use App\Http\Controllers\Api\PublicApiController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Backend\AuditLogController;
use App\Http\Controllers\Backend\DashboardController;
use App\Http\Controllers\Backend\LocationController;
use App\Http\Controllers\Backend\ServiceController;
use App\Http\Controllers\Backend\SettingController;
use App\Http\Controllers\Backend\ShipmentController;
use App\Http\Controllers\Backend\TicketController;
use App\Http\Controllers\Backend\TrackingEventController;
use App\Http\Controllers\Backend\TrackingNumberController;
use App\Http\Controllers\Backend\UserController;
use App\Http\Controllers\Portal\DashboardController as PortalDashboardController;
use App\Http\Controllers\Portal\PublicController;
use App\Http\Controllers\Portal\ShipmentController as PortalShipmentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $home = base_path('fedex-mirror/www.fedex.com/en-us/home.html');
    if (is_file($home)) {
        return response()->file($home, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
    return redirect('/portal/login');
});

Route::get('/ping', fn () => response('pong', 200, ['Content-Type' => 'text/plain']));

Route::get('/portal', fn () => redirect()->guest(auth()->check() ? auth()->user()->dashboardPath() : '/portal/login'));

Route::get('/secure-login', [AuthController::class, 'showLogin'])->middleware('guest')->name('secure.login');
Route::get('/secure-login/{locale}', [AuthController::class, 'showLogin'])->middleware('guest')->name('secure.login.locale');
Route::post('/secure-login', [AuthController::class, 'login'])->middleware(['guest', 'throttle:10,1'])->name('secure.login.post');
Route::post('/secure-login/{locale}', [AuthController::class, 'login'])->middleware(['guest', 'throttle:10,1'])->name('secure.login.post.locale');
Route::get('/register', [AuthController::class, 'showRegister'])->middleware('guest')->name('register.alias');
Route::get('/register/{path}', [AuthController::class, 'showRegister'])->middleware('guest')->where('path', '.*')->name('register.alias.path');
Route::post('/register', [AuthController::class, 'register'])->middleware(['guest', 'throttle:6,1'])->name('register.alias.post');

// Laravel password broker expects these conventional route names
Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->middleware('guest')->name('password.reset');
Route::post('/reset-password', [AuthController::class, 'reset'])->middleware(['guest', 'throttle:6,1'])->name('password.update');
Route::get('/forgot-password', [AuthController::class, 'showForgot'])->middleware('guest')->name('password.request');
Route::post('/forgot-password', [AuthController::class, 'sendReset'])->middleware(['guest', 'throttle:6,1'])->name('password.email');

// FedEx Delivery Manager enrollment app cannot run on our domain (external JS APIs) — send users into registration
Route::get('/fdmenrollment', fn () => redirect('/register'))->name('fdmenrollment.index');
Route::get('/fdmenrollment/{path}', fn () => redirect('/register'))->where('path', '.*')->name('fdmenrollment.catchall');

// FedEx secure-login forgot alias used by the real FedEx login page
Route::get('/forgot-login-password', [AuthController::class, 'showForgot'])->middleware('guest')->name('forgot.fedex');
Route::get('/forgot-login-password/{locale}', [AuthController::class, 'showForgot'])->middleware('guest')->name('forgot.fedex.locale');

// Role-separated sign-in entry points so credentials never conflict
Route::get('/admin/login', [AuthController::class, 'showAdminLogin'])->middleware('guest')->name('admin.login');
Route::post('/admin/login', [AuthController::class, 'loginAdmin'])->middleware(['guest', 'throttle:10,1'])->name('admin.login.post');
Route::get('/staff/login', [AuthController::class, 'showStaffLogin'])->middleware('guest')->name('staff.login');
Route::post('/staff/login', [AuthController::class, 'loginStaff'])->middleware(['guest', 'throttle:10,1'])->name('staff.login.post');
Route::get('/portal/admin/login', [AuthController::class, 'showAdminLogin'])->middleware('guest')->name('portal.admin.login');
Route::post('/portal/admin/login', [AuthController::class, 'loginAdmin'])->middleware(['guest', 'throttle:10,1'])->name('portal.admin.login.post');
Route::get('/portal/staff/login', [AuthController::class, 'showStaffLogin'])->middleware('guest')->name('portal.staff.login');
Route::get('/admin', function () {
    if (! auth()->check()) {
        return redirect('/admin/login');
    }
    return redirect(auth()->user()->dashboardPath());
})->name('admin.entry');
Route::get('/staff', function () {
    if (! auth()->check()) {
        return redirect('/staff/login');
    }
    return redirect(auth()->user()->dashboardPath());
})->name('staff.entry');

// FedEx detailed-tracking entry points (real FedEx redirects /fedextrack/no-results-found -> /wtrk/track/)
Route::get('/fedextrack/no-results-found', [PublicController::class, 'trackPage'])->name('fedextrack.noResults');
Route::get('/fedextrack', [PublicController::class, 'trackPage'])->name('fedextrack.index');
Route::get('/fedextrack/{path}', [PublicController::class, 'trackPage'])->where('path', '.*')->name('fedextrack.catchall');
Route::get('/wtrk/track', [PublicController::class, 'trackPage'])->name('wtrk.track');
Route::get('/wtrk/track/{path}', [PublicController::class, 'trackPage'])->where('path', '.*')->name('wtrk.catchall');

Route::prefix('portal')->group(function () {
    Route::get('/track', [PublicController::class, 'trackPage'])->name('portal.track.page');
    Route::get('/locations', [PublicController::class, 'locationsPage'])->name('portal.locations.page');
    Route::get('/support', [PublicController::class, 'supportPage'])->name('portal.support.page');
    Route::get('/search', [PublicController::class, 'searchPage'])->name('portal.search.page');

    Route::prefix('api')->group(function () {
        Route::get('track/{number}', [PublicApiController::class, 'track'])->middleware('throttle:30,1');
        Route::get('locations', [PublicApiController::class, 'locations'])->middleware('throttle:60,1');
        Route::get('csrf', [PublicApiController::class, 'csrf']);
    });

    Route::post('/support/chat', [PublicController::class, 'chat'])->middleware('throttle:20,1')->name('portal.support.chat');
    Route::post('/support/ticket', [PublicController::class, 'ticket'])->middleware('throttle:6,1')->name('portal.support.ticket');

    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('portal.login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('portal.login.post');
        Route::get('/register', [AuthController::class, 'showRegister'])->name('portal.register');
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1')->name('portal.register.post');
        Route::get('/forgot-password', [AuthController::class, 'showForgot'])->name('portal.password.request');
        Route::post('/forgot-password', [AuthController::class, 'sendReset'])->middleware('throttle:6,1')->name('portal.password.email');
        Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('portal.password.reset');
        Route::post('/reset-password', [AuthController::class, 'reset'])->name('portal.password.update');
    });

    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('portal.logout');

    Route::get('/ship', [PortalShipmentController::class, 'create'])
        ->middleware(['auth', 'role:user,officer,admin,super_admin'])->name('portal.ship.create');
    Route::post('/ship', [PortalShipmentController::class, 'store'])
        ->middleware(['auth', 'role:user,officer,admin,super_admin'])->name('portal.ship.store');
    Route::get('/api/quote', [PortalShipmentController::class, 'quote'])
        ->middleware(['auth', 'role:user,officer,admin,super_admin', 'throttle:60,1'])->name('portal.ship.quote');

    Route::middleware(['auth', 'role:super_admin,admin'])->prefix('admin')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('admin.dashboard');

        Route::get('/tracking-numbers', [TrackingNumberController::class, 'index'])->name('admin.tracking.index');
        Route::get('/tracking-numbers/generate', [TrackingNumberController::class, 'create'])->name('admin.tracking.create');
        Route::post('/tracking-numbers/generate', [TrackingNumberController::class, 'store'])->name('admin.tracking.store');
        Route::post('/tracking-numbers/manual', [TrackingNumberController::class, 'manual'])->name('admin.tracking.manual');
        Route::get('/tracking-numbers/validate', [TrackingNumberController::class, 'validateTool'])->name('admin.tracking.validate');
        Route::post('/tracking-numbers/validate', [TrackingNumberController::class, 'validateCheck'])->name('admin.tracking.validate.check');
        Route::get('/tracking-numbers/export', [TrackingNumberController::class, 'export'])->name('admin.tracking.export');
        Route::post('/tracking-numbers/{trackingNumber}/invalidate', [TrackingNumberController::class, 'invalidate'])->name('admin.tracking.invalidate');
        Route::post('/tracking-numbers/{trackingNumber}/reactivate', [TrackingNumberController::class, 'reactivate'])->middleware('role:super_admin')->name('admin.tracking.reactivate');

        Route::resource('shipments', ShipmentController::class)->names('admin.shipments');
        Route::post('/shipments/{shipment}/assign', [ShipmentController::class, 'assign'])->name('admin.shipments.assign');
        Route::post('/shipments/{shipment}/events', [TrackingEventController::class, 'store'])->name('admin.events.store');
        Route::put('/shipments/{shipment}/events/{event}', [TrackingEventController::class, 'update'])->name('admin.events.update');
        Route::delete('/shipments/{shipment}/events/{event}', [TrackingEventController::class, 'destroy'])->name('admin.events.destroy');

        Route::resource('locations', LocationController::class)->except(['show'])->names('admin.locations');
        Route::post('/services', [ServiceController::class, 'store'])->name('admin.services.store');
        Route::put('/services/{service}', [ServiceController::class, 'update'])->name('admin.services.update');
        Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->name('admin.services.destroy');
        Route::get('/services', [ServiceController::class, 'index'])->name('admin.services.index');

        Route::get('/users', [UserController::class, 'index'])->name('admin.users.index');
        Route::post('/users', [UserController::class, 'store'])->name('admin.users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('admin.users.update');
        Route::post('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('admin.users.toggle');
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('admin.users.reset-password');

        Route::get('/settings', [SettingController::class, 'index'])->middleware('role:super_admin')->name('admin.settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->middleware('role:super_admin')->name('admin.settings.update');

        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('admin.audit.index');
        Route::get('/audit-log/export', [AuditLogController::class, 'export'])->name('admin.audit.export');

        Route::get('/tickets', [TicketController::class, 'index'])->name('admin.tickets.index');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('admin.tickets.show');
        Route::put('/tickets/{ticket}', [TicketController::class, 'update'])->name('admin.tickets.update');
    });

    Route::middleware(['auth', 'role:officer,admin,super_admin'])->prefix('officer')->group(function () {
        Route::get('/dashboard', [PortalDashboardController::class, 'officer'])->name('officer.dashboard');
        Route::get('/shipments', [PortalShipmentController::class, 'officerIndex'])->name('officer.shipments.index');
        Route::get('/shipments/{shipment}', [PortalShipmentController::class, 'officerShow'])->name('officer.shipments.show');
        Route::post('/shipments/{shipment}/events', [PortalShipmentController::class, 'officerStoreEvent'])->name('officer.events.store');
    });

    Route::middleware(['auth', 'role:user'])->prefix('user')->group(function () {
        Route::get('/dashboard', [PortalDashboardController::class, 'user'])->name('user.dashboard');
        Route::get('/shipments', [PortalShipmentController::class, 'mine'])->name('user.shipments.index');
        Route::get('/shipments/{shipment}', [PortalShipmentController::class, 'showMine'])->name('user.shipments.show');
    });
});
