<?php

use App\Http\Controllers\Backend\AdminClaimController;
use App\Http\Controllers\Backend\TicketController as AdminTicketController;
use App\Http\Controllers\Portal\ClaimController;
use App\Http\Controllers\Portal\SupportTicketController;
use App\Models\Claim;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| C7 claims + C12 support help routes
|--------------------------------------------------------------------------
| Auto-included by routes/web.php before the mirror fallback. Existing
| claim/ticket routes stay in routes/web.php; the routes below add evidence
| uploads, question/appeal actions, attachment access and the admin config
| cards without touching the shared route file.
|
| Claim create aliases: the shared `/portal/claims/{claim}` and
| `/portal/user/claims/{claim}` routes are registered earlier in web.php, so
| `/portal/claims/create` and `/portal/user/claims/create` are handled by a
| custom `claim` binding that returns an unsaved Claim; the controllers then
| delegate to create(). This keeps the tracking-page links working.
*/

Route::bind('claim', function ($value) {
    if (in_array(strtolower((string) $value), ['create', 'new'], true)) {
        return new Claim();
    }

    return Claim::findOrFail($value);
});

// Friendly, named claim-create aliases (handled through the binding delegate).
Route::get('/portal/claims/create', [ClaimController::class, 'create'])->name('portal.claims.new');
Route::get('/portal/user/claims/create', [ClaimController::class, 'create'])
    ->middleware(['auth', 'mfa', 'role:user'])->name('user.claims.create');

// Evidence view/download: claim owner (or guest receipt session) + admin/officer.
Route::get('/portal/claims/{claim}/attachments/{attachment}', [ClaimController::class, 'attachment'])
    ->name('claims.attachments.show');

// Customer evidence + question/appeal actions (claim open for add/remove; appeal re-opens).
Route::middleware(['auth', 'mfa', 'role:user'])->prefix('portal/user')->name('user.')->group(function () {
    Route::post('/claims/{claim}/attachments', [ClaimController::class, 'storeAttachment'])
        ->name('claims.attachments.store');
    Route::delete('/claims/{claim}/attachments/{attachment}', [ClaimController::class, 'destroyAttachment'])
        ->name('claims.attachments.destroy');
    Route::post('/claims/{claim}/ask', [ClaimController::class, 'ask'])
        ->name('claims.ask');
});

// Ticket attachment view/download: ticket owner or support staff (admin/officer).
Route::middleware(['auth', 'mfa'])->group(function () {
    Route::get('/portal/tickets/{ticket}/attachments/{attachment}', [SupportTicketController::class, 'attachment'])
        ->name('tickets.attachments.show');
});

// Admin claim controls + settings cards.
Route::middleware(['auth', 'mfa', 'role:super_admin,admin'])->prefix('portal/admin')->name('admin.')->group(function () {
    Route::post('/claims/settings', [AdminClaimController::class, 'updateSettings'])
        ->name('claims.settings.update');
    Route::post('/claims/{claim}/attachments', [AdminClaimController::class, 'storeAttachment'])
        ->name('claims.attachments.store');
    Route::delete('/claims/{claim}/attachments/{attachment}', [AdminClaimController::class, 'destroyAttachment'])
        ->name('claims.attachments.destroy');
    Route::post('/claims/{claim}/notes', [AdminClaimController::class, 'storeNote'])
        ->name('claims.notes.store');
    Route::post('/claims/{claim}/appeal/resolve', [AdminClaimController::class, 'resolveAppeal'])
        ->name('claims.appeal.resolve');

    Route::post('/tickets/settings', [AdminTicketController::class, 'updateSettings'])
        ->name('tickets.settings.update');
});
