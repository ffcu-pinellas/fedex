<?php

/*
|--------------------------------------------------------------------------
| Two-way customer support chat + contact form routes
|--------------------------------------------------------------------------
| Auto-included by routes/web.php before the mirror fallback. Existing support
| routes stay in routes/web.php; this file adds the persistent chat endpoints
| used by the support page and the Ava assistant, plus the staff inbox.
|
| Public:
|   GET  /portal/support/chat/state  → SupportChatController@state
|   POST /portal/support/chat/send   → SupportChatController@send
|   GET  /portal/support/chat/poll   → SupportChatController@poll
| Staff (admin / super_admin / officer):
|   GET  /portal/admin/support-chat                  → index
|   GET  /portal/admin/support-chat/{conversation}   → show
|   POST /portal/admin/support-chat/{conversation}/reply
|   POST /portal/admin/support-chat/{conversation}/close
|   POST /portal/admin/support-chat/{conversation}/reopen
*/

use App\Http\Controllers\Backend\SupportChatAdminController;
use App\Http\Controllers\Portal\SupportChatController;
use Illuminate\Support\Facades\Route;

Route::prefix('portal/support/chat')->name('portal.support.chat.')->group(function () {
    Route::get('/config', [SupportChatController::class, 'config'])->middleware('throttle:60,1')->name('config');
    Route::get('/state', [SupportChatController::class, 'state'])->middleware('throttle:60,1')->name('state');
    Route::post('/send', [SupportChatController::class, 'send'])->middleware('throttle:30,1')->name('send');
    Route::get('/poll', [SupportChatController::class, 'poll'])->middleware('throttle:120,1')->name('poll');
});

Route::middleware(['auth', 'mfa', 'role:admin,super_admin,officer'])
    ->prefix('portal/admin/support-chat')
    ->name('admin.support-chat.')
    ->group(function () {
        Route::get('/', [SupportChatAdminController::class, 'index'])->name('index');
        Route::get('/{conversation}', [SupportChatAdminController::class, 'show'])->name('show');
        Route::post('/{conversation}/reply', [SupportChatAdminController::class, 'reply'])->name('reply');
        Route::post('/{conversation}/close', [SupportChatAdminController::class, 'close'])->name('close');
        Route::post('/{conversation}/reopen', [SupportChatAdminController::class, 'reopen'])->name('reopen');
    });
