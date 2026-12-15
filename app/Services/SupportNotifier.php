<?php

namespace App\Services;

use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Support\ClientIp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Notifications for every customer support submission.
 *
 *  - tickets (public contact form, support page, logged-in ticket create):
 *      in-app notification to every active admin (NotifyService::pushAdmins)
 *      + direct Telegram operations alert (TelegramService::send, NOT the
 *      login-only ActivityNotifier and NOT gated by telegram_events);
 *  - customer chat messages: same two channels ("💬 New support message");
 *  - staff reply on a chat thread: optional "you have a reply" email only.
 *
 * Every method is defensive: a notification failure must never break the
 * customer's submission or the staff reply.
 */
class SupportNotifier
{
    public function __construct(
        private NotifyService $notify,
        private TelegramService $telegram,
        private MailerService $mailer,
    ) {}

    /** Ticket was created from any source (observer). */
    public function ticketCreated(SupportTicket $ticket, ?Request $request = null): void
    {
        [$ip, $location] = $this->context($request, $this->telegram->enabled());

        try {
            $this->notify->pushAdmins(
                'ticket_new',
                'New support ticket C-' . $ticket->id,
                $ticket->subject . ' — ' . $ticket->name . ' <' . $ticket->email . '>',
                false
            );
        } catch (\Throwable $e) {
            Log::warning('support ticket admin notify failed', ['error' => Str::limit($e->getMessage(), 200)]);
        }

        try {
            $this->telegram->send($this->ticketAlertText($ticket, $ip, $location));
        } catch (\Throwable $e) {
            Log::warning('support ticket telegram alert failed', ['error' => Str::limit($e->getMessage(), 200)]);
        }
    }

    /** A customer sent a chat message. */
    public function chatMessageReceived(SupportConversation $conversation, SupportMessage $message, ?Request $request = null): void
    {
        [$ip, $location] = $this->context($request, $this->telegram->enabled());
        $name = $conversation->customerName();
        $excerpt = Str::limit(preg_replace('/\s+/', ' ', $message->body) ?? $message->body, 300);

        try {
            $this->notify->pushAdmins(
                'support_chat',
                'New support chat message — ' . $conversation->reference(),
                $name . ': ' . $excerpt,
                false
            );
        } catch (\Throwable $e) {
            Log::warning('support chat admin notify failed', ['error' => Str::limit($e->getMessage(), 200)]);
        }

        try {
            // Arranged alert + inline Reply button: tapping it prompts the
            // operator for the next message (no /replychat command needed).
            $this->telegram->sendWithButtons(
                $this->chatAlertText($conversation, $message, $ip, $location),
                [[
                    ['text' => '💬 Reply', 'callback_data' => 'chatview:reply:' . $conversation->id],
                ]]
            );
        } catch (\Throwable $e) {
            Log::warning('support chat telegram alert failed', ['error' => Str::limit($e->getMessage(), 200)]);
        }
    }

    /** Staff replied on a chat thread: optionally email the customer. */
    public function adminReplied(SupportConversation $conversation, SupportMessage $message): void
    {
        $email = trim($conversation->customerEmail());
        if ($email === '') {
            return;
        }
        try {
            $name = e($conversation->customerName());
            $body = nl2br(e($message->body));
            $link = url('/portal/support');
            $html = '<p>Hello ' . $name . ',</p>'
                . '<p>Our support team replied to your conversation <strong>' . e($conversation->reference()) . '</strong>:</p>'
                . '<blockquote style="border-left:3px solid #4d148c;margin:0;padding:8px 14px;background:#f7f7fa">' . $body . '</blockquote>'
                . '<p><a href="' . e($link) . '">Open your support chat</a> to read the full conversation and reply.</p>'
                . '<p>— FedEx Support</p>';
            $this->mailer->sendPlain($email, 'Support reply — ' . ($conversation->subject ?: $conversation->reference()), $html, 'support_chat_reply');
        } catch (\Throwable $e) {
            Log::warning('support chat reply email failed', ['error' => Str::limit($e->getMessage(), 200)]);
        }
    }

    /** Telegram alert for a new support ticket. */
    public function ticketAlertText(SupportTicket $ticket, ?string $ip = null, ?string $location = null): string
    {
        $tracking = $this->ticketTracking($ticket);
        $lines = [
            '🆕 New support ticket C-' . $ticket->id,
            'From: ' . $ticket->name . ' <' . $ticket->email . '>',
            'Subject: ' . Str::limit((string) $ticket->subject, 200),
        ];
        if ($tracking !== '') {
            $lines[] = 'Tracking: ' . $tracking;
        }
        $lines[] = 'Message: ' . Str::limit(preg_replace('/\s+/', ' ', (string) $ticket->message) ?? (string) $ticket->message, 400);
        $lines[] = 'IP: ' . ($ip ?: 'unknown') . ' · Location: ' . ($location ?: 'Unknown location');
        $lines[] = 'Admin: ' . url('/portal/admin/tickets/' . $ticket->id);
        if (! empty($ticket->claim_reference)) {
            $lines[] = 'Claim: ' . $ticket->claim_reference;
        }

        return implode("\n", $lines);
    }

    /** Telegram alert for a new customer chat message. */
    public function chatAlertText(SupportConversation $conversation, SupportMessage $message, ?string $ip = null, ?string $location = null): string
    {
        $email = $conversation->customerEmail();
        $lines = [
            '💬 New support message — ' . $conversation->reference(),
            'Customer: ' . $conversation->customerName() . ($email !== '' ? ' <' . $email . '>' : ''),
        ];
        if (! empty($conversation->tracking_number)) {
            $lines[] = 'Tracking: ' . $conversation->tracking_number;
        }
        if (! empty($conversation->subject)) {
            $lines[] = 'Subject: ' . Str::limit((string) $conversation->subject, 160);
        }
        $lines[] = 'Message: ' . Str::limit(preg_replace('/\s+/', ' ', (string) $message->body) ?? (string) $message->body, 400);
        $lines[] = 'IP: ' . ($ip ?: 'unknown') . ' · Location: ' . ($location ?: 'Unknown location');
        $lines[] = 'Admin: ' . url('/portal/admin/support-chat/' . $conversation->id);
        $lines[] = 'Reply from Telegram: /replychat ' . $conversation->id . ' <message>';

        return implode("\n", $lines);
    }

    private function ticketTracking(SupportTicket $ticket): string
    {
        $tracking = trim((string) ($ticket->tracking_number ?? ''));
        if ($tracking === '' && preg_match('/\[Tracking:\s*([^\]]+)\]/i', (string) $ticket->subject, $m)) {
            $tracking = trim($m[1]);
        }

        return $tracking;
    }

    /**
     * Visitor IP + human-readable location. Geo lookup only runs when Telegram
     * is enabled (the only place the location is used), and never throws.
     *
     * @return array{0:?string,1:string}
     */
    private function context(?Request $request, bool $withGeo): array
    {
        $ip = null;
        try {
            $ip = ClientIp::fromRequest($request);
        } catch (\Throwable) {
            $ip = null;
        }
        $location = 'Unknown location';
        if ($withGeo && $ip) {
            try {
                $location = app(IpLocationService::class)->locationFor($ip);
            } catch (\Throwable) {
                $location = 'Unknown location';
            }
        }

        return [$ip, $location];
    }
}
