<?php

use App\Http\Controllers\Api\PublicApiController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Backend\ApprovalController;
use App\Http\Controllers\Backend\AuditLogController;
use App\Http\Controllers\Backend\BackupController;
use App\Http\Controllers\Backend\DashboardController;
use App\Http\Controllers\Backend\DeletedAccountController;
use App\Http\Controllers\Backend\EmailTemplateController;
use App\Http\Controllers\Backend\LocationController;
use App\Http\Controllers\Backend\PermissionController;
use App\Http\Controllers\Backend\ScheduledJobController;
use App\Http\Controllers\Backend\ServiceController;
use App\Http\Controllers\Backend\SettingController;
use App\Http\Controllers\Backend\SystemHealthController;
use App\Http\Controllers\Backend\ShipmentController;
use App\Http\Controllers\Backend\ShipmentDocumentController;
use App\Http\Controllers\Backend\TicketController;
use App\Http\Controllers\Backend\TrackingEventController;
use App\Http\Controllers\Backend\TrackingNumberController;
use App\Http\Controllers\Backend\UserController;
use App\Http\Controllers\Portal\AccountController;
use App\Http\Controllers\Portal\AddressController;
use App\Http\Controllers\Portal\CronController;
use App\Http\Controllers\Portal\DashboardController as PortalDashboardController;
use App\Http\Controllers\Portal\DocumentController;
use App\Http\Controllers\Portal\AddressValidationController;
use App\Http\Controllers\Portal\GuestShipmentController;
use App\Http\Controllers\Portal\MirrorAssetController;
use App\Http\Controllers\Portal\NotificationController;
use App\Http\Controllers\Portal\OfficerBoardController;
use App\Http\Controllers\Backend\AdminClaimController;
use App\Http\Controllers\Backend\AdminStaffController;
use App\Http\Controllers\Backend\AdminUserControlsController;
use App\Http\Controllers\Backend\PaymentAdminController;
use App\Http\Controllers\Backend\TelegramSetupController;
use App\Http\Controllers\Portal\ClaimController;
use App\Http\Controllers\Portal\PdfController;
use App\Http\Controllers\Portal\StaffController;
use App\Http\Controllers\Portal\PublicController;
use App\Http\Controllers\Portal\SecurityController;
use App\Http\Controllers\Portal\SupportTicketController;
use App\Http\Controllers\Portal\TemplateController;
use App\Http\Controllers\Portal\ShipmentController as PortalShipmentController;
use App\Http\Middleware\EnsureStaffPermission;
use Illuminate\Support\Facades\Route;

// Functional passkey (WebAuthn) registration + passwordless/challenge assertion endpoints.
\Laragear\WebAuthn\Http\Routes::routes();

Route::get('/', function () {
    $home = base_path('fedex-mirror/www.fedex.com/en-us/home.html');
    if (is_file($home)) {
        // Serve through the mirror localizer so the homepage makes zero external requests.
        return app(\App\Http\Controllers\Portal\MirrorAssetController::class)->serve(request(), 'en-us/home.html');
    }
    return redirect('/portal/login');
});

Route::get('/ping', fn () => response('pong', 200, ['Content-Type' => 'text/plain']));

// External scheduler + email open pixel.
Route::match(['get', 'post'], '/cron/trigger', [CronController::class, 'trigger'])->name('cron.trigger');
Route::get('/t/o/{token}', [CronController::class, 'pixel'])->name('mail.pixel');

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

// Ship Manager guest aliases (the mirror's SHIP AS A GUEST buttons point at these).
Route::get('/shippingplus/en-us/guest', [GuestShipmentController::class, 'create'])->name('shippingplus.guest');
Route::get('/en-us/shippingplus/en-us/guest', [GuestShipmentController::class, 'create'])->name('shippingplus.guest.alias');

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
// Exact FedEx tracking URL, served by our tracking page (the scraped HTML is a dead widget shell).
Route::get('/en-us/tracking.html', [PublicController::class, 'trackPage'])->name('fedex.tracking');
// FedEx Office pages: serve the scraped office site (no rebuilt marketplace).
Route::redirect('/office', '/www.office.fedex.com/index.html');
Route::redirect('/office/print-products', '/www.office.fedex.com/index.html');
Route::redirect('/office/services', '/www.office.fedex.com/default/index.html');
Route::redirect('/default/all-print-products.html', '/www.office.fedex.com/index.html');
Route::redirect('/default/services', '/www.office.fedex.com/default/index.html');
// Legacy bookmarks for the retired rebuilt info renderer -> scraped FedEx pages.
Route::get('/portal/info/{path?}', [\App\Http\Controllers\Portal\InfoController::class, 'show'])->where('path', '.*')->name('portal.info');
Route::redirect('/find-location', '/en-us/shipping/hold-at-location.html');
Route::get('/local', fn () => redirect('/en-us/shipping/hold-at-location.html'))->name('local.index');
Route::get('/local/{path}', fn () => redirect('/en-us/shipping/hold-at-location.html'))->where('path', '.*')->name('local.catchall');

