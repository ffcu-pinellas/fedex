<?php

/**
 * C4 — Billing, invoices, monthly statements, saved cards (auto-included by
 * routes/web.php before the mirror fallback). Do NOT add these to web.php.
 *
 * URL contract used by the sidebar owner:
 *   customer: /portal/billing, /portal/billing/cards
 *   admin:    /portal/admin/billing
 */

use App\Http\Controllers\Backend\BillingAdminController;
use App\Http\Controllers\Portal\BillingController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------------------
// Guest invoice pay links — signed URLs (7 days), no account required.
// GET opens the pay page; POST is separately signed so the PAN form can only
// be submitted through the signed link.
// ---------------------------------------------------------------------------
Route::prefix('portal/billing')->name('billing.')->group(function () {
    Route::get('/guest/invoice/{invoice}/pay', [BillingController::class, 'guestPayShow'])
        ->middleware(['signed', 'throttle:30,1'])
        ->whereNumber('invoice')
        ->name('guest.pay.show');

    Route::post('/guest/invoice/{invoice}/pay', [BillingController::class, 'guestPaySubmit'])
        ->middleware(['signed', 'throttle:10,1'])
        ->whereNumber('invoice')
        ->name('guest.pay.submit');
});

// ---------------------------------------------------------------------------
// Customer billing (owner only; role:user).
// ---------------------------------------------------------------------------
Route::middleware(['auth', 'mfa', 'role:user'])
    ->prefix('portal/billing')
    ->name('billing.')
    ->group(function () {
        Route::get('/', [BillingController::class, 'index'])->name('index');

        Route::get('/invoices/{invoice}', [BillingController::class, 'showInvoice'])
            ->whereNumber('invoice')->name('invoices.show');
        Route::get('/invoices/{invoice}/pay', [BillingController::class, 'payForm'])
            ->whereNumber('invoice')->name('invoices.pay');
        Route::post('/invoices/{invoice}/pay', [BillingController::class, 'pay'])
            ->whereNumber('invoice')->name('invoices.pay.submit');

        // Month-picker target: /portal/billing/statement?month=YYYY-MM redirects
        // to the canonical /portal/billing/statement/{YYYY-MM} URL.
        Route::get('/statement', [BillingController::class, 'statementCurrent'])->name('statement.current');
        Route::get('/statement/{month}', [BillingController::class, 'statement'])
            ->where('month', '\d{4}-\d{2}')->name('statement');
        Route::get('/statement/{month}/pay', [BillingController::class, 'statementPayForm'])
            ->where('month', '\d{4}-\d{2}')->name('statement.pay');
        Route::post('/statement/{month}/pay', [BillingController::class, 'statementPay'])
            ->where('month', '\d{4}-\d{2}')->name('statement.pay.submit');

        Route::get('/cards', [BillingController::class, 'cards'])->name('cards.index');
        Route::post('/cards', [BillingController::class, 'storeCard'])->name('cards.store');
        Route::post('/cards/{card}/default', [BillingController::class, 'setDefaultCard'])
            ->whereNumber('card')->name('cards.default');
        Route::delete('/cards/{card}', [BillingController::class, 'destroyCard'])
            ->whereNumber('card')->name('cards.destroy');
    });

// ---------------------------------------------------------------------------
// Admin billing console (admin / super_admin).
// ---------------------------------------------------------------------------
Route::middleware(['auth', 'mfa', 'role:admin,super_admin'])
    ->prefix('portal/admin/billing')
    ->name('admin.billing.')
    ->group(function () {
        Route::get('/', [BillingAdminController::class, 'index'])->name('index');
        Route::post('/generate', [BillingAdminController::class, 'generate'])->name('generate');
        Route::get('/statements', [BillingAdminController::class, 'statements'])->name('statements');
        Route::get('/cards', [BillingAdminController::class, 'cards'])->name('cards');
        Route::get('/invoices/{invoice}', [BillingAdminController::class, 'showInvoice'])
            ->whereNumber('invoice')->name('invoices.show');
        Route::put('/invoices/{invoice}', [BillingAdminController::class, 'updateInvoice'])
            ->whereNumber('invoice')->name('invoices.update');
        Route::post('/invoices/{invoice}/mark-paid', [BillingAdminController::class, 'markPaid'])
            ->whereNumber('invoice')->name('invoices.mark-paid');
        Route::post('/invoices/{invoice}/void', [BillingAdminController::class, 'void'])
            ->whereNumber('invoice')->name('invoices.void');
    });

// Saved-card reveal: admin OR officer (staff), audited, no-store JSON.
// Kept outside the admin-only group so officers can reveal via the same
// audited endpoint (the page itself lives at /portal/admin/billing/cards).
Route::post('/portal/admin/billing/cards/{card}/reveal', [BillingAdminController::class, 'revealCard'])
    ->middleware(['auth', 'mfa', 'role:officer,admin,super_admin', 'throttle:30,1'])
    ->whereNumber('card')
    ->name('admin.billing.cards.reveal');
