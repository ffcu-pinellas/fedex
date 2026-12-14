<?php

use App\Http\Controllers\Api\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Telegram bot webhook. Authentication is the X-Telegram-Bot-Api-Secret-Token
| header (fail-closed: rejected while telegram_webhook_secret is empty), so the
| endpoint is public but throttled to absorb retries/scanners.
*/
Route::post('/telegram/webhook', [TelegramWebhookController::class, 'handle'])
    ->middleware('throttle:120,1')
    ->name('telegram.webhook');
