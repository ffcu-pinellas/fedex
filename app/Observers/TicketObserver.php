<?php

namespace App\Observers;

use App\Models\SupportTicket;
use App\Services\SupportNotifier;
use Illuminate\Support\Facades\Log;

/**
 * Every support ticket — public contact form, support page, guest or logged-in
 * ticket create, or any future source — fans out to admins (in-app) and the
 * operations Telegram chat when it is created.
 *
 * Notification failures are swallowed so ticket creation never fails because
 * of a mail/Telegram outage.
 */
class TicketObserver
{
    public function created(SupportTicket $ticket): void
    {
        try {
            $request = app()->bound('request') ? request() : null;
            app(SupportNotifier::class)->ticketCreated($ticket, $request);
        } catch (\Throwable $e) {
            Log::warning('support ticket observer notify failed', [
                'ticket_id' => $ticket->id,
                'error' => mb_substr($e->getMessage(), 0, 200),
            ]);
        }
    }
}
