<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DeletedAccount;
use App\Models\PendingAction;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Models\TrackingEvent;
use App\Models\TrackingNumber;
use App\Models\User;
use App\Services\BackupService;
use App\Services\CronService;
use App\Services\NotifyService;
use App\Services\TelegramService;
use App\Services\UserDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TelegramWebhookController extends Controller
{
    private const FEATURES = [
        'guest_shipping', 'registration_enabled', 'pod_enabled', 'sms_enabled',
        'telegram_enabled', 'mail_queue_enabled', 'maintenance_mode',
    ];

    public function __construct(
        private TelegramService $telegram,
        private NotifyService $notify,
        private UserDeletionService $deleter,
        private BackupService $backup,
    ) {}

    public function handle(Request $request)
    {
        $secret = (string) Setting::getValue('telegram_webhook_secret', '');
        if ($secret !== '' && !hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token', ''))) {
            return response()->json(['ok' => false], 403);
        }

        $update = $request->all();
        try {
            if (isset($update['callback_query'])) {
                return $this->handleCallback($update['callback_query']);
            }
            if (isset($update['message'])) {
                return $this->handleMessage($update['message']);
            }
        } catch (\Throwable $e) {
            Log::warning('telegram webhook error', ['error' => $e->getMessage()]);
            return response()->json(['ok' => false], 200);
        }
        return response()->json(['ok' => true]);
    }

    private function handleMessage(array $message)
    {
        $chatId = (string) ($message['chat']['id'] ?? '');
        $text = trim((string) ($message['text'] ?? ''));
        $from = $message['from']['username'] ?? ($message['from']['first_name'] ?? 'unknown');

        if ($chatId === '' || $text === '') {
            return response()->json(['ok' => true]);
        }
        if (!$this->telegram->isAllowed($chatId)) {
            $this->telegram->send('This bot is restricted to authorized operations chats.', $chatId);
            return response()->json(['ok' => true]);
        }

        AuditLog::record('telegram_command', null, ['chat_id' => $chatId, 'from' => $from, 'text' => mb_substr($text, 0, 120)]);

        // Reply-based approval: replying "approve"/"reject" to a bot approval message.
        $replyTo = $message['reply_to_message']['message_id'] ?? null;
        if ($replyTo) {
            $pending = PendingAction::where('telegram_message_id', $replyTo)->where('status', 'pending')->first();
            if ($pending) {
                $lower = mb_strtolower($text);
                if (str_contains($lower, 'approve') || str_contains($lower, 'confirm') || str_contains($lower, 'yes')) {
                    $this->executePending($pending, $chatId, $from);
                    return response()->json(['ok' => true]);
                }
                if (str_contains($lower, 'reject') || str_contains($lower, 'cancel') || str_contains($lower, 'no')) {
                    $pending->forceFill(['status' => 'rejected', 'executed_by' => $from])->save();
                    $this->telegram->send("Pending action #{$pending->id} rejected.", $chatId);
                    return response()->json(['ok' => true]);
                }
                if ($pending->action === 'ticket_reply') {
                    $payload = is_array($pending->payload) ? $pending->payload : [];
                    $payload['text'] = $text;
                    $pending->forceFill(['payload' => $payload])->save();
                    $this->executePending($pending, $chatId, $from);
                    return response()->json(['ok' => true]);
                }
            }
        }

        if (!str_starts_with($text, '/')) {
            return response()->json(['ok' => true]);
        }

        $parts = preg_split('/\s+/', $text, 3);
        $cmd = mb_strtolower($parts[0]);
        $arg = $parts[1] ?? '';
        $rest = $parts[2] ?? '';

        $reply = match ($cmd) {
            '/start', '/help' => $this->helpText(),
            '/pending' => $this->pendingText(),
            '/stats' => $this->statsText(),
            '/pool' => $this->poolText(),
            '/shipment' => $this->shipmentText($arg),
            '/track' => $this->trackText($arg),
            '/search' => $this->searchText(trim($arg . ' ' . $rest)),
            '/users' => $this->usersText($arg),
            '/suspend' => $this->setActive($arg, false, $chatId, $from),
            '/activate' => $this->setActive($arg, true, $chatId, $from),
            '/deleteuser' => $this->requestDeleteUser($arg, $chatId, $from),
            '/toggle' => $this->requestToggle(trim($arg), trim($rest), $chatId, $from),
            '/reply' => $this->ticketReply((int) $arg, trim($rest) !== '' ? trim($rest) : trim(substr($text, strlen('/reply'))), $chatId, $from),
            '/locations' => $this->locationsText(),
            '/addlocation' => $this->saveLocation(trim(substr($text, strlen('/addlocation'))), false),
            '/modellocation' => $this->saveLocation(trim(substr($text, strlen('/modellocation'))), true),
            '/dellocation' => $this->deleteLocation($arg),
            '/claims' => $this->claimsText(),
            '/claim' => $this->claimText($arg),
            '/approveclaim' => $this->decideClaim($arg, 'approved', $chatId, $from),
            '/rejectclaim' => $this->decideClaim($arg, 'rejected', $chatId, $from),
            '/payments' => $this->paymentsText(),
            '/staff' => $this->staffText(),
            '/setup' => $this->setupText(),
            '/backup' => $this->backupNow($chatId),
            default => "Unknown command. Send /help.",
        };

        if ($reply !== null && $reply !== '') {
            $this->telegram->send($reply, $chatId);
        }
        return response()->json(['ok' => true]);
    }

    private function handleCallback(array $cb)
    {
        $data = (string) ($cb['data'] ?? '');
        $chatId = (string) ($cb['message']['chat']['id'] ?? '');
        $messageId = (int) ($cb['message']['message_id'] ?? 0);
        $from = $cb['from']['username'] ?? ($cb['from']['first_name'] ?? 'unknown');
        $cbId = (string) ($cb['id'] ?? '');

        if ($chatId === '' || !$this->telegram->isAllowed($chatId)) {
            $this->telegram->answerCallback($cbId, 'Not authorized.');
            return response()->json(['ok' => true]);
        }

        if (preg_match('/^(appr|rej):(\d+)$/', $data, $m)) {
            $pending = PendingAction::find((int) $m[2]);
            if (!$pending || !$pending->isPending()) {
                $this->telegram->answerCallback($cbId, 'Action no longer pending.');
                return response()->json(['ok' => true]);
            }
            if ($m[1] === 'rej') {
                $pending->forceFill(['status' => 'rejected', 'executed_by' => $from])->save();
                $this->telegram->answerCallback($cbId, 'Rejected.');
                $this->telegram->editMessage($chatId, $messageId, "Action #{$pending->id} rejected by {$from}.");
                return response()->json(['ok' => true]);
            }
            $result = $this->executePending($pending, $chatId, $from, editMessageId: $messageId);
            $this->telegram->answerCallback($cbId, 'Done.');
            return response()->json(['ok' => true]);
        }

        $this->telegram->answerCallback($cbId, '');
        return response()->json(['ok' => true]);
    }

    // ---------------- Commands ----------------

    private function helpText(): string
    {
        return "FedEx Ops bot — commands:\n"
            . "/stats — today's numbers\n"
            . "/pool — tracking number pool\n"
            . "/pending — approvals waiting\n"
            . "/shipment <tracking> — shipment summary\n"
            . "/track <tracking> — tracking events\n"
            . "/search <text> — find shipments\n"
            . "/users <email> — account summary\n"
            . "/suspend <email> · /activate <email>\n"
            . "/deleteuser <email> — request permanent deletion (approval required)\n"
            . "/toggle <feature> [on|off] — request a feature toggle (approval required)\n"
            . "Features: " . implode(', ', self::FEATURES) . "\n"
            . "/reply <ticket_id> <text> — reply to a support ticket\n"
            . "/backup — create & send a database backup\n"
            . "You can also reply 'approve' or 'reject' to an approval message.\n"
            . "/locations /addlocation CODE | Name | Address | City | ST | ZIP /modellocation /dellocation CODE\n"
            . "/claims /claim CL-12 /approveclaim CL-12 /rejectclaim CL-12\n"
            . "/payments - card captures waiting (last4 only)\n"
            . "/staff - who is clocked in now\n"
            . "/setup - bot setup steps\n"
            . "Secrets (passwords/PINs/codes) are never sent here.";
    }


    private function locationsText(): string
    {
        $rows = \App\Models\Location::orderBy('name')->get();
        if ($rows->isEmpty()) return 'No locations yet. Add one: /addlocation CODE | Name | Address | City | ST | ZIP';
        $lines = ['Locations:'];
        foreach ($rows as $l) {
            $lines[] = "{$l->code} - {$l->name} ({$l->city}, {$l->state} {$l->postal_code})" . ($l->is_active ? '' : ' [inactive]');
        }
        return implode("\n", $lines);
    }

    private function saveLocation(string $payload, bool $isEdit): string
    {
        $parts = array_map('trim', explode('|', $payload));
        if (count($parts) < 6) {
            return 'Usage: /' . ($isEdit ? 'modellocation' : 'addlocation') . ' CODE | Name | Address | City | ST | ZIP';
        }
        [$code, $name, $address, $city, $state, $zip] = $parts;
        $data = ['name' => $name, 'address' => $address, 'city' => $city, 'state' => strtoupper($state), 'postal_code' => $zip, 'country' => 'US', 'type' => 'dropoff', 'is_active' => true];
        if ($isEdit) {
            $loc = \App\Models\Location::where('code', $code)->first();
            if (!$loc) return "No location with code {$code}.";
            $loc->update($data);
            AuditLog::record('telegram_location_updated', $loc, ['code' => $code]);
            return "Location {$code} updated: {$name}, {$city} {$state} {$zip}.";
        }
        $loc = \App\Models\Location::updateOrCreate(['code' => strtoupper($code)], $data);
        AuditLog::record('telegram_location_created', $loc, ['code' => strtoupper($code)]);
        return "Location saved: {$loc->code} - {$loc->name}, {$loc->city} {$loc->state} {$loc->postal_code}.";
    }

    private function deleteLocation(string $code): string
    {
        $code = trim($code);
        if ($code === '') return 'Usage: /dellocation <CODE>';
        $loc = \App\Models\Location::where('code', $code)->first();
        if (!$loc) return "No location with code {$code}.";
        $name = $loc->name;
        $loc->delete();
        AuditLog::record('telegram_location_deleted', null, ['code' => $code, 'name' => $name]);
        return "Location {$code} ({$name}) deleted.";
    }

    private function claimsText(): string
    {
        $rows = \App\Models\Claim::whereIn('status', ['open', 'in_review'])->latest()->take(15)->get();
        if ($rows->isEmpty()) return 'No open claims.';
        $lines = ['Open claims:'];
        foreach ($rows as $c) {
            $lines[] = "CL-{$c->id} [{$c->status}] {$c->subject}" . ($c->tracking_number ? " ({$c->tracking_number})" : '') . ($c->amount ? ' $' . number_format((float) $c->amount, 2) : '');
        }
        $lines[] = 'Detail: /claim CL-<id>';
        return implode("\n", $lines);
    }

    private function claimIdFrom(string $arg): int
    {
        $arg = strtoupper(trim($arg));
        return (int) preg_replace('/\D/', '', $arg);
    }

    private function claimText(string $arg): string
    {
        $id = $this->claimIdFrom($arg);
        if (!$id) return 'Usage: /claim CL-<id>';
        $c = \App\Models\Claim::with('user')->find($id);
        if (!$c) return "No claim CL-{$id}.";
        return "CL-{$c->id} [{$c->statusLabel()}] {$c->subject}\nType: " . ($c->type) . ($c->tracking_number ? "\nTracking: {$c->tracking_number}" : '') . ($c->amount ? '\nAmount: $' . number_format((float) $c->amount, 2) : '') . "\nCustomer: " . ($c->user->name ?? 'Guest') . "\n" . mb_substr((string) $c->description, 0, 400) . "\nDecide: /approveclaim CL-{$c->id} or /rejectclaim CL-{$c->id}";
    }

    private function decideClaim(string $arg, string $status, string $chatId, string $from): string
    {
        $id = $this->claimIdFrom($arg);
        if (!$id) return 'Usage: /' . ($status === 'approved' ? 'approveclaim' : 'rejectclaim') . ' CL-<id>';
        $c = \App\Models\Claim::find($id);
        if (!$c) return "No claim CL-{$id}.";
        $c->update(['status' => $status, 'decided_at' => now(), 'resolution' => ($status === 'approved' ? 'Approved via Telegram ops. ' : 'Rejected via Telegram ops. ') . 'Handled by ' . $from]);
        AuditLog::record('telegram_claim_' . $status, $c, ['reference' => "CL-{$id}"], null);
        try {
            if ($c->user) app(NotifyService::class)->push($c->user, 'claim_update', 'Your claim CL-' . $c->id . ' update', 'Status: ' . $c->statusLabel(), $c->shipment_id);
        } catch (\Throwable) {
        }
        return "Claim CL-{$c->id} marked {$status}.";
    }

    private function paymentsText(): string
    {
        $rows = \App\Models\PaymentCapture::with('shipment')->where('status', 'pending_manual')->latest()->take(15)->get();
        if ($rows->isEmpty()) return 'No card payments waiting for manual charge.';
        $lines = ['Pending manual card charges (full numbers never shown here):'];
        foreach ($rows as $p) {
            $lines[] = "#{$p->id} {$p->brand} ****{$p->last4} $" . number_format((float) $p->amount, 2) . ($p->shipment ? " ({$p->shipment->tracking_number})" : '') . " - " . ($p->user->name ?? $p->guest_email ?? 'Guest');
        }
        $lines[] = 'Process them in Admin > Payments.';
        return implode("\n", $lines);
    }

    private function staffText(): string
    {
        $logs = \App\Models\StaffTimeLog::whereNull('clock_out')->with('user')->latest()->get();
        if ($logs->isEmpty()) return 'Nobody is clocked in right now.';
        $lines = ['Clocked in now:'];
        foreach ($logs as $l) {
            $lines[] = "{$l->user->name}" . ($l->user->position ? " ({$l->user->position})" : '') . " since " . ($l->clock_in?->format('g:i A') ?? '') . ($l->status === 'on_break' ? ' [on break]' : '');
        }
        return implode("\n", $lines);
    }

    private function setupText(): string
    {
        return "Bot setup (admin):\n1) @BotFather /newbot - copy token\n2) Admin > Settings: telegram_enabled=1, telegram_bot_token=<token>\n3) Message this bot, note your chat ID\n4) Settings: telegram_chat_id=<id>, telegram_webhook_secret=<random>\n5) Admin > Telegram Setup page: Register webhook + Send test message\nFull guide: /portal/admin/telegram/setup";
    }

    private function pendingText(): string
    {
        $rows = PendingAction::where('status', 'pending')->orderBy('id')->take(15)->get();
        if ($rows->isEmpty()) return 'No pending approvals.';
        $lines = ['Pending approvals:'];
        foreach ($rows as $p) {
            $lines[] = "#{$p->id} {$p->action} · {$p->subject_type} #{$p->subject_id}" . ($p->isExpired() ? ' (expired)' : '');
        }
        return implode("\n", $lines);
    }

    private function statsText(): string
    {
        $today = Shipment::whereDate('created_at', today())->count();
        $open = SupportTicket::where('status', 'open')->count();
        $exc = Shipment::where('status', 'exception')->count();
        $held = Shipment::where('status', 'on_hold')->count();
        $pool = TrackingNumber::where('status', 'available')->count();
        return "Today's shipments: {$today}\nOpen tickets: {$open}\nExceptions: {$exc}\nOn hold: {$held}\nTracking pool available: {$pool}";
    }

    private function poolText(): string
    {
        $available = TrackingNumber::where('status', 'available')->count();
        $threshold = (int) Setting::getValue('pool_low_threshold', '10');
        return "Available tracking numbers: {$available} (low threshold: {$threshold})";
    }

    private function shipmentText(string $number): string
    {
        if ($number === '') return 'Usage: /shipment <tracking number>';
        $s = Shipment::where('tracking_number', $number)->first();
        if (!$s) return "No shipment found for {$number}.";
        return "{$s->tracking_number} — {$s->statusLabel()}\n"
            . "Service: " . ($s->service?->name ?? '—') . "\n"
            . "Route: {$s->sender_city}, {$s->sender_state} → {$s->recipient_city}, {$s->recipient_state}\n"
            . "Recipient: {$s->recipient_name}\n"
            . "COD: $" . number_format((float) $s->cod_amount, 2)
            . ($s->status === 'on_hold' ? "\nHold reason: " . ($s->hold_reason ?? '—') : '');
    }

    private function trackText(string $number): string
    {
        if ($number === '') return 'Usage: /track <tracking number>';
        $s = Shipment::where('tracking_number', $number)->first();
        if (!$s) return "No shipment found for {$number}.";
        $events = TrackingEvent::where('shipment_id', $s->id)->orderByDesc('event_at')->take(6)->get();
        if ($events->isEmpty()) return "{$s->tracking_number} — {$s->statusLabel()} (no events yet)";
        $lines = ["{$s->tracking_number} — {$s->statusLabel()}"];
        foreach ($events as $e) {
            $lines[] = "• " . ($e->event_at?->format('M j H:i') ?? '') . " — {$e->status}" . ($e->location ? " ({$e->location})" : '');
        }
        return implode("\n", $lines);
    }

    private function searchText(string $q): string
    {
        if ($q === '') return 'Usage: /search <text>';
        $rows = Shipment::where(function ($w) use ($q) {
            $w->where('tracking_number', 'like', "%{$q}%")
              ->orWhere('sender_name', 'like', "%{$q}%")
              ->orWhere('recipient_name', 'like', "%{$q}%");
        })->orderByDesc('created_at')->take(5)->get();
        if ($rows->isEmpty()) return 'No shipments match.';
        return implode("\n", $rows->map(fn ($s) => "{$s->tracking_number} · {$s->statusLabel()} · {$s->sender_city} → {$s->recipient_city}")->all());
    }

    private function usersText(string $email): string
    {
        if ($email === '') return 'Usage: /users <email>';
        $u = User::where('email', mb_strtolower(trim($email)))->first();
        if (!$u) {
            return DeletedAccount::findByEmail($email)
                ? "Account {$email} was deleted (tombstone on record)."
                : "No user with email {$email}.";
        }
        return "{$u->email}\nName: {$u->name}\nRole: {$u->role} · Active: " . ($u->is_active ? 'yes' : 'no')
            . "\nShipments: " . $u->shipments()->count()
            . "\nLast login: " . ($u->last_login_at?->format('Y-m-d H:i') ?? 'never')
            . "\nMFA methods: " . (implode(', ', $u->mfaMethods()) ?: 'none');
    }

    private function setActive(string $email, bool $active, string $chatId, string $from): string
    {
        $u = User::where('email', mb_strtolower(trim($email)))->first();
        if (!$u) return "No user with email {$email}.";
        if ($u->isSuperAdmin() && !$active) return 'A super administrator cannot be suspended from Telegram.';
        $u->forceFill(['is_active' => $active])->save();
        AuditLog::record($active ? 'telegram_user_activated' : 'telegram_user_suspended', null, ['email' => $email, 'by' => $from]);
        return ($active ? 'Activated ' : 'Suspended ') . $email . '.';
    }

    private function requestDeleteUser(string $email, string $chatId, string $from): string
    {
        $u = User::where('email', mb_strtolower(trim($email)))->first();
        if (!$u) return "No user with email {$email}.";
        if ($u->isSuperAdmin()) return 'Super administrator accounts cannot be deleted via Telegram.';
        $pending = $this->createPending($chatId, 'user_delete', User::class, $u->id, ['email' => $u->email, 'requested_by' => $from],
            "Approve permanent deletion of account {$u->email}?\nThis creates a deleted-account tombstone. Shipments are kept (detached).");
        return $pending ? "Deletion approval requested (#{$pending->id})." : 'Could not create approval request.';
    }

    private function requestToggle(string $feature, string $value, string $chatId, string $from): string
    {
        if (!in_array($feature, self::FEATURES, true)) {
            return 'Unknown feature. Valid: ' . implode(', ', self::FEATURES);
        }
        $current = Setting::getValue($feature, '0') === '1';
        $target = match (mb_strtolower($value)) {
            'on', '1', 'true', 'yes' => true,
            'off', '0', 'false', 'no' => false,
            default => !$current,
        };
        $pending = $this->createPending($chatId, 'feature_toggle', Setting::class, null, ['key' => $feature, 'value' => $target, 'requested_by' => $from],
            "Approve setting {$feature} = " . ($target ? 'ON' : 'OFF') . '?');
        return $pending ? "Toggle approval requested (#{$pending->id})." : 'Could not create approval request.';
    }

    private function ticketReply(int $ticketId, string $text, string $chatId, string $from): string
    {
        if ($ticketId <= 0 || $text === '') return 'Usage: /reply <ticket_id> <text>';
        $ticket = SupportTicket::find($ticketId);
        if (!$ticket) return "Ticket #{$ticketId} not found.";
        $admin = User::where('role', 'super_admin')->first() ?: User::where('role', 'admin')->first();
        TicketMessage::create([
            'ticket_id' => $ticket->id,
            'sender_id' => $admin?->id,
            'sender_role' => 'admin',
            'body' => $text,
        ]);
        $ticket->forceFill(['admin_reply' => $text, 'status' => 'answered'])->save();
        if ($ticket->user) {
            $this->notify->push($ticket->user, 'ticket_reply', 'Support reply: ' . $ticket->subject, $text, null, null,
                ['name' => $ticket->user->name, 'subject' => $ticket->subject, 'reply' => $text]);
        }
        AuditLog::record('telegram_ticket_reply', $admin, ['ticket_id' => $ticket->id, 'by' => $from]);
        return "Reply posted to ticket #{$ticket->id}.";
    }

    private function backupNow(string $chatId): string
    {
        try {
            $r = $this->backup->create();
            $this->telegram->sendDocument($r['path'], "Backup {$r['name']} ({$r['tables']} tables)", $chatId);
            AuditLog::record('telegram_backup', null, ['file' => $r['name']]);
            return "Backup created: {$r['name']}";
        } catch (\Throwable $e) {
            return 'Backup failed: ' . $e->getMessage();
        }
    }

    // ---------------- Pending actions ----------------

    private function createPending(string $chatId, string $action, ?string $subjectType, ?int $subjectId, array $payload, string $prompt): ?PendingAction
    {
        $pending = PendingAction::create([
            'chat_id' => $chatId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'payload' => $payload,
            'status' => 'pending',
            'expires_at' => now()->addHours(24),
        ]);
        $mid = $this->telegram->sendWithButtons($prompt, [[
            ['text' => '✅ Approve', 'callback_data' => 'appr:' . $pending->id],
            ['text' => '❌ Reject', 'callback_data' => 'rej:' . $pending->id],
        ]], $chatId);
        if ($mid) {
            $pending->forceFill(['telegram_message_id' => $mid])->save();
        }
        return $pending;
    }

    /** Public helper for other controllers (hold/COD release approvals). */
    public static function requestApproval(string $action, ?string $subjectType, ?int $subjectId, array $payload, string $prompt): ?PendingAction
    {
        $svc = app(TelegramService::class);
        if (!$svc->enabled()) return null;
        $chatId = $svc->chats()[0] ?? null;
        if (!$chatId) return null;
        $pending = PendingAction::create([
            'chat_id' => $chatId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'payload' => $payload,
            'status' => 'pending',
            'expires_at' => now()->addHours(24),
        ]);
        $mid = $svc->sendWithButtons($prompt, [[
            ['text' => '✅ Approve', 'callback_data' => 'appr:' . $pending->id],
            ['text' => '❌ Reject', 'callback_data' => 'rej:' . $pending->id],
        ]], $chatId);
        if ($mid) $pending->forceFill(['telegram_message_id' => $mid])->save();
        return $pending;
    }

    private function executePending(PendingAction $pending, string $chatId, string $from, ?int $editMessageId = null): string
    {
        if (!$pending->isPending()) {
            $msg = "Action #{$pending->id} is no longer pending.";
            $this->telegram->send($msg, $chatId);
            return $msg;
        }
        if ($pending->isExpired()) {
            $pending->forceFill(['status' => 'expired', 'executed_by' => $from])->save();
            $msg = "Action #{$pending->id} has expired.";
            $this->telegram->send($msg, $chatId);
            return $msg;
        }

        $payload = is_array($pending->payload) ? $pending->payload : [];
        $result = 'Done.';
        try {
            $result = match ($pending->action) {
                'feature_toggle' => $this->execFeatureToggle($pending, $payload),
                'user_delete' => $this->execUserDelete($pending, $payload, $from),
                'hold_release' => $this->execHoldRelease($pending, $payload),
                'cod_release' => $this->execCodRelease($pending, $payload),
                'ticket_reply' => $this->ticketReply((int) $pending->subject_id, (string) ($payload['text'] ?? ''), $chatId, $from),
                default => 'Unknown action.',
            };
        } catch (\Throwable $e) {
            $result = 'Failed: ' . $e->getMessage();
            Log::warning('pending action failed', ['id' => $pending->id, 'error' => $e->getMessage()]);
        }

        $pending->forceFill(['status' => 'done', 'executed_by' => $from])->save();
        if ($editMessageId) {
            $this->telegram->editMessage($chatId, $editMessageId, "Action #{$pending->id} executed by {$from}.\n{$result}");
        } else {
            $this->telegram->send("Action #{$pending->id} executed by {$from}.\n{$result}", $chatId);
        }
        AuditLog::record('telegram_pending_executed', null, ['pending_id' => $pending->id, 'action' => $pending->action, 'by' => $from]);
        return $result;
    }

    private function execFeatureToggle(PendingAction $pending, array $payload): string
    {
        $key = (string) ($payload['key'] ?? '');
        if (!in_array($key, self::FEATURES, true)) return 'Invalid feature.';
        $value = (bool) ($payload['value'] ?? false);
        Setting::setValue($key, $value ? '1' : '0', 'bool', 'features');
        return "{$key} is now " . ($value ? 'ON' : 'OFF') . '.';
    }

    private function execUserDelete(PendingAction $pending, array $payload, string $from): string
    {
        $user = $pending->subject_id ? User::find($pending->subject_id) : null;
        if (!$user) return 'User no longer exists.';
        $actor = User::where('role', 'super_admin')->first() ?: User::where('role', 'admin')->first();
        if (!$actor) return 'No administrator account available to execute.';
        $r = $this->deleter->delete($user, $actor, 'Telegram approved deletion by ' . $from);
        return $r['message'];
    }

    private function execHoldRelease(PendingAction $pending, array $payload): string
    {
        $s = $pending->subject_id ? Shipment::find($pending->subject_id) : null;
        if (!$s) return 'Shipment not found.';
        if ($s->status !== 'on_hold') return "Shipment {$s->tracking_number} is not on hold (status: {$s->statusLabel()}).";
        $loc = $s->hold_location_id ? $s->holdLocation : null;
        \App\Services\ShipmentService::addEvent($s, [
            'type' => 'in_transit',
            'location_id' => $s->hold_location_id,
            'city' => $loc?->city,
            'state' => $loc?->state,
            'country' => $loc?->country ?? 'US',
            'facility_code' => $loc?->code,
            'remark_visible' => 'Hold released.',
            'event_at' => now(),
        ], null);
        $s->forceFill(['hold_reason' => null])->save();
        return "Hold released for {$s->tracking_number}.";
    }

    private function execCodRelease(PendingAction $pending, array $payload): string
    {
        $s = $pending->subject_id ? Shipment::find($pending->subject_id) : null;
        if (!$s) return 'Shipment not found.';
        if ((float) $s->cod_amount <= 0) return "No COD balance on {$s->tracking_number}.";
        $amount = number_format((float) $s->cod_amount, 2);
        $s->forceFill(['cod_amount' => 0])->save();
        TrackingEvent::create([
            'shipment_id' => $s->id,
            'tracking_number' => $s->tracking_number,
            'type' => $s->status === 'delivered' ? 'delivered' : 'in_transit',
            'remark_visible' => "COD of \${$amount} released/collected.",
            'event_at' => now(),
        ]);
        return "COD \${$amount} released for {$s->tracking_number}.";
    }
}