Route::prefix('portal')->group(function () {
    Route::get('/track', [PublicController::class, 'trackPage'])->name('portal.track.page');
    // Locations: the scraped FedEx Hold at Location page is the canonical page.
    Route::get('/locations', fn () => redirect('/en-us/shipping/hold-at-location.html'))->name('portal.locations.page');
    Route::get('/support', [PublicController::class, 'supportPage'])->name('portal.support.page');
    Route::get('/support/lookup', [PublicController::class, 'supportLookup'])->name('portal.support.lookup');
    Route::get('/search', [PublicController::class, 'searchPage'])->name('portal.search.page');

    Route::prefix('api')->group(function () {
        Route::get('track/{number}', [PublicApiController::class, 'track'])->middleware('throttle:30,1');
        Route::get('locations', [PublicApiController::class, 'locations'])->middleware('throttle:60,1');
        Route::get('csrf', [PublicApiController::class, 'csrf']);
    });

    Route::post('/support/chat', [PublicController::class, 'chat'])->middleware('throttle:20,1')->name('portal.support.chat');
    Route::post('/support/ticket', [PublicController::class, 'ticket'])->middleware('throttle:6,1')->name('portal.support.ticket');
    Route::post('/track/subscribe', [PublicController::class, 'subscribeTrack'])->middleware('throttle:6,1')->name('portal.track.subscribe');
    Route::get('/shipments/{shipment}/label.pdf', [PdfController::class, 'label'])->name('portal.shipments.label');
    Route::get('/claims', [ClaimController::class, 'create'])->name('portal.claims.create');
    Route::post('/claims', [ClaimController::class, 'store'])->middleware('throttle:6,1')->name('portal.claims.store');
    Route::get('/claims/{claim}', [ClaimController::class, 'guestShow'])->name('portal.claims.show');
    Route::get('/shipments/{shipment}/receipt.pdf', [PdfController::class, 'receipt'])->name('portal.shipments.receipt');
    Route::get('/track/unsubscribe/{token}', [PublicController::class, 'unsubscribeTrack'])->name('portal.track.unsubscribe');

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
    Route::post('/impersonate/stop', [UserController::class, 'stopImpersonation'])->middleware(['auth', 'mfa'])->name('portal.impersonate.stop');

    // Guest Ship Manager flow (account-free shipping; gated by guest_shipping setting).
    Route::get('/ship/guest', [GuestShipmentController::class, 'create'])->name('portal.ship.guest.create');
    Route::post('/ship/guest', [GuestShipmentController::class, 'store'])->middleware('throttle:60,5')->name('portal.ship.guest.store');
    Route::get('/api/quote-public', [GuestShipmentController::class, 'quotePublic'])->middleware('throttle:60,1')->name('portal.ship.quote.public');
    // Real US Census address check + autocomplete for the guest form (advisory only, never blocks manual entry).
    Route::post('/ship/guest/address-check', [AddressValidationController::class, 'guestCheck'])->middleware('throttle:60,1')->name('portal.ship.guest.address-check');
    Route::get('/ship/guest/address-suggest', [AddressValidationController::class, 'guestSuggest'])->middleware('throttle:300,1')->name('portal.ship.guest.address-suggest');
    Route::get('/ship/guest/confirmation/{shipment}', [GuestShipmentController::class, 'confirmation'])->name('portal.ship.guest.confirmation');

    // "Create a shipment" entry point = FedEx's own scraped shipping-tools options
    // page (LOG IN / CREATE AN ACCOUNT / SHIP AS A GUEST), exactly like fedex.com.
    Route::get('/ship', fn () => redirect('/en-us/shipping/ship-manager/login.html'))->name('portal.ship.options');
    Route::get('/ship/start', fn () => auth()->check() ? redirect('/portal/ship/create') : redirect('/portal/login'))->name('portal.ship.start');

    // Session probe used by the Ship Manager bridge (logged-in aware CTAs).
    Route::get('/api/session', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        return response()->json([
            'authenticated' => (bool) $user,
            'role' => $user?->role,
            'name' => $user?->name,
            'dashboard' => $user?->dashboardPath(),
            'mfa_verified' => $user ? ((int) session('mfa_verified_for') === (int) $user->id) : false,
        ]);
    })->name('portal.api.session');

    // Two-step verification challenge + security centre (reachable before MFA is satisfied).
    Route::middleware('auth')->prefix('security')->name('portal.security')->group(function () {
        Route::get('/challenge', [SecurityController::class, 'challenge'])->name('.challenge');
        Route::post('/challenge/otp/send', [SecurityController::class, 'sendOtp'])->name('.challenge.otp.send');
        Route::post('/challenge/otp', [SecurityController::class, 'verifyOtp'])->name('.challenge.otp');
        Route::post('/challenge/pin', [SecurityController::class, 'verifyPin'])->name('.challenge.pin');
        Route::post('/challenge/totp', [SecurityController::class, 'verifyTotp'])->name('.challenge.totp');
        Route::get('/', [SecurityController::class, 'index'])->name('');
        Route::post('/pin', [SecurityController::class, 'setPin'])->name('.pin');
        Route::post('/methods/email', [SecurityController::class, 'enableEmailOtp'])->name('.methods.email');
        Route::post('/methods/{method}/remove', [SecurityController::class, 'removeMethod'])->name('.methods.remove');
        Route::get('/totp/setup', [SecurityController::class, 'totpSetup'])->name('.totp.setup');
        Route::post('/totp/enable', [SecurityController::class, 'totpEnable'])->name('.totp.enable');
        Route::post('/totp/disable', [SecurityController::class, 'totpDisable'])->name('.totp.disable');
        Route::post('/recovery/regenerate', [SecurityController::class, 'recoveryRegenerate'])->name('.recovery.regenerate');
        Route::delete('/passkeys/{credential}', [SecurityController::class, 'deletePasskey'])->name('.passkeys.destroy');
        Route::post('/sessions/revoke', [SecurityController::class, 'revokeSessions'])->name('.sessions.revoke');
    });

    // Notifications centre + account/delivery preferences (any signed-in role).
    Route::middleware(['auth', 'mfa'])->group(function () {
        Route::get('/notifications', [NotificationController::class, 'index'])->name('portal.notifications.index');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('portal.notifications.read-all');
        Route::post('/notifications/prefs', [NotificationController::class, 'prefs'])->name('portal.notifications.prefs');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('portal.notifications.read');
        Route::get('/account', [AccountController::class, 'page'])->name('portal.account');
        Route::post('/account/profile', [AccountController::class, 'updateProfile'])->name('portal.account.profile');
        Route::post('/account/delivery', [AccountController::class, 'updateDelivery'])->name('portal.account.delivery');
        Route::post('/account/locale', [AccountController::class, 'updateLocale'])->name('portal.account.locale');
        Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('portal.documents.download');
        Route::get('/api/addresses', [AddressController::class, 'search'])->middleware('throttle:60,1')->name('portal.api.addresses');
        // Real US Census address check + autocomplete (advisory only, never blocks manual entry).
        Route::post('/addresses/check', [AddressValidationController::class, 'check'])->middleware('throttle:60,1')->name('portal.addresses.check');
        Route::get('/addresses/suggest', [AddressValidationController::class, 'suggest'])->middleware('throttle:300,1')->name('portal.addresses.suggest');

        // Proof-of-delivery photo/signature, served from private storage with an ownership check.
        // Kept outside the role:user group so admins (and the assigned officer) can view POD from
        // the admin/officer shipment pages too; the controller enforces the per-shipment check.
        Route::get('/user/shipments/{shipment}/pod/{kind}', [PortalShipmentController::class, 'pod'])
            ->whereIn('kind', ['photo', 'signature'])
            ->name('user.shipments.pod');
    });

    Route::get('/ship/create', [PortalShipmentController::class, 'create'])
        ->middleware(['auth', 'mfa', 'role:user,officer,admin,super_admin'])->name('portal.ship.create');
    Route::post('/ship/create', [PortalShipmentController::class, 'store'])
        ->middleware(['auth', 'mfa', 'role:user,officer,admin,super_admin'])->name('portal.ship.store');
    Route::get('/api/quote', [PortalShipmentController::class, 'quote'])
        ->middleware(['auth', 'mfa', 'role:user,officer,admin,super_admin', 'throttle:60,1'])->name('portal.ship.quote');

    Route::middleware(['auth', 'mfa', 'role:super_admin,admin'])->prefix('admin')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('admin.dashboard');

        // Approvals inbox (recommendation 1.7): in-app surface over TelegramApprovalService.
        Route::middleware('perm:approvals.manage')->prefix('approvals')->name('admin.approvals.')->group(function () {
            Route::get('/', [ApprovalController::class, 'index'])->name('index');
            Route::post('/{pending}/approve', [ApprovalController::class, 'approve'])->name('approve');
            Route::post('/{pending}/reject', [ApprovalController::class, 'reject'])->name('reject');
        });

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
        // Shipment documents (label / receipt / tracking summary + delivery actions).
        Route::get('/shipments/{shipment}/documents/label.pdf', [ShipmentDocumentController::class, 'label'])->name('admin.shipments.documents.label');
        Route::get('/shipments/{shipment}/documents/receipt.pdf', [ShipmentDocumentController::class, 'receipt'])->name('admin.shipments.documents.receipt');
        Route::get('/shipments/{shipment}/documents/tracking-summary.pdf', [ShipmentDocumentController::class, 'summary'])->name('admin.shipments.documents.summary');
        Route::post('/shipments/{shipment}/documents/email', [ShipmentDocumentController::class, 'email'])->name('admin.shipments.documents.email');
        Route::post('/shipments/{shipment}/documents/telegram', [ShipmentDocumentController::class, 'telegram'])->name('admin.shipments.documents.telegram');
        Route::post('/shipments/{shipment}/events', [TrackingEventController::class, 'store'])->name('admin.events.store');
        Route::put('/shipments/{shipment}/events/{event}', [TrackingEventController::class, 'update'])->name('admin.events.update');
        Route::delete('/shipments/{shipment}/events/{event}', [TrackingEventController::class, 'destroy'])->name('admin.events.destroy');

        Route::resource('locations', LocationController::class)->except(['show'])->names('admin.locations');
        Route::get('/claims', [AdminClaimController::class, 'index'])->name('admin.claims.index');
        Route::get('/claims/{claim}', [AdminClaimController::class, 'show'])->name('admin.claims.show');
        Route::put('/claims/{claim}', [AdminClaimController::class, 'update'])->name('admin.claims.update');
        Route::post('/claims/{claim}/reply', [AdminClaimController::class, 'reply'])->name('admin.claims.reply');
        Route::get('/payments', [PaymentAdminController::class, 'index'])->name('admin.payments.index');
        Route::get('/payments/{payment}', [PaymentAdminController::class, 'show'])->name('admin.payments.show');
        Route::put('/payments/{payment}', [PaymentAdminController::class, 'update'])->name('admin.payments.update');
        Route::post('/payments/{payment}/reveal', [PaymentAdminController::class, 'reveal'])->name('admin.payments.reveal');
        Route::get('/telegram/setup', [TelegramSetupController::class, 'setup'])->middleware('role:super_admin')->name('admin.telegram.setup');
        Route::post('/users/{user}/controls/delivery', [AdminUserControlsController::class, 'delivery'])->name('admin.users.controls.delivery');
        Route::post('/users/{user}/controls/staff', [AdminUserControlsController::class, 'staff'])->name('admin.users.controls.staff');
        Route::post('/users/{user}/controls/security', [AdminUserControlsController::class, 'security'])->name('admin.users.controls.security');
        Route::post('/users/{user}/controls/pin', [AdminUserControlsController::class, 'pin'])->name('admin.users.controls.pin');
        Route::post('/users/{user}/controls/mfa-override', [AdminUserControlsController::class, 'mfaOverride'])->name('admin.users.controls.mfa-override');
        Route::post('/users/{user}/controls/mfa-resume', [AdminUserControlsController::class, 'mfaResume'])->name('admin.users.controls.mfa-resume');
        Route::post('/users/{user}/controls/templates', [AdminUserControlsController::class, 'templateStore'])->name('admin.users.controls.template.store');
        Route::delete('/users/{user}/controls/templates/{template}', [AdminUserControlsController::class, 'templateDelete'])->name('admin.users.controls.template.delete');
        Route::post('/services', [ServiceController::class, 'store'])->name('admin.services.store');
        Route::put('/services/{service}', [ServiceController::class, 'update'])->name('admin.services.update');
        Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->name('admin.services.destroy');
        Route::get('/services', [ServiceController::class, 'index'])->name('admin.services.index');

        Route::get('/users', [UserController::class, 'index'])->name('admin.users.index');
        Route::post('/users', [UserController::class, 'store'])->name('admin.users.store');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('admin.users.show');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('admin.users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('perm:users.delete')->name('admin.users.destroy');
        Route::post('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('admin.users.toggle');
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('admin.users.reset-password');
        Route::post('/users/{user}/force-logout', [UserController::class, 'forceLogout'])->name('admin.users.force-logout');
        Route::post('/users/{user}/impersonate', [UserController::class, 'impersonate'])->middleware('perm:users.impersonate')->name('admin.users.impersonate');

        Route::resource('email-templates', EmailTemplateController::class)->except(['show'])
            ->parameters(['email-templates' => 'template'])->names('admin.email-templates');
        Route::post('/email-templates/test', [EmailTemplateController::class, 'test'])->middleware('perm:email.manage')->name('admin.email-templates.test');

        Route::resource('scheduled-jobs', ScheduledJobController::class)->except(['show', 'create', 'edit'])
            ->parameters(['scheduled-jobs' => 'job'])->names('admin.jobs');
        Route::post('/scheduled-jobs/{job}/run-now', [ScheduledJobController::class, 'runNow'])->middleware('perm:jobs.manage')->name('admin.jobs.run-now');

        Route::get('/permissions', [PermissionController::class, 'index'])->middleware(['role:super_admin', 'perm:permissions.manage'])->name('admin.permissions.index');
        Route::post('/permissions', [PermissionController::class, 'update'])->middleware(['role:super_admin', 'perm:permissions.manage'])->name('admin.permissions.update');

        Route::get('/backups', [BackupController::class, 'index'])->middleware('perm:backup.manage')->name('admin.backups.index');
        Route::post('/backups', [BackupController::class, 'trigger'])->middleware('perm:backup.manage')->name('admin.backups.trigger');
        Route::get('/backups/{name}/download', [BackupController::class, 'download'])->middleware('perm:backup.manage')->name('admin.backups.download');

        Route::get('/system-health', [SystemHealthController::class, 'index'])->name('admin.system-health.index');
        Route::post('/system-health/mail-test', [SystemHealthController::class, 'mailTest'])->name('admin.system-health.mail-test');
        Route::post('/system-health/telegram-ping', [SystemHealthController::class, 'telegramPing'])->name('admin.system-health.telegram-ping');
        Route::post('/system-health/smoke/mark', [SystemHealthController::class, 'smokeMark'])->name('admin.system-health.smoke-mark');
        Route::post('/system-health/storage/thumbnails', [SystemHealthController::class, 'thumbnails'])->name('admin.storage.thumbnails');
        Route::post('/system-health/storage/purge-orphans', [SystemHealthController::class, 'purgeOrphans'])->name('admin.storage.purge-orphans');

        Route::get('/deleted-accounts', [DeletedAccountController::class, 'index'])->name('admin.deleted-accounts.index');
        Route::post('/deleted-accounts/{deletedAccount}/restore', [DeletedAccountController::class, 'restore'])->middleware('perm:users.delete')->name('admin.deleted-accounts.restore');
        Route::delete('/deleted-accounts/{deletedAccount}', [DeletedAccountController::class, 'purge'])->middleware('perm:users.delete')->name('admin.deleted-accounts.purge');

        Route::get('/settings', [SettingController::class, 'index'])->middleware('role:super_admin')->name('admin.settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->middleware('role:super_admin')->name('admin.settings.update');
        Route::post('/settings/delete-key', [SettingController::class, 'deleteKey'])->middleware('role:super_admin')->name('admin.settings.delete-key');
        Route::post('/settings/telegram/test', [SettingController::class, 'telegramTest'])->middleware('role:super_admin')->name('admin.settings.telegram.test');
        Route::post('/settings/telegram/webhook', [SettingController::class, 'telegramSetWebhook'])->middleware('role:super_admin')->name('admin.settings.telegram.webhook');
        Route::post('/settings/telegram/webhook/delete', [SettingController::class, 'telegramDeleteWebhook'])->middleware('role:super_admin')->name('admin.settings.telegram.webhook.delete');
        Route::post('/settings/mfa/global-suspend', [SettingController::class, 'mfaGlobalSuspend'])->middleware('role:super_admin')->name('admin.settings.mfa.global-suspend');
        Route::post('/settings/mfa/global-resume', [SettingController::class, 'mfaGlobalResume'])->middleware('role:super_admin')->name('admin.settings.mfa.global-resume');

        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('admin.audit.index');
        Route::get('/audit-log/export', [AuditLogController::class, 'export'])->name('admin.audit.export');

        Route::get('/tickets', [TicketController::class, 'index'])->name('admin.tickets.index');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('admin.tickets.show');
        Route::put('/tickets/{ticket}', [TicketController::class, 'update'])->name('admin.tickets.update');
        Route::get('/documents', [DocumentController::class, 'queue'])->name('admin.documents.index');
        Route::post('/documents/request', [DocumentController::class, 'requestDocument'])->name('admin.documents.request');
        Route::post('/documents/{document}/review', [DocumentController::class, 'review'])->name('admin.documents.review');
    });

    // ---- Phase F staff management console (admin / super-admin) --------------
    Route::middleware(['auth', 'mfa', 'role:admin,super_admin'])->prefix('admin/staff')->name('admin.staff.')->group(function () {
        Route::middleware('perm:staff.roster.manage')->group(function () {
            Route::get('/', [AdminStaffController::class, 'index'])->name('index');
            Route::get('/create', [AdminStaffController::class, 'create'])->name('create');
            Route::post('/', [AdminStaffController::class, 'store'])->name('store');
            Route::get('/login-logs', [AdminStaffController::class, 'loginLogs'])->name('logins');
            Route::post('/time-logs/{log}/approve', [AdminStaffController::class, 'timeLogApprove'])->name('timelogs.approve');
            Route::post('/time-logs/{log}/adjust', [AdminStaffController::class, 'timeLogAdjust'])->name('timelogs.adjust');
            Route::get('/positions', [AdminStaffController::class, 'positions'])->name('positions');
            Route::post('/positions', [AdminStaffController::class, 'positionStore'])->name('positions.store');
            Route::put('/positions/{position}', [AdminStaffController::class, 'positionUpdate'])->name('positions.update');
            Route::post('/positions/{position}/toggle', [AdminStaffController::class, 'positionToggle'])->name('positions.toggle');
            Route::delete('/positions/{position}', [AdminStaffController::class, 'positionDestroy'])->name('positions.destroy');
        });
        Route::get('/time-logs', [AdminStaffController::class, 'timeLogs'])
            ->middleware('perm:staff.timesheets.view')->name('timelogs');
        Route::get('/ledger', [AdminStaffController::class, 'ledger'])
            ->middleware('perm:staff.ledger.manage')->name('ledger');
        Route::post('/ledger', [AdminStaffController::class, 'ledgerStore'])
            ->middleware('perm:staff.ledger.manage')->name('ledger.store');
        Route::post('/ledger/{entry}/approve', [AdminStaffController::class, 'ledgerApprove'])
            ->middleware('perm:staff.ledger.manage')->name('ledger.approve');
        Route::post('/ledger/{entry}/pay', [AdminStaffController::class, 'ledgerPay'])
            ->middleware('perm:staff.ledger.manage')->name('ledger.pay');
        Route::get('/payouts', [AdminStaffController::class, 'payouts'])
            ->middleware('perm:staff.payouts.review')->name('payouts');
        Route::post('/payouts/{payout}/review', [AdminStaffController::class, 'payoutReview'])
            ->middleware('perm:staff.payouts.review')->name('payouts.review');
        Route::get('/tasks', [AdminStaffController::class, 'tasks'])
            ->middleware('perm:staff.tasks.review')->name('tasks');
        Route::post('/tasks/{task}/review', [AdminStaffController::class, 'taskReview'])
            ->middleware('perm:staff.tasks.review')->name('tasks.review');
        Route::get('/{user}', [AdminStaffController::class, 'show'])
            ->middleware('perm:staff.roster.manage')->name('show');
        Route::get('/{user}/edit', [AdminStaffController::class, 'edit'])
            ->middleware('perm:staff.roster.manage')->name('edit');
        Route::put('/{user}', [AdminStaffController::class, 'update'])
            ->middleware('perm:staff.roster.manage')->name('update');
        Route::post('/{user}/toggle', [AdminStaffController::class, 'toggleActive'])
            ->middleware('perm:staff.roster.manage')->name('toggle');
    });

    Route::middleware(['auth', 'mfa', 'role:officer,admin,super_admin'])->prefix('officer')->group(function () {
        Route::get('/dashboard', [PortalDashboardController::class, 'officer'])->name('officer.dashboard');
        Route::get('/board', [OfficerBoardController::class, 'board'])->name('officer.board');
        Route::post('/board/{shipment}/move', [OfficerBoardController::class, 'move'])->name('officer.board.move');
        Route::post('/shipments/{shipment}/pod', [OfficerBoardController::class, 'pod'])->name('officer.shipments.pod');
        Route::post('/shipments/{shipment}/release-request', [OfficerBoardController::class, 'releaseRequest'])->name('officer.shipments.release-request');
        Route::get('/shipments', [PortalShipmentController::class, 'officerIndex'])->name('officer.shipments.index');
        Route::get('/shipments/{shipment}', [PortalShipmentController::class, 'officerShow'])->name('officer.shipments.show');
        Route::post('/shipments/{shipment}/events', [PortalShipmentController::class, 'officerStoreEvent'])->name('officer.events.store');
        Route::get('/tickets', [SupportTicketController::class, 'index'])->name('officer.tickets.index');
        Route::get('/tickets/{ticket}', [SupportTicketController::class, 'show'])->name('officer.tickets.show');
        Route::post('/tickets/{ticket}/reply', [SupportTicketController::class, 'reply'])->name('officer.tickets.reply');
        Route::get('/documents', [DocumentController::class, 'queue'])->name('officer.documents.index');
        Route::post('/documents/request', [DocumentController::class, 'requestDocument'])->name('officer.documents.request');
        Route::post('/documents/{document}/review', [DocumentController::class, 'review'])->name('officer.documents.review');
    });

    Route::middleware(['auth', 'mfa', 'role:officer,admin,super_admin'])->prefix('staff')->group(function () {
        Route::get('/', [StaffController::class, 'dashboard'])->name('staff.dashboard');
        Route::post('/clock-in', [StaffController::class, 'clockIn'])->name('staff.clock.in');
        Route::post('/clock-out', [StaffController::class, 'clockOut'])->name('staff.clock.out');
        Route::post('/break/start', [StaffController::class, 'breakStart'])->name('staff.break.start');
        Route::post('/break/end', [StaffController::class, 'breakEnd'])->name('staff.break.end');
        Route::get('/chat', [StaffController::class, 'chat'])->name('staff.chat');
        Route::post('/chat', [StaffController::class, 'chatSend'])->name('staff.chat.send');
        Route::get('/tasks', [StaffController::class, 'tasks'])->name('staff.tasks');
        Route::post('/tasks', [StaffController::class, 'taskStore'])->name('staff.tasks.store');
        Route::post('/tasks/{task}/status', [StaffController::class, 'taskUpdate'])->name('staff.tasks.update');
        Route::get('/team', [StaffController::class, 'team'])->name('staff.team');
        Route::get('/payouts', [StaffController::class, 'payouts'])->name('staff.payouts');
        Route::post('/payouts', [StaffController::class, 'payoutStore'])->name('staff.payouts.store');
        Route::post('/payouts/{payout}/review', [StaffController::class, 'payoutReview'])->name('staff.payouts.review');
        Route::get('/courier', [StaffController::class, 'courier'])->name('staff.courier');

        // ---- Phase F staff portal extensions (capability-gated) ----------------
        Route::get('/messages', [StaffController::class, 'messages'])
            ->middleware(EnsureStaffPermission::class . ':staff.chat')->name('staff.messages');
        Route::get('/messages/poll', [StaffController::class, 'messagesPoll'])
            ->middleware(EnsureStaffPermission::class . ':staff.chat')->name('staff.messages.poll');
        Route::get('/messages/{message}/attachment', [StaffController::class, 'attachment'])
            ->middleware(EnsureStaffPermission::class . ':staff.chat')->name('staff.messages.attachment');

        Route::get('/ledger', [StaffController::class, 'payouts'])
            ->middleware(EnsureStaffPermission::class . ':staff.payouts.request')->name('staff.ledger');
        Route::get('/payouts/{payout}/paystub', [StaffController::class, 'paystub'])
            ->name('staff.payouts.paystub');

        Route::get('/profile', [StaffController::class, 'profile'])->name('staff.profile');
        Route::post('/profile', [StaffController::class, 'profileUpdate'])->name('staff.profile.update');
        Route::get('/timesheet', [StaffController::class, 'timesheet'])->name('staff.timesheet');

        Route::get('/tasks/{task}', [StaffController::class, 'taskShow'])
            ->middleware(EnsureStaffPermission::class . ':staff.tasks')->name('staff.tasks.show');
        Route::post('/tasks/{task}/submit', [StaffController::class, 'taskSubmit'])
            ->middleware(EnsureStaffPermission::class . ':staff.tasks')->name('staff.tasks.submit');
        Route::post('/tasks/{task}/review', [StaffController::class, 'taskReview'])
            ->middleware(EnsureStaffPermission::class . ':staff.tasks.review')->name('staff.tasks.review');
        Route::get('/tasks/{task}/attachment/{field}', [StaffController::class, 'taskAttachment'])
            ->middleware(EnsureStaffPermission::class . ':staff.tasks')->name('staff.tasks.attachment');
    });

    Route::middleware(['auth', 'mfa', 'role:user'])->prefix('user')->group(function () {
        Route::get('/dashboard', [PortalDashboardController::class, 'user'])->name('user.dashboard');
        Route::get('/shipments', [PortalShipmentController::class, 'mine'])->name('user.shipments.index');
        Route::get('/claims', [ClaimController::class, 'index'])->name('user.claims.index');
        Route::get('/claims/{claim}', [ClaimController::class, 'show'])->name('user.claims.show');
        Route::post('/claims/{claim}/reply', [ClaimController::class, 'reply'])->name('user.claims.reply');
        Route::get('/shipments/{shipment}', [PortalShipmentController::class, 'showMine'])->name('user.shipments.show');
        Route::post('/shipments/{shipment}/delivery', [PortalShipmentController::class, 'updateDelivery'])->name('user.shipments.delivery');
        Route::post('/shipments/{shipment}/hold', [PortalShipmentController::class, 'requestHold'])->name('user.shipments.hold');
        Route::get('/incoming', [PortalShipmentController::class, 'incoming'])->name('user.incoming');
        Route::get('/addresses', [AddressController::class, 'index'])->name('user.addresses.index');
        Route::post('/addresses', [AddressController::class, 'store'])->name('user.addresses.store');
        Route::put('/addresses/{address}', [AddressController::class, 'update'])->name('user.addresses.update');
        Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->name('user.addresses.destroy');
        Route::get('/addresses/export', [AddressController::class, 'export'])->name('user.addresses.export');
        Route::post('/addresses/import', [AddressController::class, 'import'])->name('user.addresses.import');
        Route::get('/templates', [TemplateController::class, 'index'])->name('user.templates.index');
        Route::post('/templates/from/{shipment}', [TemplateController::class, 'storeFromShipment'])->name('user.templates.store-from');
        Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])->name('user.templates.destroy');
        Route::get('/tickets', [SupportTicketController::class, 'index'])->name('user.tickets.index');
        Route::get('/tickets/new', [SupportTicketController::class, 'create'])->name('user.tickets.create');
        Route::post('/tickets', [SupportTicketController::class, 'store'])->name('user.tickets.store');
        Route::get('/tickets/{ticket}', [SupportTicketController::class, 'show'])->name('user.tickets.show');
        Route::post('/tickets/{ticket}/reply', [SupportTicketController::class, 'reply'])->name('user.tickets.reply');
        Route::get('/documents', [DocumentController::class, 'index'])->name('user.documents.index');
        Route::post('/documents', [DocumentController::class, 'store'])->name('user.documents.store');
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('user.documents.destroy');
    });
});

// ---------------------------------------------------------------------------
// Feature route files (one per feature area; registered before the fallback).
foreach (glob(__DIR__ . '/features/*.php') as $__featureRoutes) {
    require $__featureRoutes;
}

// Portable FedEx-mirror asset fallback (MUST stay the last route).
// Serves the crawled design-system CSS/JS/fonts/images and static marketing
// pages from fedex-mirror/ on any host (artisan serve, PHP-FPM, Apache, ...).
// Unknown paths abort(404) so we never soft-404 into the homepage again.
// ---------------------------------------------------------------------------
Route::get('/{path}', [MirrorAssetController::class, 'serve'])
    ->where('path', '.*')
    ->name('mirror.fallback');
