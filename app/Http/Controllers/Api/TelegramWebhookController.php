<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\DeletedAccount;
use App\Models\Location;
use App\Models\PaymentCapture;
use App\Models\PendingAction;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\StaffPayoutRequest;
use App\Models\StaffTimeLog;
use App\Models\SupportConversation;
use App\Models\SupportTicket;
use App\Models\TrackingEvent;
use App\Models\TrackingNumber;
use App\Models\User;
use App\Services\ActivityNotifier;
use App\Services\BackupService;
use App\Services\ShipmentDocumentService;
use App\Services\ShipmentService;
use App\Services\SupportChatService;
use App\Services\TrackingNumberService;
use App\Services\TelegramApprovalService;
use App\Services\TelegramService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Telegram bot control surface.
 *
 * Security model (fail-closed):
 *  - the endpoint rejects every request while `telegram_webhook_secret` is empty;
 *  - X-Telegram-Bot-Api-Secret-Token must hash_equals() the configured secret;
 *  - only chat ids in the allow-list (setting chat id / admin list / env fallback)
 *    may drive commands or callbacks; anything else is ignored with HTTP 200 so
 *    scanners get no feedback;
 *  - tokens/secrets are never logged (TelegramService::redact()).
 *
 * Reliability model:
 *  - every update is recorded in telegram_updates by unique update_id; duplicates
 *    are acknowledged without re-execution;
 *  - handler crashes are logged and acknowledged (200 ok:false) for deterministic
 *    failures, or returned as 500 for transient infra failures so Telegram retries;
 *  - approvals execute through TelegramApprovalService (transaction + row lock).
 */
class TelegramWebhookController extends Controller
{
    /** Feature flags that may be toggled with /toggle (approval required). */
    private const FEATURES = TelegramApprovalService::FEATURE_KEYS;

    private const MAX_APPROVAL_CARDS = 5;

    /** Cap the number of chats a /broadcast may hit. */
    private const DEFAULT_BROADCAST_LIMIT = 25;

    /**
     * Command registry: command → controller method. Add new commands here;
     * no growing if/switch chain.
     */
    private const COMMANDS = [
        '/start' => 'cmdStart',
        '/menu' => 'cmdMenu',
        '/help' => 'cmdHelp',
        '/ops' => 'cmdOps',
        '/status' => 'cmdStatus',
        '/health' => 'cmdHealth',
        '/pending' => 'cmdPending',
        '/approve' => 'cmdApprove',
        '/reject' => 'cmdReject',
        '/locations' => 'cmdLocations',
        '/addlocation' => 'cmdAddLocation',
        '/modellocation' => 'cmdModelLocation',
        '/dellocation' => 'cmdDelLocation',
        '/claims' => 'cmdClaims',
        '/claim' => 'cmdClaim',
        '/approveclaim' => 'cmdApproveClaim',
        '/rejectclaim' => 'cmdRejectClaim',
        '/staff' => 'cmdStaff',
        '/payments' => 'cmdPayments',
        '/backup' => 'cmdBackup',
        '/broadcast' => 'cmdBroadcast',
        '/reply' => 'cmdReply',
        '/stats' => 'cmdStats',
        '/pool' => 'cmdPool',
        '/shipments' => 'cmdShipments',
        '/shipment' => 'cmdShipment',
        '/note' => 'cmdShipmentNote',
        '/photo' => 'cmdShipmentPhoto',
        '/podphoto' => 'cmdShipmentPodPhoto',
        '/track' => 'cmdTrack',
        '/search' => 'cmdSearch',
        '/delivery' => 'cmdDelivery',
        '/users' => 'cmdUsers',
        '/suspend' => 'cmdSuspend',
        '/activate' => 'cmdActivate',
        '/mfa' => 'cmdMfa',
        '/setpin' => 'cmdMfaSetPin',
        '/deleteuser' => 'cmdDeleteUser',
        '/toggle' => 'cmdToggle',
        '/setup' => 'cmdSetup',
        '/test' => 'cmdTest',
        '/newshipment' => 'cmdNewShipment',
        '/createshipment' => 'cmdNewShipment',
        '/cancel' => 'cmdCancel',
        // Two-way support chat + shipment invalidation.
        '/chats' => 'cmdChats',
        '/chat' => 'cmdChat',
        '/replychat' => 'cmdReplyChat',
        '/chatreply' => 'cmdReplyChat',
        '/invalidate' => 'cmdInvalidate',
        '/void' => 'cmdInvalidate',
        '/restore' => 'cmdRestore',
    ];

    /**
     * Callback registry: callback_data prefix → controller method.
     * New keyboards must use one of these prefixes, never an if-chain.
     */
    private const CALLBACKS = [
        'pa' => 'cbPending',          // pa:approve:<id> / pa:reject:<id>
        'appr' => 'cbPendingLegacyApprove', // legacy appr:<id>
        'rej' => 'cbPendingLegacyReject',   // legacy rej:<id>
        'claim' => 'cbClaim',         // claim:approve:<id> / claim:reject:<id>
        'payout' => 'cbPayout',       // payout:approve:<id> / payout:reject:<id>
        'wsvc' => 'cbWizardService',  // wsvc:<service_id|0>  (shipment wizard, step 2)
        'wconf' => 'cbWizardConfirm', // wconf:create / wconf:cancel (shipment wizard, step 7)
        'shipview' => 'cbShipmentView',     // shipview:<id>       open a shipment
        'shipset' => 'cbShipmentSet',       // shipset:<id>        show status buttons
        'shipstat' => 'cbShipmentStatus',   // shipstat:<id>:<status>  apply a status
        'shipref' => 'cbShipmentRefresh',   // shipref:<id>        refresh a shipment card
        'shipnote' => 'cbShipmentNote',     // shipnote:<id>       prompt: reply with a tracking note
        'shipphoto' => 'cbShipmentPhoto',   // shipphoto:<id>      prompt: send a tracking photo
        'shippod' => 'cbShipmentPod',       // shippod:<id>        prompt: send a POD photo (marks delivered)
        'deliv' => 'cbDelivery',            // deliv:approve:<id> / deliv:decline:<id>
        'ops' => 'cbOps',                   // ops:<status|health|stats|backup|setup|delivery|menu>
        'run' => 'cbRun',                   // run:<command>       next-step refresh buttons
        'userview' => 'cbUserView',         // userview:<id>       user card
        'mfa' => 'cbMfa',                   // mfa:<action>[:<user_id>]  sign-in security (PIN / require / exempt / suspend)
        'locview' => 'cbLocView',           // locview:<id>        location card
        'chatview' => 'cbChatView',         // chatview:<id> / chatview:reply:<id>  support chat thread
    ];

    /**
     * Reply-keyboard layout: rows of button labels. The label is also the
     * routing key (see MENU_ACTIONS), so tapping a button runs the command.
     */
    private const MENU_ACTIONS = [
        '📦 Shipments' => '/shipments',
        '🔍 Track a package' => '/track',
        '⏳ Pending approvals' => '/pending',
        '📝 Claims' => '/claims',
        '💳 Payments' => '/payments',
        '👥 Users' => '/users',
        '📍 Locations' => '/locations',
        '🚚 Delivery changes' => '/delivery',
        '🛠 Ops' => '/ops',
        '❓ Help' => '/help',
    ];

    /** Commands whose reply carries the persistent reply-keyboard menu. */
    private const MENU_COMMANDS = ['/start', '/menu', '/help'];

    /** Backup caption: the archive is encrypted and the password never enters chat. */
    private const BACKUP_CAPTION = '🔐 Encrypted backup attached. The decryption password is on Admin → Backups and is never sent in chat.';

    /** Cross-feature contract classes; resolved defensively so the bot boots without them. */
    private const DELIVERY_MODEL = 'App\\Models\\DeliveryChangeRequest';
    private const DELIVERY_SERVICE = 'App\\Services\\DeliveryChangeService';
    private const TRACKING_NOTIFIER = 'App\\Services\\TrackingNotificationService';

    /** How long a bot message stays linked to its shipment for reply-reply status changes. */
    private const SHIPMENT_MESSAGE_TTL_DAYS = 7;

    /** Short one-line tips appended to common replies (kept in one place so tests can match them). */
    private const HELP_TIP = 'Tip: send /help to see everything I can do.';
    private const PENDING_TIP = "Tip: Tap ✅ Approve or ❌ Reject on a card, or reply 'approve <id>'.";
    private const WIZARD_TIP = 'Tip: send /cancel at any time to stop.';

    /** Plain-English labels for /toggle features (command argument => label). */
    private const FEATURE_LABELS = [
        'guest_shipping' => 'guest shipping',
        'registration_enabled' => 'customer registration',
        'pod_enabled' => 'proof of delivery',
        'sms_enabled' => 'SMS notifications',
        'telegram_enabled' => 'Telegram bot',
        'mail_queue_enabled' => 'queued email',
        'maintenance_mode' => 'maintenance mode',
    ];

    /** Plain-English names for approval types shown on Telegram cards and lists. */
    private const ACTION_LABELS = [
        'payment_capture_approve' => 'Approve a manual card charge',
        'payment_capture_reject' => 'Reject a manual card charge',
        'claim_decide' => 'Decide a claim',
        'staff_payout' => 'Decide a staff payout',
        'shipment_hold_release' => 'Release a shipment hold',
        'hold_release' => 'Release a shipment hold',
        'cod_release' => 'Release a cash-on-delivery charge',
        'user_delete' => 'Delete a user account',
        'feature_toggle' => 'Turn a feature on or off',
        'ticket_reply' => 'Post a support ticket reply',
    ];

    /** Friendly record names for approval cards (replaces raw model class names). */
    private const SUBJECT_LABELS = [
        'User' => 'User',
        'Claim' => 'Claim',
        'PaymentCapture' => 'Payment',
        'Shipment' => 'Shipment',
        'StaffPayoutRequest' => 'Payout request',
        'SupportTicket' => 'Support ticket',
        'Setting' => 'Feature setting',
    ];

    /** Interactive /newshipment wizard: state TTL and step order. */
    private const WIZARD_TTL_MINUTES = 15;
    private const WIZARD_STEPS = ['email', 'service', 'sender', 'recipient', 'package', 'value', 'confirm'];

    /** Allowed vocabulary for the wizard "contents" field (matches Shipment::contents_type). */
    private const WIZARD_CONTENT_TYPES = ['merchandise', 'documents', 'gift', 'perishable', 'sample', 'personal_effects', 'return', 'repair', 'other'];

    public function __construct(
        private TelegramService $telegram,
        private TelegramApprovalService $approvals,
        private BackupService $backup,
        private ShipmentDocumentService $documents,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        // ---- Fail-closed secret check -------------------------------------
        $secret = $this->telegram->webhookSecret();
        if ($secret === '') {
            Log::warning('telegram webhook rejected: telegram_webhook_secret is not configured (fail-closed)');

            return response()->json(['ok' => false, 'error' => 'webhook_not_configured'], 403);
        }
        $provided = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');
        if ($provided === '' || !hash_equals($secret, $provided)) {
            Log::warning('telegram webhook rejected: invalid secret token', ['ip' => $request->ip()]);

            return response()->json(['ok' => false, 'error' => 'unauthorized'], 403);
        }

        // ---- Payload + update_id dedupe -----------------------------------
        $update = $request->json()->all();
        if (!is_array($update) || $update === []) {
            return response()->json(['ok' => false, 'error' => 'invalid_payload'], 422);
        }
        $updateId = (int) ($update['update_id'] ?? 0);
        if ($updateId <= 0) {
            return response()->json(['ok' => false, 'error' => 'missing_update_id'], 422);
        }

        $reserved = $this->reserveUpdate($updateId, $update);
        if ($reserved === null) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        try {
            $handler = $this->dispatch($update);
            DB::table('telegram_updates')->where('update_id', $updateId)->update([
                'handler' => $handler,
                'processed_at' => now(),
                'failed_at' => null,
                'error' => null,
                'updated_at' => now(),
            ]);

            return response()->json(['ok' => true]);
        } catch (Throwable $e) {
            $safe = $this->telegram->redact($e->getMessage());
            Log::error('telegram webhook handler failed', [
                'update_id' => $updateId,
                'update_type' => $this->updateType($update),
                'error' => Str::limit($safe, 300),
            ]);
            DB::table('telegram_updates')->where('update_id', $updateId)->update([
                'failed_at' => now(),
                'error' => Str::limit($safe, 500),
                'updated_at' => now(),
            ]);

            if ($this->isTransientFailure($e)) {
                // Transient infrastructure failure: drop the dedupe row so
                // Telegram's retry is processed instead of being ignored.
                DB::table('telegram_updates')->where('update_id', $updateId)->delete();

                return response()->json(['ok' => false, 'error' => 'temporary_failure'], 500);
            }

            // Deterministic handler failure: already logged, acknowledge so a
            // broken update is not retried for 24h, but never pretend success.
            DB::table('telegram_updates')->where('update_id', $updateId)->update([
                'processed_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json(['ok' => false, 'error' => 'internal_error'], 200);
        }
    }

    // ------------------------------------------------------------------
    // Dedupe ledger (telegram_updates)
    // ------------------------------------------------------------------

    /**
     * Reserve an update_id. Returns null when this delivery is a duplicate.
     *
     * @return object|null
     */
    private function reserveUpdate(int $updateId, array $update): ?object
    {
        $existing = DB::table('telegram_updates')->where('update_id', $updateId)->first();
        if ($existing) {
            if ($existing->processed_at !== null) {
                return null; // already handled
            }
            $updatedAt = $existing->updated_at ? strtotime((string) $existing->updated_at) : 0;
            if ($updatedAt > time() - 120) {
                return null; // another delivery is still in flight
            }
            // Stale in-flight row (previous attempt crashed): reclaim it.
            DB::table('telegram_updates')->where('update_id', $updateId)->update(['updated_at' => now()]);

            return $existing;
        }

        $now = now();
        $inserted = DB::table('telegram_updates')->insertOrIgnore([
            'update_id' => $updateId,
            'update_type' => $this->updateType($update),
            'chat_id' => $this->updateChatId($update),
            'handler' => null,
            'processed_at' => null,
            'failed_at' => null,
            'error' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        if ($inserted === 0) {
            return null; // lost a race with a concurrent delivery
        }

        return DB::table('telegram_updates')->where('update_id', $updateId)->first();
    }

    // ------------------------------------------------------------------
    // Dispatch
    // ------------------------------------------------------------------

    private function dispatch(array $update): string
    {
        if (isset($update['callback_query']) && is_array($update['callback_query'])) {
            return $this->handleCallback($update['callback_query']);
        }
        if (isset($update['message']) && is_array($update['message'])) {
            return $this->handleMessage($update['message']);
        }

        return 'ignored:' . $this->updateType($update);
    }

    private function handleMessage(array $message): string
    {
        $chatId = $this->chatId($message['chat'] ?? []);
        $text = trim((string) ($message['text'] ?? ''));
        if ($chatId === '') {
            return 'ignored:no_chat';
        }
        if (!$this->telegram->isAllowed($chatId)) {
            Log::warning('telegram webhook ignored message from unauthorized chat', ['update_type' => 'message']);

            return 'ignored:unauthorized_chat';
        }

        // Photo messages: captured for an active photo/POD prompt, or when
        // sent as a reply to a shipment card. Captions may carry the note text.
        $photo = $message['photo'] ?? null;
        if (is_array($photo) && $photo !== []) {
            $actor = $this->actorName($message['from'] ?? []);
            AuditLog::record('telegram_command', null, [
                'chat_id' => $chatId,
                'from' => $actor,
                'text' => '[photo]',
            ]);
            $caption = trim((string) ($message['caption'] ?? ''));
            if ($this->handleShipmentPhotoMessage($message, $chatId, $actor, $photo, $caption)) {
                return 'message:shipment_photo';
            }

            return 'ignored:non_text_message';
        }

        if ($text === '') {
            return 'ignored:non_text_message';
        }

        $actor = $this->actorName($message['from'] ?? []);

        // An active "set PIN" prompt owns the next message. Intercept BEFORE
        // the audit record below so the PIN itself is never written to logs.
        if ($this->handleMfaPinPromptText($message, $chatId, $actor, $text)) {
            return 'message:mfa_pin_prompt';
        }

        AuditLog::record('telegram_command', null, [
            'chat_id' => $chatId,
            'from' => $actor,
            'text' => mb_substr($text, 0, 120),
        ]);

        // Replying to an approval card is explicit: it wins even while the
        // shipment wizard is collecting free text.
        if ($this->handleReplyToApproval($message, $chatId, $actor, $text)) {
            return 'message:reply_approval';
        }

        // An active note/photo prompt owns the next message (text note, or a
        // reminder while a photo is expected). Slash commands still work.
        if ($this->handleShipmentPromptText($message, $chatId, $actor, $text)) {
            return 'message:shipment_prompt';
        }

        // An active support-chat reply prompt (from an inline Reply button)
        // owns the next plain message: it becomes the staff reply.
        if ($this->handleChatReplyPromptText($message, $chatId, $actor, $text)) {
            return 'message:chat_reply_prompt';
        }

        // Plain "approve 12" / "reject 12 reason" in the chat (no slash needed).
        if ($this->handlePlainApproval($text, $chatId, $actor)) {
            return 'message:plain_approval';
        }

        // Replying to a shipment card (or to any message naming a tracking
        // number) can change that shipment's status.
        if ($this->handleReplyToShipment($message, $chatId, $actor, $text)) {
            return 'message:reply_shipment';
        }

        // "status 281397569145 delivered", "mark 281397569145 delivered",
        // "delivered 281397569145" and similar plain-English status changes.
        if ($this->handleStatusText($text, $chatId, $actor)) {
            return 'message:shipment_status';
        }

        // Reply-keyboard buttons arrive as plain text: route them exactly like
        // the matching slash command (emoji/spacing/case-insensitive).
        $menu = $this->menuCommandFor($text);
        if ($menu !== null) {
            [$command, $args] = $menu;
            $method = self::COMMANDS[$command] ?? null;
            if ($method !== null) {
                $reply = $this->{$method}($args, $chatId, $actor, $text);
                $this->deliverCommandReply($command, $reply, $chatId);

                return 'command:' . ltrim($command, '/');
            }
        }

        // Interactive shipment wizard owns free text (and /skip) while its state
        // is alive; registered commands such as /cancel or /status still work.
        if ($this->handleWizardInput($message, $chatId, $actor, $text)) {
            return 'message:shipment_wizard';
        }

        $parsed = $this->parseCommand($text);
        if ($parsed === null) {
            // A bare tracking number behaves like /track <number>.
            if ($this->looksLikeTrackingNumber($text)) {
                $reply = $this->cmdTrack($text, $chatId, $actor, $text);
                $this->deliverCommandReply('/track', $reply, $chatId);

                return 'message:tracking_number';
            }
            if (str_starts_with($text, '/')) {
                // Malformed slash text ("/", "/shipment!") gets a friendly hint too.
                $this->telegram->send($this->unknownCommandText($text), $chatId);

                return 'message:unknown_command';
            }

            return 'ignored:not_a_command';
        }
        [$command, $args] = $parsed;

        $method = self::COMMANDS[$command] ?? null;
        if ($method === null) {
            $this->telegram->send($this->unknownCommandText($command), $chatId);

            return 'message:unknown_command';
        }

        $reply = $this->{$method}($args, $chatId, $actor, $text);
        $this->deliverCommandReply($command, $reply, $chatId);

        return 'command:' . ltrim($command, '/');
    }

    /**
     * Send a command's string reply; menu commands also (re)attach the
     * persistent reply keyboard. Commands that already sent their own message
     * return null and are skipped here.
     */
    private function deliverCommandReply(string $command, ?string $reply, string $chatId): void
    {
        if (!is_string($reply) || trim($reply) === '') {
            return;
        }
        if (in_array($command, self::MENU_COMMANDS, true)) {
            $this->telegram->sendWithReplyKeyboard($reply, $this->menuRows(), $chatId);

            return;
        }
        $this->telegram->send($reply, $chatId);
    }

    private function handleCallback(array $callback): string
    {
        $data = trim((string) ($callback['data'] ?? ''));
        $chatId = $this->chatId($callback['message']['chat'] ?? []);
        $messageId = (int) ($callback['message']['message_id'] ?? 0);
        $callbackId = (string) ($callback['id'] ?? '');
        $actor = $this->actorName($callback['from'] ?? []);

        if ($chatId === '') {
            return 'ignored:no_chat';
        }
        if (!$this->telegram->isAllowed($chatId)) {
            $this->telegram->answerCallback($callbackId, 'Not authorized.');
            Log::warning('telegram webhook ignored callback from unauthorized chat', ['update_type' => 'callback_query']);

            return 'ignored:unauthorized_chat';
        }
        if ($data === '') {
            $this->telegram->answerCallback($callbackId, 'Unknown action.');

            return 'callback:empty';
        }

        $parts = explode(':', $data, 4);
        $prefix = mb_strtolower($parts[0]);
        $method = self::CALLBACKS[$prefix] ?? null;
        if ($method === null) {
            $this->telegram->answerCallback($callbackId, 'Unknown action.');

            return 'callback:unknown';
        }

        $this->{$method}($parts, $chatId, $messageId, $callbackId, $actor);

        return 'callback:' . $prefix;
    }

    // ------------------------------------------------------------------
    // Callback handlers
    // ------------------------------------------------------------------

    private function cbPending(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $verb = mb_strtolower((string) ($parts[1] ?? ''));
        $this->runPendingCallback($verb === 'reject' ? 'reject' : 'approve', (int) ($parts[2] ?? 0), $chatId, $messageId, $callbackId, $actor);
    }

    private function cbPendingLegacyApprove(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $this->runPendingCallback('approve', (int) ($parts[1] ?? 0), $chatId, $messageId, $callbackId, $actor);
    }

    private function cbPendingLegacyReject(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $this->runPendingCallback('reject', (int) ($parts[1] ?? 0), $chatId, $messageId, $callbackId, $actor);
    }

    private function runPendingCallback(string $verb, int $pendingId, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $pending = $pendingId > 0 ? PendingAction::find($pendingId) : null;
        if (!$pending || !$pending->isPending()) {
            $this->telegram->answerCallback($callbackId, 'This approval is no longer pending.');

            return;
        }

        $result = $verb === 'reject'
            ? $this->approvals->reject($pending, $actor, 'Rejected from inline keyboard')
            : $this->approvals->execute($pending, $actor);

        $this->telegram->answerCallback($callbackId, Str::limit($result['message'], 190));

        $status = $verb === 'reject' ? 'rejected' : ($result['ok'] ? 'approved' : 'not executed');
        $this->telegram->editMessage(
            $chatId,
            $messageId,
            "Approval #{$pending->id} {$status} by {$actor}.\n" . Str::limit($result['message'], 1200)
        );
    }

    private function cbClaim(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $decision = str_starts_with(mb_strtolower((string) ($parts[1] ?? '')), 'rej') ? 'rejected' : 'approved';
        $claimId = (int) ($parts[2] ?? 0);
        $result = $this->approvals->decideClaim($claimId, $decision, $actor);

        $this->telegram->answerCallback($callbackId, Str::limit($result['message'], 190));
        $this->telegram->editMessage(
            $chatId,
            $messageId,
            "Claim CL-{$claimId} {$decision} by {$actor}.\n" . Str::limit($result['message'], 1200)
        );
    }

    private function cbPayout(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $decision = str_starts_with(mb_strtolower((string) ($parts[1] ?? '')), 'rej') ? 'rejected' : 'approved';
        $payoutId = (int) ($parts[2] ?? 0);
        $result = $this->approvals->decidePayout($payoutId, $decision, $actor);

        $this->telegram->answerCallback($callbackId, Str::limit($result['message'], 190));
        $this->telegram->editMessage(
            $chatId,
            $messageId,
            "Staff payout #{$payoutId} {$decision} by {$actor}.\n" . Str::limit($result['message'], 1200)
        );
    }

    // ------------------------------------------------------------------
    // Callbacks: shipments, delivery changes, ops menu, next-step buttons
    // ------------------------------------------------------------------

    private function cbShipmentView(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $shipment = $this->findShipment((int) ($parts[1] ?? 0));
        if (!$shipment) {
            $this->telegram->answerCallback($callbackId, 'That shipment is no longer available.', true);

            return;
        }
        $this->telegram->answerCallback($callbackId, 'Shipment ' . $shipment->tracking_number);
        $this->sendShipmentSummary($shipment, $chatId, null, $messageId);
    }

    private function cbShipmentRefresh(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $shipment = $this->findShipment((int) ($parts[1] ?? 0));
        if (!$shipment) {
            $this->telegram->answerCallback($callbackId, 'That shipment is no longer available.', true);

            return;
        }
        $this->telegram->answerCallback($callbackId, 'Refreshed.');
        $this->sendShipmentSummary($shipment, $chatId, null, $messageId);
    }

    /** shipset:<id> — replace the card with a status picker. */
    private function cbShipmentSet(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $shipment = $this->findShipment((int) ($parts[1] ?? 0));
        if (!$shipment) {
            $this->telegram->answerCallback($callbackId, 'That shipment is no longer available.', true);

            return;
        }
        $this->telegram->answerCallback($callbackId, 'Pick the new status below.');
        $this->sendShipmentStatusPicker($shipment, $chatId, $messageId);
    }

    /** shipstat:<id>:<status> — validate, update, event, audit, then edit the card. */
    private function cbShipmentStatus(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $shipment = $this->findShipment((int) ($parts[1] ?? 0));
        if (!$shipment) {
            $this->telegram->answerCallback($callbackId, 'That shipment is no longer available.', true);

            return;
        }
        $requested = (string) ($parts[2] ?? '');
        $statusKey = $this->resolveStatusKey($requested);
        if ($statusKey === null) {
            $this->telegram->answerCallback($callbackId, $this->invalidStatusText($requested), true);

            return;
        }

        $change = $this->updateShipmentStatus($shipment, $statusKey, $actor, $chatId);
        $this->telegram->answerCallback($callbackId, '✅ Status updated to ' . $change['to_label'] . '.');

        $header = '✅ Status updated to ' . $change['to_label'] . ' via Telegram'
            . ($change['from'] === $change['to'] ? ' (no change).' : " from {$change['from_label']} by {$actor}.");
        $this->sendShipmentSummary($shipment->refresh(), $chatId, $header, $messageId);
    }

    /** shipnote:<id> — prompt for a customer-visible tracking note (reply-based). */
    private function cbShipmentNote(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $shipment = $this->findShipment((int) ($parts[1] ?? 0));
        if (!$shipment) {
            $this->telegram->answerCallback($callbackId, 'That shipment is no longer available.', true);

            return;
        }
        $this->telegram->answerCallback($callbackId, 'Reply with the note.');
        $this->promptShipmentInput($shipment, 'note', $chatId, $actor);
    }

    /** shipphoto:<id> — prompt for a tracking photo (send the photo next). */
    private function cbShipmentPhoto(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $shipment = $this->findShipment((int) ($parts[1] ?? 0));
        if (!$shipment) {
            $this->telegram->answerCallback($callbackId, 'That shipment is no longer available.', true);

            return;
        }
        $this->telegram->answerCallback($callbackId, 'Send the photo now.');
        $this->promptShipmentInput($shipment, 'photo', $chatId, $actor);
    }

    /** shippod:<id> — prompt for a proof-of-delivery photo (marks delivered). */
    private function cbShipmentPod(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $shipment = $this->findShipment((int) ($parts[1] ?? 0));
        if (!$shipment) {
            $this->telegram->answerCallback($callbackId, 'That shipment is no longer available.', true);

            return;
        }
        $this->telegram->answerCallback($callbackId, 'Send the POD photo now.');
        $this->promptShipmentInput($shipment, 'podphoto', $chatId, $actor);
    }

    /** deliv:approve:<id> / deliv:decline:<id> — guarded delivery-change decisions. */
    private function cbDelivery(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $verb = str_starts_with(mb_strtolower((string) ($parts[1] ?? '')), 'decl') ? 'decline' : 'approve';
        $id = (int) ($parts[2] ?? 0);

        if (!$this->deliveryModelAvailable() || !$this->deliveryServiceAvailable($verb === 'decline' ? 'decline' : 'apply')) {
            $this->telegram->answerCallback($callbackId, 'Delivery change requests are not available yet.', true);

            return;
        }
        $modelClass = self::DELIVERY_MODEL;
        try {
            $request = $id > 0 ? $modelClass::find($id) : null;
        } catch (Throwable $e) {
            Log::warning('telegram delivery lookup failed', ['id' => $id, 'error' => $this->telegram->redact($e->getMessage())]);
            $this->telegram->answerCallback($callbackId, 'Delivery change requests are not available yet.', true);

            return;
        }
        if (!$request) {
            $this->telegram->answerCallback($callbackId, "Delivery change request #{$id} was not found.", true);

            return;
        }
        if ((string) $request->status !== 'pending') {
            $this->telegram->answerCallback($callbackId, "Delivery change #{$id} is already {$request->status}.", true);
            $text = "⚠️ Delivery change #{$id} is already {$request->status}.\nNothing was changed. Refresh the list to see the latest state.";
            $buttons = [[
                ['text' => '🔄 Refresh delivery list', 'callback_data' => 'run:delivery'],
                ['text' => '🛠 Ops', 'callback_data' => 'run:ops'],
            ]];
            if ($messageId > 0) {
                $this->telegram->editMessage($chatId, $messageId, $text, ['inline_keyboard' => $buttons]);
            } else {
                $this->telegram->sendWithButtons($text, $buttons, $chatId);
            }

            return;
        }

        $method = $verb === 'decline' ? 'decline' : 'apply';
        try {
            $service = app(self::DELIVERY_SERVICE);
            $result = $service->{$method}($request, $actor);
        } catch (Throwable $e) {
            Log::warning('telegram delivery change failed', ['id' => $id, 'verb' => $verb, 'error' => $this->telegram->redact($e->getMessage())]);
            $this->telegram->answerCallback($callbackId, 'Could not update that delivery change.', true);
            $this->editDeliveryResult($chatId, $messageId, $id, $verb, false, 'The change could not be saved. Check the application log or Admin → Delivery changes.');

            return;
        }

        $request->refresh();
        [$ok, $message] = $this->deliveryResult($result, $request, $verb, $id, $actor);
        $this->telegram->answerCallback($callbackId, Str::limit($message, 190));
        $this->editDeliveryResult($chatId, $messageId, $id, $verb, $ok, $message);
    }

    /**
     * ops:<action> — buttons on the /ops menu run the matching command.
     */
    private function cbOps(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $action = mb_strtolower((string) ($parts[1] ?? ''));
        $map = [
            'status' => ['/status', 'Opening status…'],
            'health' => ['/health', 'Running health checks…'],
            'stats' => ['/stats', 'Opening stats…'],
            'backup' => ['/backup', 'Creating an encrypted backup…'],
            'setup' => ['/setup', 'Opening setup steps…'],
            'delivery' => ['/delivery', 'Opening delivery changes…'],
            'menu' => ['/ops', 'Opening the ops menu…'],
        ];
        $entry = $map[$action] ?? null;
        $method = $entry !== null ? (self::COMMANDS[$entry[0]] ?? null) : null;
        if ($entry === null || $method === null) {
            $this->telegram->answerCallback($callbackId, 'Unknown action.');

            return;
        }

        $this->telegram->answerCallback($callbackId, $entry[1]);
        $reply = $this->{$method}('', $chatId, $actor, $entry[0]);
        // Commands that return text are sent here; list commands send their own message.
        $this->deliverCommandReply($entry[0], $reply, $chatId);
    }

    /**
     * run:<command> — "Refresh" / next-step buttons re-run a read-only command.
     */
    private function cbRun(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $name = mb_strtolower((string) preg_replace('/[^A-Za-z0-9_]/', '', (string) ($parts[1] ?? '')));
        $command = '/' . $name;
        $method = self::COMMANDS[$command] ?? null;
        if ($method === null) {
            $this->telegram->answerCallback($callbackId, 'Unknown action.');

            return;
        }
        $this->telegram->answerCallback($callbackId, 'Refreshing…');
        $reply = $this->{$method}('', $chatId, $actor, $command);
        $this->deliverCommandReply($command, $reply, $chatId);
    }

    /** userview:<id> — compact user card from the /users list. */
    private function cbUserView(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $user = User::find((int) ($parts[1] ?? 0));
        if (!$user) {
            $this->telegram->answerCallback($callbackId, 'That user no longer exists.', true);

            return;
        }
        $this->telegram->answerCallback($callbackId, $user->email);
        $buttons = [[
            ['text' => '🔄 Refresh', 'callback_data' => 'userview:' . $user->id],
            ['text' => '🛠 Ops', 'callback_data' => 'run:ops'],
        ]];
        $this->telegram->editMessage($chatId, $messageId, $this->userSummary($user), ['inline_keyboard' => $buttons]);
    }

    /** locview:<id> — compact location card from the /locations list. */
    private function cbLocView(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $location = Location::find((int) ($parts[1] ?? 0));
        if (!$location) {
            $this->telegram->answerCallback($callbackId, 'That location no longer exists.', true);

            return;
        }
        $this->telegram->answerCallback($callbackId, $location->code . ' — ' . $location->name);
        $buttons = [[
            ['text' => '🔄 Refresh', 'callback_data' => 'locview:' . $location->id],
            ['text' => '📍 All locations', 'callback_data' => 'run:locations'],
            ['text' => '🛠 Ops', 'callback_data' => 'run:ops'],
        ]];
        $this->telegram->editMessage($chatId, $messageId, $this->locationSummary($location), ['inline_keyboard' => $buttons]);
    }

    // ------------------------------------------------------------------
    // Shipment status updates (callbacks, plain text and reply-reply)
    // ------------------------------------------------------------------

    private function findShipment(int $id): ?Shipment
    {
        return $id > 0 ? Shipment::find($id) : null;
    }

    /** @return array{keyboard:array<int,array<int,array{text:string}>>,resize_keyboard:bool,is_persistent:bool} */
    private function menuRows(): array
    {
        $rows = [];
        $row = [];
        foreach (array_keys(self::MENU_ACTIONS) as $label) {
            $row[] = $label;
            if (count($row) === 3) {
                $rows[] = $row;
                $row = [];
            }
        }
        if ($row !== []) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * "Next step" inline row attached to list commands: refresh + ops menu.
     *
     * @return array<int,array<int,array{text:string,callback_data:string}>>
     */
    private function nextStepButtons(string $refreshCommand): array
    {
        return [[
            ['text' => '🔄 Refresh', 'callback_data' => 'run:' . $refreshCommand],
            ['text' => '🛠 Ops', 'callback_data' => 'run:ops'],
        ]];
    }

    /** Normalise a menu label: strip emoji/punctuation, collapse spaces, lowercase. */
    private function normalizeMenuText(string $text): string
    {
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return mb_strtolower(trim($text));
    }

    /**
     * Match a reply-keyboard label to its command. Emoji, extra spaces and
     * letter case are ignored, so "📦 Shipments", "shipments" and "SHIPMENTS"
     * all run /shipments.
     *
     * @return array{0:string,1:string}|null
     */
    private function menuCommandFor(string $text): ?array
    {
        $normalized = $this->normalizeMenuText($text);
        if ($normalized === '' || str_starts_with(trim($text), '/')) {
            return null;
        }
        foreach (self::MENU_ACTIONS as $label => $command) {
            if ($this->normalizeMenuText($label) === $normalized) {
                return [$command, ''];
            }
        }

        return match ($normalized) {
            'menu' => ['/menu', ''],
            'start' => ['/start', ''],
            'pending' => ['/pending', ''],
            'track' => ['/track', ''],
            'delivery' => ['/delivery', ''],
            'status' => ['/status', ''],
            default => null,
        };
    }

    /** A bare tracking number: 8–30 letters/numbers, not a reserved menu/status word. */
    private function looksLikeTrackingNumber(string $text): bool
    {
        $text = trim($text);
        if ($text === '' || str_starts_with($text, '/')) {
            return false;
        }
        if (!preg_match('/^[A-Za-z0-9]{8,30}$/', $text)) {
            return false;
        }
        $normalized = $this->normalizeMenuText($text);
        foreach (array_keys(self::MENU_ACTIONS) as $label) {
            if ($this->normalizeMenuText($label) === $normalized) {
                return false;
            }
        }

        return $this->resolveStatusKey($text) === null;
    }

    /** Resolve a status key or friendly label ("in transit", "Delivered", "out_for_delivery"). */
    private function resolveStatusKey(string $input): ?string
    {
        $normalized = mb_strtolower(trim($input));
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;
        if ($normalized === '') {
            return null;
        }
        if (isset(Shipment::STATUSES[$normalized])) {
            return $normalized;
        }

        $aliases = [];
        foreach (Shipment::STATUSES as $key => $label) {
            $aliases[$key] = $key;
            $aliases[str_replace('_', ' ', $key)] = $key;
            $aliases[mb_strtolower($label)] = $key;
        }
        $aliases += [
            'canceled' => 'cancelled',
            'cancel' => 'cancelled',
            'pickup' => 'picked_up',
            'pick up' => 'picked_up',
            'pickedup' => 'picked_up',
            'delivery exception' => 'exception',
            'return' => 'returned',
            'return to shipper' => 'returned',
            'hold' => 'on_hold',
            'label' => 'label_created',
            'transit' => 'in_transit',
        ];

        $probe = trim(str_replace(['_', '-'], ' ', $normalized));
        $probe = preg_replace('/\s+/u', ' ', $probe) ?? $probe;
        foreach ($aliases as $alias => $key) {
            $candidate = trim(str_replace(['_', '-'], ' ', mb_strtolower((string) $alias)));
            $candidate = preg_replace('/\s+/u', ' ', $candidate) ?? $candidate;
            if ($candidate === $probe) {
                return $key;
            }
        }

        return null;
    }

    private function invalidStatusText(string $requested): string
    {
        $want = trim($requested) !== '' ? ' "' . Str::limit(trim($requested), 40) . '"' : '';
        $valid = implode(', ', array_keys(Shipment::STATUSES));

        return "I don't know the status{$want}. Use one of: {$valid}.";
    }

    private function findShipmentByTracking(string $tracking): ?Shipment
    {
        $tracking = trim($tracking);
        if ($tracking === '') {
            return null;
        }

        return Shipment::where('tracking_number', $tracking)->first()
            ?? Shipment::where('tracking_number', mb_strtoupper($tracking))->first();
    }

    /**
     * Apply a status change from chat: status + delivered_at/picked_up_at,
     * a TrackingEvent, an audit entry and (when present) the lifecycle
     * notification hook. Returns labels for the confirmation message.
     *
     * @return array{from:string,to:string,from_label:string,to_label:string}
     */
    private function updateShipmentStatus(Shipment $shipment, string $newStatus, string $actor, string $chatId): array
    {
        $oldStatus = (string) $shipment->status;
        $oldLabel = $shipment->statusLabel();
        $newLabel = Shipment::STATUSES[$newStatus] ?? ucfirst(str_replace('_', ' ', $newStatus));
        $now = now();

        $updates = ['status' => $newStatus];
        if ($newStatus === 'delivered') {
            $updates['delivered_at'] = $shipment->delivered_at ?? $now;
        } elseif ($oldStatus === 'delivered') {
            // A correction away from delivered clears the delivery timestamp.
            $updates['delivered_at'] = null;
        }
        if ($newStatus === 'picked_up') {
            $updates['picked_up_at'] = $shipment->picked_up_at ?? $now;
        }
        $shipment->forceFill($updates)->save();

        $party = in_array($newStatus, ['delivered', 'out_for_delivery'], true) ? 'recipient' : 'sender';
        $phrase = "Status updated to {$newLabel} via Telegram";
        try {
            TrackingEvent::create([
                'shipment_id' => $shipment->id,
                'tracking_number' => $shipment->tracking_number,
                'type' => $newStatus,
                'city' => $shipment->{$party . '_city'} ?? null,
                'state' => $shipment->{$party . '_state'} ?? null,
                'country' => $shipment->{$party . '_country'} ?? null,
                'remark_visible' => $phrase,
                'remark_internal' => "{$phrase} by {$actor} ({$oldLabel} → {$newLabel}).",
                'event_at' => $now,
            ]);
        } catch (Throwable $e) {
            Log::warning('telegram status event failed', [
                'shipment_id' => $shipment->id,
                'error' => $this->telegram->redact($e->getMessage()),
            ]);
        }

        AuditLog::record('shipment.status_telegram', $shipment, [
            'tracking_number' => $shipment->tracking_number,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'from' => $oldStatus,
            'to' => $newStatus,
            'by' => $actor,
            'chat_id' => $chatId,
        ]);

        // Lifecycle notifications live in a separate feature; call them when
        // deployed, never let them break the chat update.
        $notifierClass = self::TRACKING_NOTIFIER;
        if (class_exists($notifierClass)) {
            try {
                $notifier = app($notifierClass);
                if (method_exists($notifier, 'shipmentStatusChanged')) {
                    $notifier->shipmentStatusChanged($shipment->refresh(), $oldStatus);
                }
            } catch (Throwable $e) {
                Log::warning('telegram tracking notification failed', [
                    'shipment_id' => $shipment->id,
                    'error' => $this->telegram->redact($e->getMessage()),
                ]);
            }
        }

        return [
            'from' => $oldStatus,
            'to' => $newStatus,
            'from_label' => $oldLabel,
            'to_label' => $newLabel,
        ];
    }

    /** Shipment detail block shared by /shipment, /shipments, callbacks and replies. */
    private function shipmentSummary(Shipment $shipment): string
    {
        $shipment->loadMissing(['service']);

        return "{$shipment->tracking_number} — {$shipment->statusLabel()}\n"
            . 'Service: ' . ($shipment->service?->name ?? '—') . "\n"
            . "Route: {$shipment->sender_city}, {$shipment->sender_state} → {$shipment->recipient_city}, {$shipment->recipient_state}\n"
            . "Recipient: {$shipment->recipient_name}\n"
            . 'COD: $' . number_format((float) $shipment->cod_amount, 2)
            . ($shipment->status === 'on_hold' ? "\nHold reason: " . ($shipment->hold_reason ?? '—') : '');
    }

    /** @return array<int,array<int,array{text:string,callback_data:string}>> */
    private function shipmentActionButtons(Shipment $shipment): array
    {
        return [
            [
                ['text' => '✏️ Change status', 'callback_data' => 'shipset:' . $shipment->id],
                ['text' => '🔄 Refresh', 'callback_data' => 'shipref:' . $shipment->id],
            ],
            [
                ['text' => '📝 Add note', 'callback_data' => 'shipnote:' . $shipment->id],
                ['text' => '📷 Photo', 'callback_data' => 'shipphoto:' . $shipment->id],
                ['text' => '📦 POD photo', 'callback_data' => 'shippod:' . $shipment->id],
            ],
        ];
    }

    /** @return array<int,array<int,array{text:string,callback_data:string}>> */
    private function shipmentStatusButtons(Shipment $shipment): array
    {
        $rows = [];
        $row = [];
        foreach (Shipment::STATUSES as $key => $label) {
            $row[] = [
                'text' => ($key === $shipment->status ? '✅ ' : '') . $label,
                'callback_data' => 'shipstat:' . $shipment->id . ':' . $key,
            ];
            if (count($row) === 2) {
                $rows[] = $row;
                $row = [];
            }
        }
        if ($row !== []) {
            $rows[] = $row;
        }
        $rows[] = [
            ['text' => '« Back to shipment', 'callback_data' => 'shipview:' . $shipment->id],
            ['text' => '🔄 Refresh', 'callback_data' => 'shipref:' . $shipment->id],
        ];

        return $rows;
    }

    /** Send or edit a shipment card (summary + ✏️ Change status / 🔄 Refresh). */
    private function sendShipmentSummary(Shipment $shipment, string $chatId, ?string $header = null, ?int $editMessageId = null): void
    {
        $text = ($header !== null && trim($header) !== '' ? trim($header) . "\n\n" : '') . $this->shipmentSummary($shipment);
        if ($editMessageId !== null && $editMessageId > 0) {
            $this->telegram->editMessage($chatId, $editMessageId, $text, ['inline_keyboard' => $this->shipmentActionButtons($shipment)]);
            $this->rememberShipmentMessage($chatId, $editMessageId, $shipment->id);

            return;
        }
        $messageId = $this->telegram->sendWithButtons($text, $this->shipmentActionButtons($shipment), $chatId);
        $this->rememberShipmentMessage($chatId, $messageId, $shipment->id);
    }

    /** Send or edit a status picker (one button per Shipment::STATUSES key). */
    private function sendShipmentStatusPicker(Shipment $shipment, string $chatId, ?int $editMessageId = null): void
    {
        $text = "✏️ Change status — {$shipment->tracking_number}\n"
            . "Current: {$shipment->statusLabel()}\n"
            . 'Tap the new status below. Every change is logged and added to the tracking history.';
        if ($editMessageId !== null && $editMessageId > 0) {
            $this->telegram->editMessage($chatId, $editMessageId, $text, ['inline_keyboard' => $this->shipmentStatusButtons($shipment)]);
            $this->rememberShipmentMessage($chatId, $editMessageId, $shipment->id);

            return;
        }
        $messageId = $this->telegram->sendWithButtons($text, $this->shipmentStatusButtons($shipment), $chatId);
        $this->rememberShipmentMessage($chatId, $messageId, $shipment->id);
    }

    // ------------------------------------------------------------------
    // Interactive shipment note / photo / POD prompts (reply-based)
    //
    // Tapping 📝 Add note / 📷 Photo / 📦 POD photo on a shipment card (or
    // /note, /photo, /podphoto, or replying "note"/"photo"/"pod" to a card)
    // stores a short-lived prompt state keyed by chat+actor. The user's
    // NEXT message — ideally sent as a reply to the prompt — is captured:
    // text completes a note, a photo message completes photo/POD. /cancel
    // (or running any slash command) abandons the prompt.
    // ------------------------------------------------------------------

    private const PROMPT_TTL_MINUTES = 15;

    private function shipmentPromptKey(string $chatId, string $actor): string
    {
        return 'telegram_shipment_prompt:' . $chatId . ':' . md5($actor);
    }

    private function shipmentPromptState(string $chatId, string $actor): ?array
    {
        try {
            $state = Cache::get($this->shipmentPromptKey($chatId, $actor));
        } catch (Throwable) {
            return null;
        }

        return is_array($state) && isset($state['kind'], $state['shipment_id']) ? $state : null;
    }

    private function forgetShipmentPrompt(string $chatId, string $actor): void
    {
        try {
            Cache::forget($this->shipmentPromptKey($chatId, $actor));
        } catch (Throwable) {
            // cache failures must never break the webhook.
        }
    }

    /** Ask for the next message and remember what it should become. */
    private function promptShipmentInput(Shipment $shipment, string $kind, string $chatId, string $actor): void
    {
        $tn = $shipment->tracking_number;
        $text = match ($kind) {
            'podphoto' => "📦 <b>Proof of delivery — {$tn}</b>\nSend the POD photo now (as a photo message; add a caption for the delivery note, e.g. \"Left at front door\").\nReplying to this prompt works too. Sending it marks the shipment <b>delivered</b> and publishes the photo on the tracking page.\nSend /cancel to stop.",
            'photo' => "📷 <b>Tracking photo — {$tn}</b>\nSend the photo now (as a photo message; add a caption for the note shown with it).\nReplying to this prompt works too. The photo appears on the public tracking page.\nSend /cancel to stop.",
            default => "📝 <b>Add a note — {$tn}</b>\nReply to this message with the note text (or just send it next). It is posted to the public tracking history as an Update.\nSend /cancel to stop.",
        };
        $messageId = $this->telegram->send($text, $chatId);
        try {
            Cache::put($this->shipmentPromptKey($chatId, $actor), [
                'kind' => $kind,
                'shipment_id' => (int) $shipment->id,
                'prompt_message_id' => $messageId ? (int) $messageId : 0,
            ], now()->addMinutes(self::PROMPT_TTL_MINUTES));
        } catch (Throwable $e) {
            Log::warning('telegram shipment prompt cache write failed', ['error' => $this->telegram->redact($e->getMessage())]);
        }
        // Replies to the prompt resolve back to this shipment like card replies.
        $this->rememberShipmentMessage($chatId, $messageId, (int) $shipment->id);
    }

    /** True when this message is a reply to the active prompt (or no reply at all). */
    private function isPromptReply(array $message, array $state): bool
    {
        $replyTo = $message['reply_to_message'] ?? null;
        if (!is_array($replyTo) || $replyTo === []) {
            return true; // next message in the chat completes the prompt
        }
        $replyId = (int) ($replyTo['message_id'] ?? 0);
        $promptId = (int) ($state['prompt_message_id'] ?? 0);

        return $replyId <= 0 || $promptId <= 0 || $replyId === $promptId;
    }

    /** Capture a text message for an active note prompt (or remind about photos). */
    private function handleShipmentPromptText(array $message, string $chatId, string $actor, string $text): bool
    {
        $state = $this->shipmentPromptState($chatId, $actor);
        if ($state === null || str_starts_with(trim($text), '/')) {
            return false;
        }
        if (!$this->isPromptReply($message, $state)) {
            return false;
        }

        $shipment = $this->findShipment((int) $state['shipment_id']);
        if (!$shipment) {
            $this->forgetShipmentPrompt($chatId, $actor);
            $this->telegram->send('That shipment is no longer available, so I dropped the prompt.', $chatId);

            return true;
        }

        if (($state['kind'] ?? 'note') !== 'note') {
            $this->telegram->send("I'm waiting for a <b>photo</b> for {$shipment->tracking_number} — please send it as a photo message (a caption works too), or /cancel to stop.", $chatId);

            return true;
        }

        $note = trim($text);
        if ($note === '') {
            return false;
        }
        $this->forgetShipmentPrompt($chatId, $actor);
        $this->applyShipmentNote($shipment, $note, $actor, $chatId);

        return true;
    }

    /** Capture a photo message for an active prompt, or as a reply to a shipment card. */
    private function handleShipmentPhotoMessage(array $message, string $chatId, string $actor, array $photo, string $caption): bool
    {
        $state = $this->shipmentPromptState($chatId, $actor);
        if ($state !== null && in_array($state['kind'] ?? '', ['photo', 'podphoto'], true) && $this->isPromptReply($message, $state)) {
            $shipment = $this->findShipment((int) $state['shipment_id']);
            $this->forgetShipmentPrompt($chatId, $actor);
            if (!$shipment) {
                $this->telegram->send('That shipment is no longer available, so the photo was not attached.', $chatId);

                return true;
            }
            $this->applyShipmentPhoto($shipment, (string) $state['kind'], $actor, $chatId, $photo, $caption);

            return true;
        }

        // Replying with a photo to a shipment card attaches a tracking photo.
        $shipment = $this->shipmentFromReply($message, $chatId);
        if ($shipment) {
            $this->applyShipmentPhoto($shipment, 'photo', $actor, $chatId, $photo, $caption);

            return true;
        }

        return false;
    }

    /** Post a customer-visible "Update" note (optionally with a photo) to tracking. */
    private function applyShipmentNote(Shipment $shipment, string $note, string $actor, string $chatId, ?string $photoPath = null): void
    {
        $note = Str::limit(trim($note), 1000, '');
        try {
            TrackingEvent::create([
                'shipment_id' => $shipment->id,
                'tracking_number' => $shipment->tracking_number,
                'type' => 'note',
                'city' => $shipment->recipient_city ?? null,
                'state' => $shipment->recipient_state ?? null,
                'country' => $shipment->recipient_country ?? null,
                'remark_visible' => $note,
                'remark_internal' => "Note via Telegram by {$actor}.",
                'photo_path' => $photoPath,
                'event_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('telegram shipment note failed', [
                'shipment_id' => $shipment->id,
                'error' => $this->telegram->redact($e->getMessage()),
            ]);
            $this->telegram->send("⚠️ Could not save the note for {$shipment->tracking_number}. Please try again.", $chatId);

            return;
        }

        AuditLog::record('shipment.telegram_note', $shipment, [
            'tracking_number' => $shipment->tracking_number,
            'by' => $actor,
            'chat_id' => $chatId,
            'has_photo' => $photoPath ? 'yes' : 'no',
        ]);

        $this->telegram->send("📝 Note posted to the tracking page for {$shipment->tracking_number}.", $chatId);
        $this->sendShipmentSummary($shipment->refresh(), $chatId, "📝 Note added — {$shipment->tracking_number}");
    }

    /** Attach a Telegram photo: a tracking photo, or a POD photo (marks delivered). */
    private function applyShipmentPhoto(Shipment $shipment, string $kind, string $actor, string $chatId, array $photo, string $caption): void
    {
        $download = $this->telegram->downloadPhoto($photo);
        if ($download === null) {
            $this->telegram->send("⚠️ I couldn't download that photo (too large or Telegram hiccup) — nothing was attached to {$shipment->tracking_number}. Please send a smaller JPG/PNG.", $chatId);

            return;
        }

        $contents = $download['contents'];
        $ext = $download['ext'];
        $eventPath = "tracking-events/{$shipment->id}/" . Str::random(32) . '.' . $ext;
        try {
            Storage::disk('local')->put($eventPath, $contents);
            app(\App\Services\ImageThumbnailService::class)->makeForPath($eventPath);
        } catch (Throwable $e) {
            Log::warning('telegram shipment photo store failed', [
                'shipment_id' => $shipment->id,
                'error' => $this->telegram->redact($e->getMessage()),
            ]);
            $this->telegram->send("⚠️ Could not save the photo for {$shipment->tracking_number}. Please try again.", $chatId);

            return;
        }

        if ($kind === 'podphoto') {
            // POD implies delivered: run the normal status change, then attach
            // the photo to the delivered scan and as the shipment POD photo.
            $this->updateShipmentStatus($shipment, 'delivered', $actor, $chatId);
            $deliveredEvent = TrackingEvent::where('shipment_id', $shipment->id)
                ->where('type', 'delivered')
                ->orderByDesc('event_at')->orderByDesc('id')->first();
            if ($deliveredEvent) {
                $deliveredEvent->update(['photo_path' => $eventPath]);
            }

            $podPath = "pods/{$shipment->id}/" . Str::random(32) . '.' . $ext;
            $oldPod = $shipment->pod_photo_path ?? null;
            try {
                Storage::disk('local')->put($podPath, $contents);
                app(\App\Services\ImageThumbnailService::class)->makeForPath($podPath);
                if (is_string($oldPod) && str_starts_with($oldPod, 'pods/') && !str_contains($oldPod, '..')) {
                    Storage::disk('local')->delete($oldPod);
                    Storage::disk('local')->delete(\App\Services\ImageThumbnailService::thumbPathFor($oldPod));
                }
            } catch (Throwable) {
                $podPath = $eventPath;
            }
            $shipment->forceFill([
                'pod_photo_path' => $podPath,
                'pod_at' => $shipment->pod_at ?? now(),
            ])->save();

            AuditLog::record('shipment.telegram_pod_photo', $shipment, [
                'tracking_number' => $shipment->tracking_number,
                'by' => $actor,
                'chat_id' => $chatId,
            ]);

            $this->telegram->send("📦 POD photo posted and {$shipment->tracking_number} marked <b>delivered</b> — the photo is on the tracking page.", $chatId);
            $this->sendShipmentSummary($shipment->refresh(), $chatId, "📦 POD photo added — {$shipment->tracking_number} is {$shipment->refresh()->statusLabel()}");

            return;
        }

        $this->applyShipmentNote($shipment, $caption !== '' ? $caption : 'Photo update', $actor, $chatId, $eventPath);
    }

    private function rememberShipmentMessage(string $chatId, ?int $messageId, int $shipmentId): void
    {
        if ($messageId === null || $messageId <= 0 || $shipmentId <= 0) {
            return;
        }
        try {
            Cache::put($this->shipmentMessageKey($chatId, $messageId), $shipmentId, now()->addDays(self::SHIPMENT_MESSAGE_TTL_DAYS));
        } catch (Throwable) {
            // Reply-reply is a convenience; status updates still work without it.
        }
    }

    private function shipmentMessageKey(string $chatId, int $messageId): string
    {
        return 'telegram_shipment_msg:' . $chatId . ':' . $messageId;
    }

    /**
     * Resolve the shipment a reply points at: first the remembered bot card,
     * then any tracking number written in the replied-to message.
     */
    private function shipmentFromReply(array $message, string $chatId): ?Shipment
    {
        $replyTo = $message['reply_to_message'] ?? null;
        if (!is_array($replyTo) || $replyTo === []) {
            return null;
        }
        $replyId = (int) ($replyTo['message_id'] ?? 0);
        if ($replyId > 0) {
            try {
                $cached = Cache::get($this->shipmentMessageKey($chatId, $replyId));
                if ($cached) {
                    $shipment = $this->findShipment((int) $cached);
                    if ($shipment) {
                        return $shipment;
                    }
                }
            } catch (Throwable) {
                // fall through to the tracking-number scan
            }
        }

        $repliedText = (string) ($replyTo['text'] ?? $replyTo['caption'] ?? '');
        if ($repliedText !== '' && preg_match_all('/\b[A-Za-z0-9]{8,30}\b/', $repliedText, $matches)) {
            $found = [];
            foreach (array_unique($matches[0]) as $token) {
                $shipment = $this->findShipmentByTracking($token);
                if ($shipment) {
                    $found[$shipment->id] = $shipment;
                }
            }
            // Only resolve when the quoted message names exactly one shipment;
            // a list with several tracking numbers is ambiguous, so ask for a tap.
            if (count($found) === 1) {
                return reset($found) ?: null;
            }
        }

        return null;
    }

    /**
     * Reply to a shipment card with a status ("delivered", "mark delivered",
     * "status on hold"), "status" to open the picker, or "refresh".
     */
    private function handleReplyToShipment(array $message, string $chatId, string $actor, string $text): bool
    {
        if (str_starts_with(trim($text), '/')) {
            return false;
        }
        $shipment = $this->shipmentFromReply($message, $chatId);
        if (!$shipment) {
            return false;
        }

        $lower = mb_strtolower(trim($text));
        $compact = trim(preg_replace('/\s+/u', ' ', $lower) ?? $lower);
        if (in_array($compact, ['status', 'change status', 'set status', 'status?'], true)) {
            $this->sendShipmentStatusPicker($shipment, $chatId);

            return true;
        }
        if (in_array($compact, ['refresh', 'details', 'show', 'summary'], true)) {
            $this->sendShipmentSummary($shipment, $chatId, "🔄 Refreshed — {$shipment->tracking_number}");

            return true;
        }

        // Reply-based note/photo prompts: "note", "photo", "pod", or
        // "note <text>" posted straight onto the shipment card.
        if (in_array($compact, ['note', 'add note', 'add a note'], true)) {
            $this->promptShipmentInput($shipment, 'note', $chatId, $actor);

            return true;
        }
        if (in_array($compact, ['photo', 'add photo', 'add a photo', 'picture'], true)) {
            $this->promptShipmentInput($shipment, 'photo', $chatId, $actor);

            return true;
        }
        if (in_array($compact, ['pod', 'pod photo', 'podphoto', 'proof of delivery'], true)) {
            $this->promptShipmentInput($shipment, 'podphoto', $chatId, $actor);

            return true;
        }
        if (preg_match('/^note\s*:\s*(.+)$/is', trim($text), $m) || preg_match('/^note\s+(.+)$/is', trim($text), $m)) {
            $this->applyShipmentNote($shipment, $m[1], $actor, $chatId);

            return true;
        }

        $candidate = $compact;
        $candidate = preg_replace('/^(?:status|mark|set status|change status|update status|set|mark as)\s+/u', '', $candidate) ?? $candidate;
        $candidate = preg_replace('/^(?:as|to)\s+/u', '', $candidate) ?? $candidate;
        $statusKey = $this->resolveStatusKey($candidate);
        if ($statusKey === null) {
            return false;
        }

        $this->replyWithShipmentStatus($shipment, $statusKey, $chatId, $actor, 'reply');

        return true;
    }

    /**
     * Accept plain-English status changes without a slash:
     *  - "status <tracking> <status>" / "mark <tracking> <status>" / "mark <tracking>"
     *  - "status <tracking>" (status picker)
     *  - "delivered <tracking>" / "in transit <tracking>"
     *  - "<tracking> delivered"
     */
    private function handleStatusText(string $text, string $chatId, string $actor): bool
    {
        $trimmed = trim($text);
        if ($trimmed === '' || str_starts_with($trimmed, '/')) {
            return false;
        }

        // 1. Explicit verb: status|mark|set status|change status|update status <tracking> [status]
        if (preg_match('/^(?:status|mark|set\s+status|change\s+status|update\s+status)\s+#?([A-Za-z0-9][A-Za-z0-9\-]{7,29})(?:\s+(.*))?$/is', $trimmed, $m)) {
            $tracking = $m[1];
            $statusText = trim((string) ($m[2] ?? ''));
            $shipment = $this->findShipmentByTracking($tracking);
            if (!$shipment) {
                $this->telegram->send("No shipment found for {$tracking}. Send /shipments to see recent shipments.", $chatId);

                return true;
            }
            if ($statusText === '') {
                $this->sendShipmentStatusPicker($shipment, $chatId);

                return true;
            }
            $statusText = preg_replace('/^(?:as|to|=>|->)\s*/i', '', $statusText) ?? $statusText;
            $statusKey = $this->resolveStatusKey($statusText);
            if ($statusKey === null) {
                $this->telegram->send($this->invalidStatusText($statusText) . "\nExample: status {$tracking} delivered", $chatId);

                return true;
            }
            $this->replyWithShipmentStatus($shipment, $statusKey, $chatId, $actor, 'command');

            return true;
        }

        // 2. Natural phrase first: "delivered 281397569145" / "in transit 281397569145".
        if (preg_match('/^(.*?)\s+([A-Za-z0-9]{8,30})$/s', $trimmed, $m)) {
            $prefix = trim($m[1]);
            $tracking = $m[2];
            $statusKey = $this->resolveStatusKey($prefix);
            if ($statusKey !== null && (preg_match('/\d/', $tracking) || $this->findShipmentByTracking($tracking) !== null)) {
                $shipment = $this->findShipmentByTracking($tracking);
                if (!$shipment) {
                    $this->telegram->send("No shipment found for {$tracking}. Send /shipments to see recent shipments.", $chatId);

                    return true;
                }
                $this->replyWithShipmentStatus($shipment, $statusKey, $chatId, $actor, 'command');

                return true;
            }
        }

        // 3. Tracking first: "281397569145 delivered" / "281397569145 in transit".
        if (preg_match('/^#?([A-Za-z0-9]{8,30})\s+(.*)$/s', $trimmed, $m)) {
            $tracking = $m[1];
            $statusKey = $this->resolveStatusKey($m[2]);
            if ($statusKey !== null && (preg_match('/\d/', $tracking) || $this->findShipmentByTracking($tracking) !== null)) {
                $shipment = $this->findShipmentByTracking($tracking);
                if (!$shipment) {
                    $this->telegram->send("No shipment found for {$tracking}. Send /shipments to see recent shipments.", $chatId);

                    return true;
                }
                $this->replyWithShipmentStatus($shipment, $statusKey, $chatId, $actor, 'command');

                return true;
            }
        }

        return false;
    }

    /** Update a shipment from a chat command/reply, send the summary + tip, remember the message. */
    private function replyWithShipmentStatus(Shipment $shipment, string $statusKey, string $chatId, string $actor, string $source): void
    {
        $change = $this->updateShipmentStatus($shipment, $statusKey, $actor, $chatId);
        $changed = $change['from'] === $change['to']
            ? "already {$change['to_label']} (no change)"
            : "{$change['from_label']} → {$change['to_label']}";
        $header = "✅ {$shipment->tracking_number}: {$changed} via Telegram.\n"
            . "Recorded by {$actor}; tracking history and audit log updated.\n\n"
            . $this->shipmentSummary($shipment->refresh())
            . "\n\nTip: tap ✏️ Change status on the card, or send status <tracking> <status> — e.g. status {$shipment->tracking_number} delivered.";
        $messageId = $this->telegram->sendWithButtons($header, $this->shipmentActionButtons($shipment), $chatId);
        $this->rememberShipmentMessage($chatId, $messageId, $shipment->id);
    }

    // ------------------------------------------------------------------
    // Delivery change requests (/delivery, /delivery <id>, deliv:* callbacks)
    // ------------------------------------------------------------------

    protected function deliveryModelAvailable(): bool
    {
        return class_exists(self::DELIVERY_MODEL);
    }

    protected function deliveryServiceAvailable(string $method = 'apply'): bool
    {
        if (!class_exists(self::DELIVERY_SERVICE)) {
            return false;
        }
        try {
            return method_exists(app(self::DELIVERY_SERVICE), $method);
        } catch (Throwable) {
            return false;
        }
    }

    private function deliveryUnavailableText(): string
    {
        return "🚚 Delivery change requests aren't available yet.\n"
            . 'You can still review and approve them in Admin → Delivery changes. Please try /delivery again after the next update.';
    }

    private function deliveryTypeLabel(object $request): string
    {
        if (method_exists($request, 'typeLabel')) {
            try {
                $label = trim((string) $request->typeLabel());
                if ($label !== '') {
                    return $label;
                }
            } catch (Throwable) {
                // fall back to the raw type below
            }
        }
        $type = trim(str_replace('_', ' ', (string) ($request->type ?? '')));

        return $type !== '' ? ucwords($type) : 'Change';
    }

    private function deliveryWhen(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('M j, Y g:i A');
        }
        $timestamp = strtotime((string) $value);

        return $timestamp ? date('M j, Y g:i A', $timestamp) : (string) $value;
    }

    private function deliveryRequestSummary(object $request): string
    {
        $status = (string) ($request->status ?? '—');
        if (method_exists($request, 'statusLabel')) {
            try {
                $status = (string) $request->statusLabel();
            } catch (Throwable) {
                // keep the raw status
            }
        }
        $lines = ['Delivery change #' . $request->id];
        $lines[] = 'Type: ' . $this->deliveryTypeLabel($request);
        $lines[] = 'Status: ' . $status;
        if (method_exists($request, 'summary')) {
            try {
                $summary = trim((string) $request->summary());
                if ($summary !== '') {
                    $lines[] = 'Summary: ' . Str::limit($summary, 300);
                }
            } catch (Throwable) {
                // summary text is optional
            }
        }
        $shipment = null;
        if (method_exists($request, 'shipment')) {
            try {
                $shipment = $request->shipment;
            } catch (Throwable) {
                $shipment = null;
            }
        }
        if ($shipment) {
            $lines[] = 'Shipment: ' . $shipment->tracking_number . ' — ' . $shipment->statusLabel();
        } elseif (!empty($request->shipment_id)) {
            $lines[] = 'Shipment #' . $request->shipment_id;
        }
        if (property_exists($request, 'requested_for') || isset($request->requested_for)) {
            $lines[] = 'Requested for: ' . $this->deliveryWhen($request->requested_for ?? null);
        }
        if (property_exists($request, 'fee') || isset($request->fee)) {
            $lines[] = 'Fee: $' . number_format((float) ($request->fee ?? 0), 2);
        }
        $note = trim((string) ($request->note ?? ''));
        if ($note !== '') {
            $lines[] = 'Note: ' . Str::limit($note, 500);
        }

        return implode("\n", $lines);
    }

    /**
     * Normalise whatever DeliveryChangeService returns/bumps into [ok, message].
     *
     * @return array{0:bool,1:string}
     */
    private function deliveryResult(mixed $result, object $request, string $verb, int $id, string $actor): array
    {
        $status = (string) ($request->status ?? '');
        // DeliveryChangeService::apply()/decline() return void and bump the
        // status: approved/cancelled for apply, declined for decline.
        $ok = $verb === 'decline'
            ? in_array($status, ['declined', 'cancelled'], true)
            : !in_array($status, ['pending', 'declined', 'cancelled', 'failed'], true);
        $message = $verb === 'decline'
            ? "Delivery change #{$id} declined by {$actor}."
            : "Delivery change #{$id} approved by {$actor}.";

        if (is_array($result)) {
            $ok = (bool) ($result['ok'] ?? $result['success'] ?? $ok);
            $message = trim((string) ($result['message'] ?? '')) ?: $message;
        } elseif (is_bool($result)) {
            $ok = $result;
        } elseif (is_string($result) && trim($result) !== '') {
            $message = trim($result);
        }

        return [$ok, $message];
    }

    private function editDeliveryResult(string $chatId, int $messageId, int $id, string $verb, bool $ok, string $message): void
    {
        $verbPast = $verb === 'decline' ? 'declined' : 'approved';
        $headline = $ok
            ? "Delivery change #{$id} {$verbPast}."
            : "Delivery change #{$id} not {$verbPast}.";
        $text = ($ok ? '✅ ' : '⚠️ ') . $headline . "\n" . $message;
        $buttons = [[
            ['text' => '🔄 Refresh delivery list', 'callback_data' => 'run:delivery'],
            ['text' => '🛠 Ops', 'callback_data' => 'run:ops'],
        ]];
        if ($messageId > 0) {
            $this->telegram->editMessage($chatId, $messageId, $text, ['inline_keyboard' => $buttons]);

            return;
        }
        $this->telegram->sendWithButtons($text, $buttons, $chatId);
    }

    // ------------------------------------------------------------------
    // Commands: control surface
    // ------------------------------------------------------------------

    private function cmdStart(string $args, string $chatId, string $actor, string $text): string
    {
        return $this->startText($actor);
    }

    private function cmdMenu(string $args, string $chatId, string $actor, string $text): string
    {
        return $this->menuText();
    }

    private function cmdHelp(string $args, string $chatId, string $actor, string $text): string
    {
        return $this->helpText();
    }

    private function cmdStatus(string $args, string $chatId, string $actor, string $text): string
    {
        $summary = $this->telegram->configurationSummary();
        $pending = PendingAction::where('status', 'pending')->count();
        $today = Shipment::whereDate('created_at', today())->count();
        $openTickets = SupportTicket::where('status', 'open')->count();
        $lastUpdate = DB::table('telegram_updates')->whereNotNull('processed_at')->orderByDesc('update_id')->value('processed_at');

        $bot = $summary['enabled']
            ? ($summary['chats'] > 0 ? 'live' : 'enabled (no chat configured)')
            : 'disabled';

        return implode("\n", [
            '📊 FedEx ops status',
            'Bot: ' . $bot,
            'Token: ' . ($summary['token_set'] ? 'set' : 'missing') . ' · Chats: ' . $summary['chats'],
            'Webhook secret: ' . ($summary['secret_set'] ? 'set' : 'MISSING — the webhook will reject updates'),
            'Activity notifications: ' . ($summary['activity_on'] ? 'on' : 'off'),
            'Pending approvals: ' . $pending,
            "Today's shipments: {$today} · Open tickets: {$openTickets}",
            'Last processed update: ' . ($lastUpdate ?: 'none'),
            '',
            self::HELP_TIP,
        ]);
    }

    private function cmdHealth(string $args, string $chatId, string $actor, string $text): string
    {
        $checks = [];
        try {
            DB::select('select 1');
            $checks[] = '✅ Database: reachable';
        } catch (Throwable) {
            $checks[] = '❌ Database: unreachable';
        }
        try {
            Cache::put('telegram_health_probe', 'ok', 60);
            $checks[] = Cache::get('telegram_health_probe') === 'ok' ? '✅ Cache: read/write' : '❌ Cache: read/write failed';
        } catch (Throwable) {
            $checks[] = '❌ Cache: read/write failed';
        }
        $checks[] = is_writable(storage_path()) ? '✅ Storage: writable' : '❌ Storage: not writable';
        $checks[] = Schema::hasTable('telegram_updates') ? '✅ Schema: telegram_updates present' : '❌ Schema: migration missing (telegram_updates)';
        $checks[] = Schema::hasColumn('pending_actions', 'executed_at') ? '✅ Schema: pending_actions execution columns present' : '❌ Schema: pending_actions execution columns missing';

        $summary = $this->telegram->configurationSummary();
        $checks[] = $summary['secret_set'] ? '✅ Webhook secret: configured' : '❌ Webhook secret: missing (webhook rejects all updates)';
        $checks[] = $summary['token_set'] ? '✅ Bot token: configured' : '⚠️ Bot token: missing (outbound sends are inert)';
        $checks[] = $summary['chats'] > 0 ? '✅ Operations chat: configured' : '⚠️ Operations chat: missing';

        return "🩺 FedEx health\n" . implode("\n", $checks) . "\nPending approvals: " . PendingAction::where('status', 'pending')->count();
    }

    private function cmdPending(string $args, string $chatId, string $actor, string $text): ?string
    {
        $rows = PendingAction::where('status', 'pending')->orderBy('id')->take(15)->get();
        if ($rows->isEmpty()) {
            return "No pending approvals right now. 🎉\nWhen one arrives, tap ✅ Approve or ❌ Reject on its card, or reply 'approve <id>'.";
        }

        $lines = ['Pending approvals:'];
        foreach ($rows as $pending) {
            $lines[] = "#{$pending->id} — {$this->pendingActionLabel($pending)}"
                . ($pending->subject_type ? ' · ' . $this->friendlySubject($pending) : '')
                . ($pending->isExpired() ? ' (expired)' : '');
        }
        $lines[] = '';
        $lines[] = self::PENDING_TIP;
        $this->telegram->sendWithButtons(implode("\n", $lines), $this->nextStepButtons('pending'), $chatId);

        foreach ($rows->take(self::MAX_APPROVAL_CARDS) as $pending) {
            $messageId = $this->telegram->sendWithButtons($this->pendingCardText($pending), [[
                ['text' => '✅ Approve', 'callback_data' => 'pa:approve:' . $pending->id],
                ['text' => '❌ Reject', 'callback_data' => 'pa:reject:' . $pending->id],
            ]], $chatId);
            if ($messageId) {
                $pending->forceFill(['telegram_message_id' => $messageId])->save();
            }
        }

        return null;
    }

    private function cmdApprove(string $args, string $chatId, string $actor, string $text): string
    {
        [$arg] = $this->splitArgs($args);
        $pendingId = (int) ltrim($arg, '#');
        if ($pendingId <= 0) {
            return $this->usage('/approve');
        }
        $pending = PendingAction::find($pendingId);
        if (!$pending) {
            return "I couldn't find approval #{$pendingId}. Send /pending to see what is waiting.";
        }

        $result = $this->approvals->execute($pending, $actor);
        $this->updateApprovalCard($pending, $chatId, $actor, $result);

        return ($result['ok'] ? '✅ ' : '⚠️ ') . $result['message'];
    }

    private function cmdReject(string $args, string $chatId, string $actor, string $text): string
    {
        [$arg, $reason] = $this->splitArgs($args);
        $pendingId = (int) ltrim($arg, '#');
        if ($pendingId <= 0) {
            return $this->usage('/reject');
        }
        $pending = PendingAction::find($pendingId);
        if (!$pending) {
            return "I couldn't find approval #{$pendingId}. Send /pending to see what is waiting.";
        }

        $result = $this->approvals->reject($pending, $actor, $reason !== '' ? $reason : 'Rejected via /reject');
        $this->updateApprovalCard($pending, $chatId, $actor, $result);

        return ($result['ok'] ? '✅ ' : '⚠️ ') . $result['message'];
    }

    private function cmdBroadcast(string $args, string $chatId, string $actor, string $text): string
    {
        $message = trim($args);
        if ($message === '') {
            return $this->usage('/broadcast');
        }
        $limit = max(1, (int) (Setting::getValue('telegram_max_broadcast_chats', (string) self::DEFAULT_BROADCAST_LIMIT) ?: self::DEFAULT_BROADCAST_LIMIT));
        $targets = array_slice($this->telegram->chats(), 0, $limit);
        if ($targets === []) {
            return 'No operations chats are configured.';
        }

        $sent = 0;
        foreach ($targets as $target) {
            if ($this->telegram->send("📢 Broadcast from {$actor}:\n" . Str::limit($message, 3000), $target) !== null) {
                $sent++;
            }
        }

        AuditLog::record('telegram_broadcast', null, [
            'by' => $actor,
            'chats' => $sent,
            'chars' => mb_strlen($message),
        ]);

        return "Broadcast sent to {$sent}/" . count($targets) . ' chat(s).';
    }

    private function cmdTest(string $args, string $chatId, string $actor, string $text): string
    {
        $ok = app(ActivityNotifier::class)->sendTest($chatId);
        AuditLog::record('telegram_activity_test', null, ['ok' => $ok, 'by' => $actor]);

        return $ok
            ? '✅ Test activity notification sent.'
            : '⚠️ Test notification not sent — check that the bot, bot token and operations chat are set in Admin → Settings.';
    }

    /**
     * Encrypted backups only: a plaintext database dump is never posted into
     * chat. The decryption password stays on Admin → Backups.
     */
    private function cmdBackup(string $args, string $chatId, string $actor, string $text): string
    {
        if (!$this->encryptedBackupAvailable()) {
            return "🔐 Encrypted backups are not available yet.\n"
                . 'You can create one from Admin → Backups. For safety, plain database dumps are never sent in chat.';
        }

        try {
            $result = $this->backup->createEncryptedArchive();
        } catch (Throwable $e) {
            Log::error('telegram backup failed', ['error' => $this->telegram->redact($e->getMessage())]);

            return '⚠️ Encrypted backup failed. Check the application log or try again from Admin → Backups.';
        }

        $path = (string) ($result['path'] ?? '');
        $name = (string) ($result['name'] ?? ($path !== '' ? basename($path) : 'encrypted-backup'));
        $size = (int) ($result['size'] ?? ($path !== '' && is_file($path) ? filesize($path) : 0));
        $sent = false;
        if (! empty($result['disk_path']) && $size > 0) {
            $contents = null;
            try {
                $contents = $this->backup->readContents($name);
            } catch (\Throwable) {
                $contents = null;
            }
            if ($contents !== null && $contents !== '') {
                $sent = $this->telegram->sendDocumentContents($contents, $name, self::BACKUP_CAPTION, $chatId);
            }
        }
        if (! $sent && $path !== '' && is_file($path)) {
            $sent = $this->telegram->sendDocument($path, self::BACKUP_CAPTION, $chatId);
        }

        AuditLog::record('telegram_backup', null, [
            'file' => $name,
            'size' => $size,
            'encrypted' => true,
            'sent' => $sent,
            'by' => $actor,
        ]);

        if (!$sent) {
            return "🔐 Encrypted backup {$name} was created, but I couldn't attach it here. Download it from Admin → Backups. The decryption password is on Admin → Backups and is never sent in chat.";
        }

        return "🔐 Encrypted backup {$name} sent. The decryption password is on Admin → Backups and is never sent in chat.";
    }

    /** True only when the deployed BackupService can produce an encrypted archive. */
    protected function encryptedBackupAvailable(): bool
    {
        return class_exists(BackupService::class) && method_exists($this->backup, 'createEncryptedArchive');
    }

    private function cmdReply(string $args, string $chatId, string $actor, string $text): string
    {
        [$ticketArg, $reply] = $this->splitArgs($args);
        $ticketId = (int) preg_replace('/\D/', '', $ticketArg);
        if ($ticketId <= 0 || trim($reply) === '') {
            return $this->usage('/reply');
        }
        $result = $this->approvals->replyToTicket($ticketId, $reply, $actor);

        return ($result['ok'] ? '✅ ' : '⚠️ ') . $result['message'];
    }

    // ------------------------------------------------------------------
    // Commands: two-way support chat
    // ------------------------------------------------------------------

    /** /chats — recent customer support conversations with chatview:<id> buttons. */
    private function cmdChats(string $args, string $chatId, string $actor, string $text): ?string
    {
        $rows = SupportConversation::query()
            ->withCount(['messages as unread_count' => fn ($q) => $q->where('sender_type', 'customer')->whereNull('read_at')])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->take(10)
            ->get();

        if ($rows->isEmpty()) {
            return "💬 No support chats yet.\nWhen a customer messages us from the support page or the FedEx Assistant, the alert and /chats will show the conversation here.";
        }

        $lines = ['💬 Recent support chats'];
        $buttons = [];
        foreach ($rows as $conversation) {
            $unread = (int) $conversation->unread_count;
            $latest = $conversation->latestMessage;
            $excerpt = $latest ? Str::limit(preg_replace('/\s+/', ' ', (string) $latest->body) ?? (string) $latest->body, 60) : 'no messages';
            $lines[] = '#' . $conversation->id . ' · ' . $conversation->customerName()
                . ($conversation->tracking_number ? ' · ' . $conversation->tracking_number : '')
                . ' · ' . strtolower($conversation->statusLabel())
                . ($unread > 0 ? ' · ' . $unread . ' unread' : '')
                . ' · ' . $excerpt;
            $buttons[] = [[
                'text' => '#' . $conversation->id . ' ' . Str::limit($conversation->customerName(), 22) . ($unread > 0 ? ' (' . $unread . ')' : ''),
                'callback_data' => 'chatview:' . $conversation->id,
            ]];
        }
        $lines[] = '';
        $lines[] = 'Tap a chat to read it, or send /chat <id>. Reply with /replychat <id> <text>.';

        $this->telegram->sendWithButtons(implode("\n", $lines), $buttons, $chatId);

        return null;
    }

    /** /chat <id> — show one support conversation + an inline Reply prompt. */
    private function cmdChat(string $args, string $chatId, string $actor, string $text): ?string
    {
        [$idArg] = $this->splitArgs($args);
        $conversationId = (int) preg_replace('/\D/', '', $idArg);
        if ($conversationId <= 0) {
            return $this->usage('/chat');
        }
        $conversation = SupportConversation::with(['messages.sender', 'user'])->find($conversationId);
        if (! $conversation) {
            return "I couldn't find support chat #{$conversationId}. Send /chats to see recent conversations.";
        }

        $this->sendChatThread($conversation, $chatId);

        return null;
    }

    /** /replychat <id> <text> (alias /chatreply) — staff reply from Telegram. */
    private function cmdReplyChat(string $args, string $chatId, string $actor, string $text): string
    {
        [$idArg, $reply] = $this->splitArgs($args);
        $conversationId = (int) preg_replace('/\D/', '', $idArg);
        if ($conversationId <= 0 || trim($reply) === '') {
            return $this->usage('/replychat');
        }
        $conversation = SupportConversation::find($conversationId);
        if (! $conversation) {
            return "I couldn't find support chat #{$conversationId}. Send /chats to see recent conversations.";
        }

        $message = app(SupportChatService::class)->adminReply($conversation, $reply, null, true);
        $conversation->refresh();

        return "✅ Reply sent to {$conversation->customerName()} on support chat #{$conversation->id} ({$conversation->reference()}).\n"
            . 'The customer sees it on their next poll and by email. Status: ' . $conversation->statusLabel() . '.';
    }

    /** Inline "Reply" / refresh button for chatview:<id> and chatview:reply:<id>. */
    private function cbChatView(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        if (mb_strtolower((string) ($parts[1] ?? '')) === 'reply') {
            $conversationId = (int) ($parts[2] ?? 0);
            $conversation = $conversationId > 0 ? SupportConversation::find($conversationId) : null;
            if (! $conversation) {
                $this->telegram->answerCallback($callbackId, 'That support chat no longer exists.');

                return;
            }
            $this->telegram->answerCallback($callbackId, 'Type your reply now — no command needed.');
            $this->promptChatReply($conversation, $chatId, $actor);

            return;
        }

        $conversationId = (int) ($parts[1] ?? 0);
        $conversation = $conversationId > 0 ? SupportConversation::with(['messages.sender', 'user'])->find($conversationId) : null;
        if (! $conversation) {
            $this->telegram->answerCallback($callbackId, "I couldn't find support chat #{$conversationId}.");

            return;
        }
        $this->telegram->answerCallback($callbackId, 'Support chat #' . $conversation->id);
        $this->sendChatThread($conversation, $chatId);
    }

    // ------------------------------------------------------------------
    // Support-chat reply prompt (inline Reply button → type the reply)
    // ------------------------------------------------------------------

    private function chatReplyPromptKey(string $chatId, string $actor): string
    {
        return 'telegram_chat_reply_prompt:' . $chatId . ':' . md5($actor);
    }

    private function chatReplyPromptState(string $chatId, string $actor): ?array
    {
        try {
            $state = Cache::get($this->chatReplyPromptKey($chatId, $actor));
        } catch (Throwable) {
            return null;
        }

        return is_array($state) && isset($state['conversation_id']) ? $state : null;
    }

    private function forgetChatReplyPrompt(string $chatId, string $actor): void
    {
        try {
            Cache::forget($this->chatReplyPromptKey($chatId, $actor));
        } catch (Throwable) {
            // cache failures must never break the webhook.
        }
    }

    /** Ask for the next message and remember it should become a staff chat reply. */
    private function promptChatReply(SupportConversation $conversation, string $chatId, string $actor): void
    {
        $messageId = $this->telegram->send(
            "✍️ <b>Reply to support chat #{$conversation->id} ({$conversation->reference()}) — " . e($conversation->customerName()) . "</b>\n"
            . "Type your reply now — just send it as your next message, no command needed.\n"
            . "Or send: /replychat {$conversation->id} <your message>\n"
            . 'Send /cancel to stop.',
            $chatId
        );
        try {
            Cache::put($this->chatReplyPromptKey($chatId, $actor), [
                'conversation_id' => (int) $conversation->id,
                'prompt_message_id' => $messageId ? (int) $messageId : 0,
            ], now()->addMinutes(self::PROMPT_TTL_MINUTES));
        } catch (Throwable $e) {
            Log::warning('telegram chat reply prompt cache write failed', ['error' => $this->telegram->redact($e->getMessage())]);
        }
    }

    /** Capture a plain-text message for an active chat-reply prompt as the staff reply. */
    private function handleChatReplyPromptText(array $message, string $chatId, string $actor, string $text): bool
    {
        $state = $this->chatReplyPromptState($chatId, $actor);
        if ($state === null || str_starts_with(trim($text), '/')) {
            return false;
        }
        if (!$this->isPromptReply($message, $state)) {
            return false;
        }
        $reply = trim($text);
        if ($reply === '') {
            return false;
        }

        $conversation = SupportConversation::find((int) $state['conversation_id']);
        $this->forgetChatReplyPrompt($chatId, $actor);
        if (!$conversation) {
            $this->telegram->send('That support chat is no longer available, so I dropped the prompt. Send /chats to see recent chats.', $chatId);

            return true;
        }

        app(SupportChatService::class)->adminReply($conversation, $reply, null, true);
        $conversation->refresh();

        $this->telegram->send(
            "✅ Reply sent to " . e($conversation->customerName()) . " on support chat #{$conversation->id} ({$conversation->reference()}).\n"
            . 'They will see it in the FedEx Assistant chat and by email. Status: ' . $conversation->statusLabel() . '.',
            $chatId
        );

        return true;
    }

    /** Send one support conversation + inline Reply/Refresh buttons to Telegram. */
    private function sendChatThread(SupportConversation $conversation, string $chatId): void
    {
        $conversation->loadMissing(['messages.sender', 'user']);
        $messages = $conversation->messages->sortBy('id')->values();

        $lines = [
            '💬 Support chat #' . $conversation->id . ' — ' . $conversation->customerName()
                . ($conversation->customerEmail() !== '' ? ' <' . $conversation->customerEmail() . '>' : ''),
            'Status: ' . $conversation->statusLabel() . ' · ' . $conversation->reference()
                . ($conversation->tracking_number ? ' · Tracking: ' . $conversation->tracking_number : ''),
        ];
        if (! empty($conversation->subject)) {
            $lines[] = 'Subject: ' . Str::limit((string) $conversation->subject, 160);
        }
        $lines[] = '';
        if ($messages->isEmpty()) {
            $lines[] = 'No messages yet.';
        } else {
            foreach ($messages->take(-8) as $message) {
                $who = $message->sender_type === 'admin'
                    ? '🛠 Support' . ($message->sender?->name ? ' (' . $message->sender->name . ')' : '')
                    : '👤 ' . $conversation->customerName();
                $when = $message->created_at?->format('M j, g:i A') ?? '';
                $excerpt = Str::limit(preg_replace('/\s+/', ' ', (string) $message->body) ?? (string) $message->body, 350);
                $lines[] = $who . ' · ' . $when . ': ' . $excerpt;
            }
        }
        $lines[] = '';
        $lines[] = 'Reply: /replychat ' . $conversation->id . ' <your message>';

        $this->telegram->sendWithButtons(implode("\n", $lines), [[
            ['text' => '💬 Reply', 'callback_data' => 'chatview:reply:' . $conversation->id],
            ['text' => '🔄 Refresh', 'callback_data' => 'chatview:' . $conversation->id],
        ]], $chatId);
    }

    // ------------------------------------------------------------------
    // Commands: shipment invalidation (/invalidate, /void, /restore)
    // ------------------------------------------------------------------

    /**
     * /invalidate <tracking> [reason] and /void <tracking> [reason].
     * Guards class_exists/method_exists so the bot boots without ship-ops.
     */
    private function cmdInvalidate(string $args, string $chatId, string $actor, string $text): string
    {
        [$trackingArg, $reason] = $this->splitArgs($args);
        $tracking = trim($trackingArg);
        if ($tracking === '') {
            return $this->usage('/invalidate');
        }

        $serviceClass = 'App\\Services\\ShipmentInvalidationService';
        if (! class_exists($serviceClass) || ! method_exists($serviceClass, 'invalidate')) {
            return "⚠️ Shipment invalidation is not available on this deployment yet.\nYou can still invalidate a shipment from Admin → Shipments.";
        }

        $reason = trim($reason);
        try {
            $shipment = app($serviceClass)->invalidate($tracking, $reason !== '' ? $reason : null, 'telegram');
        } catch (Throwable $e) {
            Log::error('telegram invalidate failed', ['error' => $this->telegram->redact($e->getMessage())]);

            return '⚠️ Invalidation failed. Check the application log, or try again from Admin → Shipments.';
        }

        if ($shipment) {
            $label = method_exists($shipment, 'statusLabel') ? $shipment->statusLabel() : ucfirst(str_replace('_', ' ', (string) $shipment->status));
            $command = mb_strtolower((string) (strtok($text, " \t\n\r") ?: '/invalidate'));
            $verb = $command === '/void' ? 'voided' : 'invalidated';

            return "✅ Shipment {$shipment->tracking_number} {$verb} ({$label})."
                . ($reason !== '' ? " Reason: {$reason}" : '')
                . "\nPublic tracking now hides this number. Send /restore {$shipment->tracking_number} to undo.";
        }

        $normalized = trim((string) TrackingNumberService::normalize($tracking));
        $row = $normalized !== '' ? TrackingNumber::where('number', $normalized)->first() : null;
        if ($row && in_array($row->status, ['invalid', 'void'], true)) {
            return "✅ Tracking number {$row->number} invalidated (there is no shipment record for it).\nPublic tracking now hides it. Send /restore {$row->number} to undo.";
        }

        return "I couldn't find a shipment with tracking number \"{$tracking}\". Nothing was changed.";
    }

    /** /restore <tracking> — undo an invalidation (guarded; optional ship-ops contract). */
    private function cmdRestore(string $args, string $chatId, string $actor, string $text): string
    {
        [$trackingArg] = $this->splitArgs($args);
        $tracking = trim($trackingArg);
        if ($tracking === '') {
            return $this->usage('/restore');
        }

        $serviceClass = 'App\\Services\\ShipmentInvalidationService';
        if (! class_exists($serviceClass) || ! method_exists($serviceClass, 'restore')) {
            return "⚠️ Shipment restore is not available on this deployment yet.\nYou can still restore a shipment from Admin → Shipments.";
        }

        $normalized = trim((string) TrackingNumberService::normalize($tracking));
        $before = $normalized !== '' ? TrackingNumber::where('number', $normalized)->first() : null;
        $wasInvalid = $before && in_array($before->status, ['invalid', 'void'], true);

        try {
            $shipment = app($serviceClass)->restore($tracking, 'telegram');
        } catch (Throwable $e) {
            Log::error('telegram restore failed', ['error' => $this->telegram->redact($e->getMessage())]);

            return '⚠️ Restore failed. Check the application log, or try again from Admin → Shipments.';
        }

        if ($shipment) {
            $label = method_exists($shipment, 'statusLabel') ? $shipment->statusLabel() : ucfirst(str_replace('_', ' ', (string) $shipment->status));

            return "✅ Shipment {$shipment->tracking_number} restored ({$label}).";
        }

        $after = $normalized !== '' ? TrackingNumber::where('number', $normalized)->first() : null;
        if ($after && $wasInvalid && ! in_array($after->status, ['invalid', 'void'], true)) {
            return "✅ Tracking number {$after->number} restored (there is no shipment record for it).";
        }
        if ($after) {
            return "Nothing to restore for {$after->number} — it is not invalidated.";
        }

        return "I couldn't find a shipment or tracking number \"{$tracking}\". Nothing was changed.";
    }

    // ------------------------------------------------------------------
    // Commands: shipments / users / pool (ported behaviour)
    // ------------------------------------------------------------------

    private function cmdStats(string $args, string $chatId, string $actor, string $text): string
    {
        return "Today's shipments: " . Shipment::whereDate('created_at', today())->count() . "\n"
            . 'Open tickets: ' . SupportTicket::where('status', 'open')->count() . "\n"
            . 'Exceptions: ' . Shipment::where('status', 'exception')->count() . "\n"
            . 'On hold: ' . Shipment::where('status', 'on_hold')->count() . "\n"
            . 'Tracking pool available: ' . TrackingNumber::where('status', 'available')->count();
    }

    private function cmdPool(string $args, string $chatId, string $actor, string $text): string
    {
        return 'Available tracking numbers: ' . TrackingNumber::where('status', 'available')->count()
            . ' (low threshold: ' . (int) Setting::getValue('pool_low_threshold', '10') . ')';
    }

    /** /shipments — the 10 newest shipments with open/change-status buttons. */
    private function cmdShipments(string $args, string $chatId, string $actor, string $text): ?string
    {
        $rows = Shipment::with('service')->orderByDesc('created_at')->orderByDesc('id')->take(10)->get();
        if ($rows->isEmpty()) {
            return '📦 No shipments yet. Create the first one with /newshipment.';
        }

        $lines = ['📦 Recent shipments (newest first):'];
        $buttons = [];
        foreach ($rows as $shipment) {
            $route = trim(($shipment->sender_city ?? '—') . ' → ' . ($shipment->recipient_city ?? '—'));
            $lines[] = "{$shipment->tracking_number} — {$shipment->statusLabel()} · {$route} · " . ($shipment->created_at?->format('M j') ?? '');
            $buttons[] = [
                ['text' => '📦 ' . $shipment->tracking_number, 'callback_data' => 'shipview:' . $shipment->id],
                ['text' => '✏️ Change status', 'callback_data' => 'shipset:' . $shipment->id],
            ];
        }
        $lines[] = '';
        $lines[] = 'Tap a tracking number to open it, or ✏️ Change status to update it.';
        $buttons = array_merge($buttons, $this->nextStepButtons('shipments'));
        $this->telegram->sendWithButtons(implode("\n", $lines), $buttons, $chatId);

        return null;
    }

    private function cmdShipment(string $args, string $chatId, string $actor, string $text): ?string
    {
        [$number] = $this->splitArgs($args);
        if ($number === '') {
            return $this->usage('/shipment');
        }
        $shipment = $this->findShipmentByTracking($number);
        if (!$shipment) {
            return "No shipment found for {$number}.";
        }
        $this->sendShipmentSummary($shipment, $chatId);

        return null;
    }

    /** /note <tracking> <text…> — post a customer-visible tracking note now; /note <tracking> prompts for the text. */
    private function cmdShipmentNote(string $args, string $chatId, string $actor, string $text): ?string
    {
        if (!preg_match('/^(\S+)(?:\s+(.*))?$/s', trim($args), $m)) {
            return $this->usage('/note');
        }
        $shipment = $this->findShipmentByTracking($m[1]);
        if (!$shipment) {
            return "No shipment found for {$m[1]}.";
        }
        $note = trim((string) ($m[2] ?? ''));
        if ($note === '') {
            $this->promptShipmentInput($shipment, 'note', $chatId, $actor);

            return null;
        }
        $this->applyShipmentNote($shipment, $note, $actor, $chatId);

        return null;
    }

    /** /photo <tracking> — prompt: the next photo becomes a tracking photo. */
    private function cmdShipmentPhoto(string $args, string $chatId, string $actor, string $text): ?string
    {
        [$number] = $this->splitArgs($args);
        if ($number === '') {
            return $this->usage('/photo');
        }
        $shipment = $this->findShipmentByTracking($number);
        if (!$shipment) {
            return "No shipment found for {$number}.";
        }
        $this->promptShipmentInput($shipment, 'photo', $chatId, $actor);

        return null;
    }

    /** /podphoto <tracking> — prompt: the next photo is proof of delivery (marks delivered). */
    private function cmdShipmentPodPhoto(string $args, string $chatId, string $actor, string $text): ?string
    {
        [$number] = $this->splitArgs($args);
        if ($number === '') {
            return $this->usage('/podphoto');
        }
        $shipment = $this->findShipmentByTracking($number);
        if (!$shipment) {
            return "No shipment found for {$number}.";
        }
        $this->promptShipmentInput($shipment, 'podphoto', $chatId, $actor);

        return null;
    }

    private function cmdTrack(string $args, string $chatId, string $actor, string $text): string
    {
        [$number] = $this->splitArgs($args);
        if ($number === '') {
            return $this->usage('/track') . "\nOr just type the tracking number on its own.";
        }
        $shipment = $this->findShipmentByTracking($number);
        if (!$shipment) {
            return "No shipment found for {$number}.";
        }
        $events = TrackingEvent::where('shipment_id', $shipment->id)->orderByDesc('event_at')->take(6)->get();
        if ($events->isEmpty()) {
            return "{$shipment->tracking_number} — {$shipment->statusLabel()} (no events yet)";
        }
        $lines = ["{$shipment->tracking_number} — {$shipment->statusLabel()}"];
        foreach ($events as $event) {
            $line = '• ' . ($event->event_at?->format('M j H:i') ?? '') . ' — ' . $event->typeLabel();
            $remark = trim((string) ($event->remark_visible ?? ''));
            if ($remark !== '') {
                $line .= ': ' . Str::limit($remark, 140);
            }
            $location = method_exists($event, 'locationLabel') ? $event->locationLabel() : '';
            if ($location !== '') {
                $line .= " ({$location})";
            }
            $lines[] = $line;
        }

        return implode("\n", $lines)
            . "\n\nTip: send /shipment {$shipment->tracking_number} for full details and ✏️ Change status buttons.";
    }

    private function cmdSearch(string $args, string $chatId, string $actor, string $text): string
    {
        $query = trim($args);
        if ($query === '') {
            return $this->usage('/search');
        }
        $rows = Shipment::where(function ($where) use ($query) {
            $where->where('tracking_number', 'like', "%{$query}%")
                ->orWhere('sender_name', 'like', "%{$query}%")
                ->orWhere('recipient_name', 'like', "%{$query}%");
        })->orderByDesc('created_at')->take(5)->get();
        if ($rows->isEmpty()) {
            return 'No shipments match.';
        }

        return implode("\n", $rows->map(
            fn ($shipment) => "{$shipment->tracking_number} · {$shipment->statusLabel()} · {$shipment->sender_city} → {$shipment->recipient_city}"
        )->all());
    }

    private function cmdUsers(string $args, string $chatId, string $actor, string $text): ?string
    {
        [$email] = $this->splitArgs($args);
        if ($email === '') {
            return $this->recentUsers($chatId);
        }
        $raw = $email;
        $email = mb_strtolower(trim($email));
        $user = User::where('email', $email)->first();
        if (!$user) {
            return DeletedAccount::findByEmail($email)
                ? "Account {$raw} was deleted (tombstone on record)."
                : "No user with email {$raw}.";
        }
        $buttons = [[
            ['text' => '🔄 Refresh', 'callback_data' => 'userview:' . $user->id],
            ['text' => '🛠 Ops', 'callback_data' => 'run:ops'],
        ]];
        $this->telegram->sendWithButtons($this->userSummary($user), $buttons, $chatId);

        return null;
    }

    /** /users with no argument: the 10 newest accounts, each with a details button. */
    private function recentUsers(string $chatId): ?string
    {
        $users = User::orderByDesc('created_at')->orderByDesc('id')->take(10)->get();
        if ($users->isEmpty()) {
            return "👥 No users yet.\n\nUsage: /users name@example.com — look up one account by e-mail.";
        }

        $lines = ['👥 Recent users (newest first):'];
        $buttons = [];
        foreach ($users as $user) {
            $lines[] = '• ' . ($user->name ?: '—') . ' — ' . $user->email . ' · ' . $user->role . ($user->is_active ? '' : ' [inactive]');
            $buttons[] = [[
                'text' => '👤 ' . Str::limit($user->name ?: $user->email, 32),
                'callback_data' => 'userview:' . $user->id,
            ]];
        }
        $lines[] = '';
        $lines[] = 'Usage: /users name@example.com — look up one account by e-mail.';
        $lines[] = 'Tap a person below for details.';
        $buttons = array_merge($buttons, $this->nextStepButtons('users'));
        $this->telegram->sendWithButtons(implode("\n", $lines), $buttons, $chatId);

        return null;
    }

    private function userSummary(User $user): string
    {
        return "{$user->email}\nName: {$user->name}\nRole: {$user->role} · Active: " . ($user->is_active ? 'yes' : 'no')
            . "\nShipments: " . $user->shipments()->count()
            . "\nLast login: " . ($user->last_login_at?->format('Y-m-d H:i') ?? 'never')
            . "\nMFA methods: " . (implode(', ', $user->mfaMethods()) ?: 'none');
    }

    private function cmdSuspend(string $args, string $chatId, string $actor, string $text): string
    {
        return $this->setUserActive($args, false, $actor, '/suspend');
    }

    private function cmdActivate(string $args, string $chatId, string $actor, string $text): string
    {
        return $this->setUserActive($args, true, $actor, '/activate');
    }

    private function setUserActive(string $args, bool $active, string $actor, string $command): string
    {
        [$email] = $this->splitArgs($args);
        if ($email === '') {
            return $this->usage($command);
        }
        $user = User::where('email', mb_strtolower(trim($email)))->first();
        if (!$user) {
            return "No user with email {$email}.";
        }
        if ($user->isSuperAdmin() && !$active) {
            return 'A super administrator cannot be suspended from Telegram.';
        }
        $user->forceFill(['is_active' => $active])->save();
        AuditLog::record($active ? 'telegram_user_activated' : 'telegram_user_suspended', $user, ['email' => $user->email, 'by' => $actor]);

        return ($active ? 'Activated ' : 'Suspended ') . $user->email . '.';
    }

    // ------------------------------------------------------------------
    // Sign-in security (MFA): /mfa, /setpin, mfa:* callbacks + PIN reply prompt
    // PINs are only ever received here (typed by an authorized admin) and are
    // stored hashed; they are never echoed back, logged, or included in cards.
    // ------------------------------------------------------------------

    private function mfaPinPromptKey(string $chatId, string $actor): string
    {
        return 'telegram_mfa_pin_prompt:' . $chatId . ':' . md5($actor);
    }

    private function mfaPinPromptState(string $chatId, string $actor): ?array
    {
        try {
            $state = Cache::get($this->mfaPinPromptKey($chatId, $actor));
        } catch (Throwable) {
            return null;
        }

        return is_array($state) && isset($state['user_id']) ? $state : null;
    }

    private function forgetMfaPinPrompt(string $chatId, string $actor): void
    {
        try {
            Cache::forget($this->mfaPinPromptKey($chatId, $actor));
        } catch (Throwable) {
            // cache failures must never break the webhook.
        }
    }

    private function mfaUserByEmail(string $email): ?User
    {
        $email = mb_strtolower(trim($email));

        return $email === '' ? null : User::where('email', $email)->first();
    }

    private function mfaSummary(User $user): string
    {
        $mfa = app(\App\Services\MfaService::class);
        $override = $user->mfaEnforcementOverride();
        $lines = [
            "🔐 <b>Sign-in security (MFA)</b>",
            "{$user->email}",
            "Name: {$user->name} · Role: {$user->role} · Active: " . ($user->is_active ? 'yes' : 'no'),
            'Methods: ' . (implode(', ', $user->mfaMethods()) ?: 'none'),
            'PIN: ' . ($user->pin_hash ? 'set' : 'not set'),
            'Passkeys: ' . $user->webAuthnCredentials()->count(),
            'Global policy: ' . $mfa->mode(),
            'This user: ' . ($override === 'required' ? 'always require verification'
                : ($override === 'exempt' ? 'EXEMPT — never challenged' : 'follows global policy')),
        ];
        if ($user->isMfaSuspended()) {
            $lines[] = '⏸ Temporarily suspended until ' . $user->mfa_suspended_until->format('Y-m-d H:i') . '.';
        }
        if ($user->isMfaLocked()) {
            $lines[] = '🔒 Locked out until ' . $user->mfa_locked_until->format('Y-m-d H:i') . ' (failed attempts are cleared by setting a new PIN).';
        }
        $globalUntil = $mfa->globalSuspensionUntil();
        if ($globalUntil) {
            $lines[] = '🌍 Globally suspended until ' . $globalUntil->format('Y-m-d H:i') . ' — nobody is challenged right now.';
        }

        return implode("\n", $lines);
    }

    /** @return array<int,array<int,array{text:string,callback_data:string}>> */
    private function mfaUserButtons(User $user): array
    {
        $id = (int) $user->id;
        $rows = [
            [
                ['text' => $user->pin_hash ? '🔐 Change PIN' : '🔐 Set PIN', 'callback_data' => 'mfa:pin:' . $id],
                ['text' => '✅ Always require', 'callback_data' => 'mfa:req:' . $id],
            ],
            [
                ['text' => '⏭ Follow global policy', 'callback_data' => 'mfa:inherit:' . $id],
                ['text' => '🚫 Exempt user', 'callback_data' => 'mfa:exempt:' . $id],
            ],
            [
                ['text' => '⏸ Suspend MFA 24h', 'callback_data' => 'mfa:susp:' . $id],
                ['text' => '▶ Resume MFA', 'callback_data' => 'mfa:resume:' . $id],
            ],
        ];
        if ($user->pin_hash) {
            $rows[] = [['text' => '🗑 Remove PIN', 'callback_data' => 'mfa:pinrm:' . $id]];
        }
        $rows[] = [
            ['text' => '🔄 Refresh', 'callback_data' => 'mfa:view:' . $id],
            ['text' => '🛠 Ops', 'callback_data' => 'run:ops'],
        ];

        return $rows;
    }

    private function mfaGlobalSummary(): string
    {
        $mfa = app(\App\Services\MfaService::class);
        $lines = [
            '🌍 <b>Two-step verification — global</b>',
            'Global policy (mfa_mode): ' . $mfa->mode(),
        ];
        $until = $mfa->globalSuspensionUntil();
        $lines[] = $until
            ? '⏸ Temporarily OFF for everyone until ' . $until->format('Y-m-d H:i') . ' (resumes automatically).'
            : '✅ On — per-user overrides still apply (Admin → Users → Security tab).';

        return implode("\n", $lines);
    }

    /** @return array<int,array<int,array{text:string,callback_data:string}>> */
    private function mfaGlobalButtons(): array
    {
        $mfa = app(\App\Services\MfaService::class);

        return $mfa->globallySuspended()
            ? [[['text' => '▶ Re-enable MFA for everyone', 'callback_data' => 'mfa:gresume']]]
            : [[['text' => '⏸ Suspend MFA for everyone (24h)', 'callback_data' => 'mfa:gsusp']]];
    }

    /** /mfa [email] · /mfa pin|require|exempt|inherit|on|off <email> [hours] · /mfa global off [hours]|on */
    private function cmdMfa(string $args, string $chatId, string $actor, string $text): ?string
    {
        $args = trim($args);
        $mfa = app(\App\Services\MfaService::class);

        if ($args === '') {
            $this->telegram->sendWithButtons($this->mfaGlobalSummary(), $this->mfaGlobalButtons(), $chatId);

            return null;
        }

        $parts = preg_split('/\s+/', $args) ?: [];
        $verb = mb_strtolower((string) ($parts[0] ?? ''));

        if ($verb === 'global') {
            $sub = mb_strtolower((string) ($parts[1] ?? ''));
            if ($sub === 'off') {
                $hours = max(1, min(8760, (int) ($parts[2] ?? 24) ?: 24));
                $until = $mfa->suspendGlobally($hours);
                AuditLog::record('telegram_mfa_global_suspended', null, ['hours' => $hours, 'by' => $actor]);
                $this->telegram->sendWithButtons($this->mfaGlobalSummary(), $this->mfaGlobalButtons(), $chatId);

                return '⏸ Two-step verification is OFF for everyone until ' . $until->format('Y-m-d H:i') . '.';
            }
            if ($sub === 'on') {
                $mfa->resumeGlobally();
                AuditLog::record('telegram_mfa_global_resumed', null, ['by' => $actor]);
                $this->telegram->sendWithButtons($this->mfaGlobalSummary(), $this->mfaGlobalButtons(), $chatId);

                return '✅ Two-step verification is back ON for everyone.';
            }

            return 'Usage: /mfa global off [hours] · /mfa global on';
        }

        $userVerbs = ['pin' => 'pin', 'require' => 'req', 'exempt' => 'exempt', 'inherit' => 'inherit', 'on' => 'resume', 'off' => 'susp'];
        if (isset($userVerbs[$verb])) {
            $email = (string) ($parts[1] ?? '');
            $user = $this->mfaUserByEmail($email);
            if (!$user) {
                return "No user with email {$email}. Usage: /mfa {$verb} name@example.com";
            }
            if ($verb === 'pin') {
                $this->promptMfaPin($user, $chatId, $actor);

                return null;
            }
            $hours = max(1, min(8760, (int) ($parts[2] ?? 24) ?: 24));
            $confirm = $this->applyMfaAction($user, $userVerbs[$verb], $hours, $actor);
            $this->telegram->sendWithButtons($this->mfaSummary($user->refresh()), $this->mfaUserButtons($user->refresh()), $chatId);

            return $confirm;
        }

        $user = $this->mfaUserByEmail($args);
        if (!$user) {
            return "No user with email {$args}.\nUsage: /mfa name@example.com · /mfa pin name@example.com · /mfa off name@example.com [hours] · /mfa global off/on";
        }
        $this->telegram->sendWithButtons($this->mfaSummary($user), $this->mfaUserButtons($user), $chatId);

        return null;
    }

    /** /setpin <email> — reply-prompt shortcut. */
    private function cmdMfaSetPin(string $args, string $chatId, string $actor, string $text): ?string
    {
        [$email] = $this->splitArgs($args);
        $user = $this->mfaUserByEmail($email);
        if (!$user) {
            return "No user with email {$email}. Usage: /setpin name@example.com";
        }
        $this->promptMfaPin($user, $chatId, $actor);

        return null;
    }

    /** Apply a per-user MFA action and audit it. Returns a short confirmation (never any secret). */
    private function applyMfaAction(User $user, string $action, int $hours, string $actor): string
    {
        $mfa = app(\App\Services\MfaService::class);
        switch ($action) {
            case 'req':
                $mfa->setEnforcement($user, 'required');
                AuditLog::record('telegram_mfa_required', $user, ['by' => $actor]);

                return "✅ {$user->email} must now always pass two-step verification.";
            case 'exempt':
                $mfa->setEnforcement($user, 'exempt');
                AuditLog::record('telegram_mfa_exempted', $user, ['by' => $actor]);

                return "⏭ {$user->email} is exempt — they will not be challenged at sign-in.";
            case 'inherit':
                $mfa->setEnforcement($user, null);
                AuditLog::record('telegram_mfa_inherit', $user, ['by' => $actor]);

                return "⏭ {$user->email} now follows the global MFA policy.";
            case 'susp':
                $mfa->suspendUser($user, $hours);
                AuditLog::record('telegram_mfa_suspended', $user, ['hours' => $hours, 'by' => $actor]);

                return "⏸ MFA suspended for {$user->email} for {$hours} hour(s).";
            case 'resume':
                $mfa->resumeUser($user);
                AuditLog::record('telegram_mfa_resumed', $user, ['by' => $actor]);

                return "▶ MFA resumed for {$user->email}.";
            case 'pinrm':
                $mfa->removeMethod($user, 'pin');
                $user->forceFill(['pin_hash' => null])->save();
                AuditLog::record('telegram_mfa_pin_removed', $user, ['by' => $actor]);

                return "🗑 PIN removed for {$user->email}.";
            default:
                return 'Done.';
        }
    }

    /** Ask for the PIN as a reply (prompt state lives 5 minutes). */
    private function promptMfaPin(User $user, string $chatId, string $actor): void
    {
        $verb = $user->pin_hash ? 'change' : 'set';
        $messageId = $this->telegram->send(
            "🔐 <b>{$verb} PIN for {$user->email}</b>\nReply to this message with the new PIN (4–6 digits only) within 5 minutes.\nThe PIN is stored hashed, never shown back, and this prompt message is not logged. Send /cancel to stop.\n<b>Tell the user the PIN in person or by phone — never in this chat.</b>",
            $chatId
        );
        try {
            Cache::put($this->mfaPinPromptKey($chatId, $actor), [
                'user_id' => (int) $user->id,
                'prompt_message_id' => $messageId ? (int) $messageId : 0,
            ], now()->addMinutes(5));
        } catch (Throwable) {
            // cache failures must never break the webhook.
        }
    }

    /** Capture the PIN reply: set it hashed, try to delete the typed message, never log/echo it. */
    private function handleMfaPinPromptText(array $message, string $chatId, string $actor, string $text): bool
    {
        $state = $this->mfaPinPromptState($chatId, $actor);
        if ($state === null || str_starts_with(trim($text), '/')) {
            return false;
        }
        if (!$this->isPromptReply($message, $state)) {
            return false;
        }

        $user = User::find((int) $state['user_id']);
        if (!$user) {
            $this->forgetMfaPinPrompt($chatId, $actor);
            $this->telegram->send('That user is no longer available, so I dropped the PIN prompt.', $chatId);

            return true;
        }

        $pin = trim($text);
        // Best-effort cleanup of the typed PIN message (bots often lack permission).
        $this->telegram->deleteMessage($chatId, (int) ($message['message_id'] ?? 0));

        if (!preg_match('/^\d{4,6}$/', $pin)) {
            $this->telegram->send('That PIN must be 4–6 digits. Reply again with digits only, or send /cancel to stop.', $chatId);

            return true;
        }

        app(\App\Services\MfaService::class)->setPin($user, $pin);
        $this->forgetMfaPinPrompt($chatId, $actor);
        AuditLog::record('telegram_mfa_pin_set', $user, ['by' => $actor]);
        $this->telegram->sendWithButtons(
            "✅ PIN set for {$user->email} (stored hashed). They can use it at the sign-in verification screen.\nHand the PIN over in person or by phone — do not paste it here again.",
            $this->mfaUserButtons($user->refresh()),
            $chatId
        );

        return true;
    }

    /** mfa:view|pin|pinrm|req|inherit|exempt|susp|resume:<user_id> · mfa:gsusp|gresume */
    private function cbMfa(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $action = mb_strtolower((string) ($parts[1] ?? 'view'));
        $mfa = app(\App\Services\MfaService::class);

        if ($action === 'gsusp' || $action === 'gresume') {
            if ($action === 'gsusp') {
                $until = $mfa->suspendGlobally(24);
                AuditLog::record('telegram_mfa_global_suspended', null, ['hours' => 24, 'by' => $actor]);
                $this->telegram->answerCallback($callbackId, 'MFA suspended for everyone (24h).');
            } else {
                $mfa->resumeGlobally();
                AuditLog::record('telegram_mfa_global_resumed', null, ['by' => $actor]);
                $this->telegram->answerCallback($callbackId, 'MFA re-enabled for everyone.');
            }
            $this->telegram->sendWithButtons($this->mfaGlobalSummary(), $this->mfaGlobalButtons(), $chatId);

            return;
        }

        $user = User::find((int) ($parts[2] ?? 0));
        if (!$user) {
            $this->telegram->answerCallback($callbackId, 'That user no longer exists.', true);

            return;
        }

        if ($action === 'view') {
            $this->telegram->answerCallback($callbackId, $user->email);
        } elseif ($action === 'pin') {
            $this->telegram->answerCallback($callbackId, 'Reply with the new PIN.');
            $this->promptMfaPin($user, $chatId, $actor);

            return;
        } else {
            $confirm = $this->applyMfaAction($user, $action, 24, $actor);
            $this->telegram->answerCallback($callbackId, Str::limit($confirm, 190));
        }
        $this->telegram->sendWithButtons($this->mfaSummary($user->refresh()), $this->mfaUserButtons($user->refresh()), $chatId);
    }

    private function cmdDeleteUser(string $args, string $chatId, string $actor, string $text): string
    {
        [$email] = $this->splitArgs($args);
        if ($email === '') {
            return $this->usage('/deleteuser');
        }
        $user = User::where('email', mb_strtolower(trim($email)))->first();
        if (!$user) {
            return "No user with email {$email}.";
        }
        if ($user->isSuperAdmin()) {
            return 'Super administrator accounts cannot be deleted via Telegram.';
        }
        $pending = $this->approvals->request(
            'user_delete',
            User::class,
            $user->id,
            ['email' => $user->email, 'requested_by' => $actor],
            "Permanently delete the account for {$user->email}?\nThis cannot be undone. Shipments are kept but unlinked from the account.",
            $chatId
        );

        return $pending
            ? "Approval requested (#{$pending->id}) — tap the buttons on the card, or send /approve {$pending->id}."
            : 'Could not create approval request (Telegram not configured).';
    }

    private function cmdToggle(string $args, string $chatId, string $actor, string $text): string
    {
        [$feature, $value] = $this->splitArgs($args);
        if ($feature === '') {
            return $this->usage('/toggle') . "\nFeatures: " . implode(', ', self::FEATURES) . '.';
        }
        if (!in_array($feature, self::FEATURES, true)) {
            return "I don't know the feature \"{$feature}\".\nUse one of: " . implode(', ', self::FEATURES) . '.';
        }
        $current = (string) Setting::getValue($feature, '0') === '1';
        $target = match (mb_strtolower($value)) {
            'on', '1', 'true', 'yes' => true,
            'off', '0', 'false', 'no' => false,
            default => !$current,
        };
        $pending = $this->approvals->request(
            'feature_toggle',
            Setting::class,
            null,
            ['key' => $feature, 'value' => $target, 'requested_by' => $actor],
            'Turn ' . $this->featureLabel($feature) . ' ' . ($target ? 'ON' : 'OFF') . '?',
            $chatId
        );

        return $pending
            ? "Approval requested (#{$pending->id}) — tap the buttons on the card, or send /approve {$pending->id}."
            : 'Could not create approval request (Telegram not configured).';
    }

    // ------------------------------------------------------------------
    // Commands: locations / claims / staff / payments
    // ------------------------------------------------------------------

    private function cmdLocations(string $args, string $chatId, string $actor, string $text): ?string
    {
        $rows = Location::orderBy('name')->get();
        if ($rows->isEmpty()) {
            return 'No locations yet. Add one: /addlocation CODE | Name | Address | City | ST | ZIP';
        }
        $lines = ["📍 Locations ({$rows->count()}):"];
        foreach ($rows as $location) {
            $lines[] = "{$location->code} - {$location->name} ({$location->city}, {$location->state} {$location->postal_code})" . ($location->is_active ? '' : ' [inactive]');
        }
        $codeButtons = [];
        foreach ($rows->take(12) as $location) {
            $codeButtons[] = ['text' => '📍 ' . $location->code, 'callback_data' => 'locview:' . $location->id];
        }
        $buttons = array_chunk($codeButtons, 3);
        $lines[] = '';
        $lines[] = 'Tap a code for details, or add/edit with /addlocation and /modellocation.';
        $buttons = array_merge($buttons, $this->nextStepButtons('locations'));
        $this->telegram->sendWithButtons(implode("\n", $lines), $buttons, $chatId);

        return null;
    }

    private function locationSummary(Location $location): string
    {
        $lines = [
            "📍 {$location->code} — {$location->name}",
            'Address: ' . trim(implode(', ', array_filter([$location->address, $location->city, $location->state, $location->postal_code, $location->country]))),
            'Type: ' . ($location->type ?? '—') . ' · Status: ' . ($location->is_active ? 'active' : 'inactive'),
        ];
        if (!empty($location->phone)) {
            $lines[] = 'Phone: ' . $location->phone;
        }
        if (!empty($location->email)) {
            $lines[] = 'Email: ' . $location->email;
        }
        if (!empty($location->hours)) {
            $lines[] = 'Hours: ' . $location->hours;
        }

        return implode("\n", $lines);
    }

    private function cmdAddLocation(string $args, string $chatId, string $actor, string $text): string
    {
        return $this->saveLocation($args, false);
    }

    private function cmdModelLocation(string $args, string $chatId, string $actor, string $text): string
    {
        return $this->saveLocation($args, true);
    }

    private function saveLocation(string $payload, bool $isEdit): string
    {
        $parts = array_map('trim', explode('|', $payload));
        if (count($parts) < 6 || trim((string) ($parts[0] ?? '')) === '' || trim((string) ($parts[1] ?? '')) === '') {
            return $this->usage('/' . ($isEdit ? 'modellocation' : 'addlocation'));
        }
        [$code, $name, $address, $city, $state, $zip] = $parts;
        $data = [
            'name' => $name,
            'address' => $address,
            'city' => $city,
            'state' => strtoupper($state),
            'postal_code' => $zip,
            'country' => 'US',
            'type' => 'dropoff',
            'is_active' => true,
        ];
        if ($isEdit) {
            $location = Location::where('code', $code)->first();
            if (!$location) {
                return "No location with code {$code}.";
            }
            $location->update($data);
            AuditLog::record('telegram_location_updated', $location, ['code' => $code]);

            return "Location {$code} updated: {$name}, {$city} {$state} {$zip}.";
        }
        $location = Location::updateOrCreate(['code' => strtoupper($code)], $data);
        AuditLog::record('telegram_location_created', $location, ['code' => strtoupper($code)]);

        return "Location saved: {$location->code} - {$location->name}, {$location->city} {$location->state} {$location->postal_code}.";
    }

    private function cmdDelLocation(string $args, string $chatId, string $actor, string $text): string
    {
        [$code] = $this->splitArgs($args);
        $code = trim($code);
        if ($code === '') {
            return $this->usage('/dellocation');
        }
        $location = Location::where('code', $code)->first();
        if (!$location) {
            return "No location with code {$code}.";
        }
        $name = $location->name;
        $location->delete();
        AuditLog::record('telegram_location_deleted', null, ['code' => $code, 'name' => $name]);

        return "Location {$code} ({$name}) deleted.";
    }

    private function cmdClaims(string $args, string $chatId, string $actor, string $text): ?string
    {
        $claims = Claim::whereIn('status', ['open', 'in_review'])->latest()->take(15)->get();
        if ($claims->isEmpty()) {
            return 'No open claims.';
        }

        $lines = ['Open claims:'];
        foreach ($claims as $claim) {
            $lines[] = "CL-{$claim->id} [{$claim->status}] {$claim->subject}"
                . ($claim->tracking_number ? " ({$claim->tracking_number})" : '')
                . ($claim->amount ? ' $' . number_format((float) $claim->amount, 2) : '');
        }
        $lines[] = 'Detail: /claim CL-<id>';
        $this->telegram->sendWithButtons(implode("\n", $lines), $this->nextStepButtons('claims'), $chatId);

        foreach ($claims->take(3) as $claim) {
            $this->telegram->sendWithButtons($this->claimCardText($claim), [[
                ['text' => '✅ Approve', 'callback_data' => 'claim:approve:' . $claim->id],
                ['text' => '❌ Reject', 'callback_data' => 'claim:reject:' . $claim->id],
            ]], $chatId);
        }

        return null;
    }

    private function cmdClaim(string $args, string $chatId, string $actor, string $text): string
    {
        [$arg] = $this->splitArgs($args);
        $claimId = (int) preg_replace('/\D/', '', strtoupper($arg));
        if ($claimId <= 0) {
            return $this->usage('/claim');
        }
        $claim = Claim::with('user')->find($claimId);
        if (!$claim) {
            return "No claim CL-{$claimId}.";
        }
        if (in_array($claim->status, ['open', 'in_review'], true)) {
            $this->telegram->sendWithButtons($this->claimCardText($claim), [[
                ['text' => '✅ Approve', 'callback_data' => 'claim:approve:' . $claim->id],
                ['text' => '❌ Reject', 'callback_data' => 'claim:reject:' . $claim->id],
            ]], $chatId);
        }

        return "CL-{$claim->id} [{$claim->statusLabel()}] {$claim->subject}\n"
            . 'Type: ' . $claim->type
            . ($claim->tracking_number ? "\nTracking: {$claim->tracking_number}" : '')
            . ($claim->amount ? "\nAmount: $" . number_format((float) $claim->amount, 2) : '')
            . "\nCustomer: " . ($claim->user?->name ?? 'Guest') . "\n"
            . mb_substr((string) $claim->description, 0, 400);
    }

    private function cmdApproveClaim(string $args, string $chatId, string $actor, string $text): string
    {
        return $this->claimDecisionCommand($args, 'approved', $actor);
    }

    private function cmdRejectClaim(string $args, string $chatId, string $actor, string $text): string
    {
        return $this->claimDecisionCommand($args, 'rejected', $actor);
    }

    private function claimDecisionCommand(string $args, string $decision, string $actor): string
    {
        [$arg] = $this->splitArgs($args);
        $claimId = (int) preg_replace('/\D/', '', strtoupper($arg));
        if ($claimId <= 0) {
            return $this->usage('/' . ($decision === 'approved' ? 'approveclaim' : 'rejectclaim'));
        }
        $result = $this->approvals->decideClaim($claimId, $decision, $actor);

        return ($result['ok'] ? '✅ ' : '⚠️ ') . $result['message'];
    }

    private function cmdStaff(string $args, string $chatId, string $actor, string $text): ?string
    {
        $logs = StaffTimeLog::whereNull('clock_out')->with('user')->latest()->take(10)->get();
        $payouts = StaffPayoutRequest::where('status', 'pending')->latest()->take(15)->get();

        $lines = ['Clocked in now:'];
        if ($logs->isEmpty()) {
            $lines[] = 'Nobody is clocked in right now.';
        } else {
            foreach ($logs as $log) {
                $lines[] = ($log->user?->name ?? 'Unknown staff')
                    . ($log->user?->position ? " ({$log->user->position})" : '')
                    . ' since ' . ($log->clock_in?->format('g:i A') ?? '')
                    . ($log->status === 'on_break' ? ' [on break]' : '');
            }
        }
        if ($payouts->isNotEmpty()) {
            $lines[] = 'Pending payouts:';
            foreach ($payouts as $payout) {
                $lines[] = "#{$payout->id} " . ($payout->user?->name ?? 'Staff')
                    . ' — $' . number_format((float) $payout->amount, 2);
            }
        }
        $this->telegram->send(implode("\n", $lines), $chatId);

        foreach ($payouts->take(3) as $payout) {
            $this->telegram->sendWithButtons(
                "Staff payout #{$payout->id}\n"
                . ($payout->user?->name ?? 'Staff') . " · $" . number_format((float) $payout->amount, 2)
                . ($payout->period_start ? "\nPeriod: {$payout->period_start->format('Y-m-d')} → " . ($payout->period_end?->format('Y-m-d') ?? '—') : ''),
                [[
                    ['text' => '✅ Approve payout', 'callback_data' => 'payout:approve:' . $payout->id],
                    ['text' => '❌ Reject payout', 'callback_data' => 'payout:reject:' . $payout->id],
                ]],
                $chatId
            );
        }

        return null;
    }

    private function cmdPayments(string $args, string $chatId, string $actor, string $text): ?string
    {
        $payments = PaymentCapture::with('shipment')->where('status', 'pending_manual')->latest()->take(15)->get();
        if ($payments->isEmpty()) {
            return 'No card payments waiting for manual charge.';
        }

        $lines = ['Pending manual card charges (full numbers never shown here):'];
        foreach ($payments as $payment) {
            $lines[] = "#{$payment->id} {$payment->brand} ****{$payment->last4} $" . number_format((float) $payment->amount, 2)
                . ($payment->shipment ? " ({$payment->shipment->tracking_number})" : '')
                . ' - ' . ($payment->user?->name ?? $payment->guest_email ?? 'Guest');
        }
        $lines[] = 'Tap the buttons on the card, or send /approve <number> after a request. You can also manage them in Admin → Payments.';
        $this->telegram->sendWithButtons(implode("\n", $lines), $this->nextStepButtons('payments'), $chatId);

        foreach ($payments->take(3) as $payment) {
            $alreadyRequested = PendingAction::where('action', 'payment_capture_approve')
                ->where('subject_id', $payment->id)
                ->where('status', 'pending')
                ->exists();
            if ($alreadyRequested) {
                continue;
            }
            $pending = $this->approvals->request(
                'payment_capture_approve',
                PaymentCapture::class,
                $payment->id,
                ['payment_id' => $payment->id],
                "Approve charging {$payment->brand} ****{$payment->last4} for $"
                . number_format((float) $payment->amount, 2) . " (payment #{$payment->id})?",
                $chatId
            );
            if ($pending) {
                break; // one approval card per /payments call, avoids keyboard spam
            }
        }

        return null;
    }

    /** /delivery — pending delivery change requests with approve/decline buttons. */
    private function cmdDelivery(string $args, string $chatId, string $actor, string $text): ?string
    {
        if (!$this->deliveryModelAvailable() || !$this->deliveryServiceAvailable('apply') || !$this->deliveryServiceAvailable('decline')) {
            return $this->deliveryUnavailableText();
        }

        $modelClass = self::DELIVERY_MODEL;
        [$idArg] = $this->splitArgs($args);
        $id = (int) ltrim($idArg, '#');

        try {
            if ($id > 0) {
                $request = $modelClass::find($id);
                if (!$request) {
                    return "🚚 No delivery change request #{$id}.";
                }
                $detail = $this->deliveryRequestSummary($request);
                if ((string) $request->status === 'pending') {
                    $buttons = [[
                        ['text' => '✅ Approve #' . $request->id, 'callback_data' => 'deliv:approve:' . $request->id],
                        ['text' => '❌ Decline #' . $request->id, 'callback_data' => 'deliv:decline:' . $request->id],
                    ]];
                    $buttons = array_merge($buttons, $this->nextStepButtons('delivery'));
                    $this->telegram->sendWithButtons($detail, $buttons, $chatId);

                    return null;
                }

                return $detail;
            }

            $requests = $modelClass::query()->where('status', 'pending')->orderByDesc('id')->take(15)->get();
        } catch (Throwable $e) {
            Log::warning('telegram delivery list failed', ['error' => $this->telegram->redact($e->getMessage())]);

            return "🚚 I couldn't load delivery changes right now. Please try again, or use Admin → Delivery changes.";
        }

        if ($requests->isEmpty()) {
            return "🚚 No pending delivery change requests. 🎉\nWhen a customer asks for a change, it will show up here with ✅ Approve / ❌ Decline buttons.";
        }

        $lines = ['🚚 Pending delivery change requests:'];
        $buttons = [];
        foreach ($requests as $request) {
            $tracking = '';
            if (method_exists($request, 'shipment')) {
                try {
                    $tracking = (string) ($request->shipment?->tracking_number ?? '');
                } catch (Throwable) {
                    $tracking = '';
                }
            }
            $lines[] = '#' . $request->id . ' — ' . $this->deliveryTypeLabel($request)
                . ($tracking !== '' ? ' · ' . $tracking : '')
                . ' · requested for ' . $this->deliveryWhen($request->requested_for ?? null)
                . ' · $' . number_format((float) ($request->fee ?? 0), 2);
            $buttons[] = [
                ['text' => '✅ Approve #' . $request->id, 'callback_data' => 'deliv:approve:' . $request->id],
                ['text' => '❌ Decline #' . $request->id, 'callback_data' => 'deliv:decline:' . $request->id],
            ];
        }
        $lines[] = '';
        $lines[] = 'Tap ✅ Approve or ❌ Decline — or send /delivery <id> for one request in detail.';
        $buttons = array_merge($buttons, $this->nextStepButtons('delivery'));
        $this->telegram->sendWithButtons(implode("\n", $lines), $buttons, $chatId);

        return null;
    }

    /** /ops — short summary plus buttons for the common operations commands. */
    private function cmdOps(string $args, string $chatId, string $actor, string $text): ?string
    {
        $pending = PendingAction::where('status', 'pending')->count();
        $today = Shipment::whereDate('created_at', today())->count();
        $tickets = SupportTicket::where('status', 'open')->count();
        $summary = $this->telegram->configurationSummary();
        $lines = [
            '🛠 Ops menu',
            'Bot: ' . ($summary['enabled'] ? ($summary['chats'] > 0 ? 'live' : 'enabled (no chat configured)') : 'disabled')
                . " · Pending approvals: {$pending}",
            "Today: {$today} shipments · {$tickets} open tickets",
            '',
            'Choose an action below, or send the command directly:',
            '• /status · /health · /stats',
            '• /backup (encrypted) · /setup · /delivery (delivery changes)',
            '',
            self::HELP_TIP,
        ];
        $buttons = [
            [
                ['text' => '📊 Status', 'callback_data' => 'ops:status'],
                ['text' => '🩺 Health', 'callback_data' => 'ops:health'],
                ['text' => '📈 Stats', 'callback_data' => 'ops:stats'],
            ],
            [
                ['text' => '🔐 Backup', 'callback_data' => 'ops:backup'],
                ['text' => '⚙️ Setup', 'callback_data' => 'ops:setup'],
                ['text' => '🚚 Delivery changes', 'callback_data' => 'ops:delivery'],
            ],
            [
                ['text' => '🔄 Refresh menu', 'callback_data' => 'ops:menu'],
            ],
        ];
        $this->telegram->sendWithButtons(implode("\n", $lines), $buttons, $chatId);

        return null;
    }

    private function cmdSetup(string $args, string $chatId, string $actor, string $text): string
    {
        return "Bot setup (admin):\n"
            . "1) @BotFather /newbot — copy the token\n"
            . "2) Admin > Settings: telegram_enabled=1, telegram_bot_token=<token>\n"
            . "3) Message this bot, note your chat id (groups: -100…)\n"
            . "4) Settings: telegram_chat_id=<id>, telegram_webhook_secret=<random>\n"
            . "5) Admin > Telegram Setup: Register webhook + Send test message\n"
            . 'Confirm with /status and /health.';
    }

    // ------------------------------------------------------------------
    // Shipment creation wizard (/newshipment · /createshipment · /cancel)
    // ------------------------------------------------------------------

    /**
     * Start the interactive shipment wizard.
     *
     * Authorization: the webhook already enforces the chat allow-list; on top of
     * that this requires a mapped, active staff account (admin / super_admin /
     * officer) so the shipment is always created by a known actor. Mapping is
     * read from the optional `telegram_actor_map` setting
     * ("@username=staff@example.com" pairs), then a staff e-mail local part that
     * matches the Telegram username, then the operations-chat owner (first
     * active super admin) for single-operator installs.
     */
    private function cmdNewShipment(string $args, string $chatId, string $actor, string $text): string
    {
        $user = $this->wizardActor($actor);
        if (! $user) {
            return "⚠️ Shipment creation from Telegram needs a mapped staff account.\n"
                . 'Add telegram_actor_map=@username=staff@example.com in Admin → Settings and retry, or create the shipment in Admin → Shipments.';
        }

        $restarted = $this->wizardStateFor($chatId, $actor) !== null;
        $state = [
            'step' => 'email',
            'data' => [],
            'actor' => $actor,
            'actor_user_id' => $user->id,
        ];
        $this->putWizardState($chatId, $actor, $state);
        $this->sendWizardStep($chatId, $state);

        return $restarted ? '♻️ Restarted the shipment wizard.' : '';
    }

    private function cmdCancel(string $args, string $chatId, string $actor, string $text): string
    {
        $cancelledPrompt = $this->shipmentPromptState($chatId, $actor) !== null;
        if ($cancelledPrompt) {
            $this->forgetShipmentPrompt($chatId, $actor);
        }
        $cancelledChatReply = $this->chatReplyPromptState($chatId, $actor) !== null;
        if ($cancelledChatReply) {
            $this->forgetChatReplyPrompt($chatId, $actor);
        }
        $cancelledPin = $this->mfaPinPromptState($chatId, $actor) !== null;
        if ($cancelledPin) {
            $this->forgetMfaPinPrompt($chatId, $actor);
        }
        if ($this->wizardStateFor($chatId, $actor) === null) {
            return ($cancelledPrompt || $cancelledPin || $cancelledChatReply) ? '❌ Cancelled — nothing was posted.' : 'Nothing to cancel.';
        }
        $this->forgetWizardState($chatId, $actor);

        return '❌ Shipment creation cancelled. No shipment was created.';
    }

    private function wizardKey(string $chatId, string $actor): string
    {
        return 'telegram_shipment_wizard:' . $chatId . ':' . md5($actor);
    }

    private function wizardStateFor(string $chatId, string $actor): ?array
    {
        try {
            $state = Cache::get($this->wizardKey($chatId, $actor));
        } catch (Throwable) {
            return null;
        }

        return is_array($state) && isset($state['step']) ? $state : null;
    }

    private function putWizardState(string $chatId, string $actor, array $state): void
    {
        $state['updated_at'] = now()->toIso8601String();
        try {
            Cache::put($this->wizardKey($chatId, $actor), $state, now()->addMinutes(self::WIZARD_TTL_MINUTES));
        } catch (Throwable $e) {
            Log::warning('telegram shipment wizard cache write failed', ['error' => $this->telegram->redact($e->getMessage())]);
        }
    }

    private function forgetWizardState(string $chatId, string $actor): void
    {
        try {
            Cache::forget($this->wizardKey($chatId, $actor));
        } catch (Throwable) {
            // cache failures must never break the webhook.
        }
    }

    /** Resolve the staff User behind a Telegram actor (null = not authorized). */
    private function wizardActor(string $actor): ?User
    {
        $username = mb_strtolower(ltrim(trim($actor), '@'));

        // 1. Explicit mapping: "username=email" pairs (also usable from env config).
        $map = trim((string) Setting::getValue('telegram_actor_map', ''));
        if ($map === '') {
            $map = trim((string) (config('services.telegram.actor_map') ?: ''));
        }
        if ($map !== '') {
            foreach (preg_split('/[\s,;]+/', $map) ?: [] as $pair) {
                if (! str_contains($pair, '=')) {
                    continue;
                }
                [$key, $email] = explode('=', $pair, 2);
                if (mb_strtolower(ltrim(trim($key), '@')) === $username && $username !== '') {
                    $user = User::where('email', mb_strtolower(trim($email)))->first();

                    return ($user && $user->is_active && $user->isStaff()) ? $user : null;
                }
            }

            return null; // mapping configured but this actor is not in it
        }

        // 2. Telegram username matches a staff e-mail local part.
        if ($username !== '') {
            $user = User::whereIn('role', ['super_admin', 'admin', 'officer'])
                ->where('is_active', true)
                ->where('email', 'like', $username . '@%')
                ->first();
            if ($user) {
                return $user;
            }
        }

        // 3. Single-operator installs: the allow-listed operations chat belongs to
        //    the top active super admin (else the first active staff account).
        return User::where('role', 'super_admin')->where('is_active', true)->orderBy('id')->first()
            ?: User::where('role', 'admin')->where('is_active', true)->orderBy('id')->first()
            ?: User::where('role', 'officer')->where('is_active', true)->orderBy('id')->first();
    }

    /** @return array<int, array<int, array{text:string, callback_data:string}>> */
    private function wizardServiceButtons(): array
    {
        $buttons = [];
        $row = [];
        foreach (Service::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get() as $service) {
            $row[] = [
                'text' => mb_substr(trim($service->code . ' · ' . $service->name), 0, 60),
                'callback_data' => 'wsvc:' . $service->id,
            ];
            if (count($row) === 2) {
                $buttons[] = $row;
                $row = [];
            }
        }
        if ($row !== []) {
            $buttons[] = $row;
        }
        $buttons[] = [['text' => 'No service (manual)', 'callback_data' => 'wsvc:0']];

        return $buttons;
    }

    private function wizardPrompt(array $state): string
    {
        $step = (string) ($state['step'] ?? 'email');
        $index = array_search($step, self::WIZARD_STEPS, true);
        $number = $index === false ? 1 : $index + 1;
        $head = '🧾 New shipment — step ' . $number . '/' . count(self::WIZARD_STEPS) . ' · ';

        return match ($step) {
            'email' => $head . "customer e-mail\n\nSend the customer's e-mail address. Existing accounts are linked to the shipment; unknown addresses become a guest shipment that still receives the PDFs.\n\n" . self::WIZARD_TIP,
            'service' => $head . "service\n\nChoose the shipping service with the buttons below, type its code (e.g. PO) or /skip for no service.",
            'sender' => $head . "sender\n\nFormat: Name | Phone | Address | City | State | ZIP | Country\nExample: Acme Corp | +1 901 555 0100 | 1 FedEx Pkwy | Memphis | TN | 38120 | US\nBlank optional parts are fine. /cancel to abort.",
            'recipient' => $head . "recipient\n\nFormat: Name | Phone | Address | City | State | ZIP | Country\nExample: Joseph Mounts | +1 302 555 0142 | 131 Beaver Pond Rd | Harrington | DE | 19952 | US\nBlank optional parts are fine. /cancel to abort.",
            'package' => $head . "package\n\nFormat: weight kg | length cm | width cm | height cm | pieces\nExample: 2.5 | 30 | 20 | 10 | 1\nWeight is required; dimensions and pieces are optional (default 1 piece).",
            'value' => $head . "declared value & contents\n\nFormat: declared value USD | contents\nExample: 250 | Documents\n/skip to continue without a declared value.",
            'confirm' => $this->wizardSummary($state),
            default => $head . "customer e-mail\n\nSend the customer's e-mail address or /cancel.",
        };
    }

    private function wizardSummary(array $state): string
    {
        $data = is_array($state['data'] ?? null) ? $state['data'] : [];
        $service = ! empty($data['service_id']) ? Service::find((int) $data['service_id']) : null;
        $from = trim(implode(', ', array_filter([
            (string) ($data['sender_name'] ?? ''),
            (string) ($data['sender_address'] ?? ''),
            trim(($data['sender_city'] ?? '') . ' ' . ($data['sender_state'] ?? '') . ' ' . ($data['sender_postal'] ?? '')),
            strtoupper((string) ($data['sender_country'] ?? 'US')),
        ])));
        $to = trim(implode(', ', array_filter([
            (string) ($data['recipient_name'] ?? ''),
            (string) ($data['recipient_address'] ?? ''),
            trim(($data['recipient_city'] ?? '') . ' ' . ($data['recipient_state'] ?? '') . ' ' . ($data['recipient_postal'] ?? '')),
            strtoupper((string) ($data['recipient_country'] ?? 'US')),
        ])));
        $dims = array_filter([$data['length_cm'] ?? null, $data['width_cm'] ?? null, $data['height_cm'] ?? null], fn ($v) => $v !== null && $v !== '');
        $package = ($data['weight_kg'] ?? '—') . ' kg · ' . (int) ($data['packages'] ?? 1) . ' package(s)'
            . ($dims !== [] ? ' · ' . implode(' × ', $dims) . ' cm' : '');
        $declared = isset($data['declared_value']) && $data['declared_value'] !== null
            ? '$' . number_format((float) $data['declared_value'], 2)
            : '—';
        $contents = trim((string) ($data['contents_detail'] ?? $data['contents_type'] ?? ''));

        return implode("\n", [
            '🧾 New shipment — step 7/7 · confirm',
            '',
            'Customer: ' . (string) ($data['email'] ?? '—') . (($data['user_id'] ?? null) ? ' (account)' : ' (guest)'),
            'Service: ' . ($service?->name ?? 'manual / no service'),
            'From: ' . ($from !== '' ? $from : '—'),
            'To: ' . ($to !== '' ? $to : '—'),
            'Package: ' . $package,
            'Declared: ' . $declared . ($contents !== '' ? ' · contents: ' . $contents : ''),
            '',
            'After creation the label, receipt and tracking-summary PDFs are uploaded here and e-mailed to the customer.',
            '',
            'Tap ✅ Create shipment to confirm, or ❌ Cancel to discard.',
        ]);
    }

    private function sendWizardStep(string $chatId, array $state): void
    {
        $step = (string) ($state['step'] ?? 'email');
        if ($step === 'service') {
            $this->telegram->sendWithButtons($this->wizardPrompt($state), $this->wizardServiceButtons(), $chatId);

            return;
        }
        if ($step === 'confirm') {
            $this->telegram->sendWithButtons($this->wizardSummary($state), [[
                ['text' => '✅ Create shipment', 'callback_data' => 'wconf:create'],
                ['text' => '❌ Cancel', 'callback_data' => 'wconf:cancel'],
            ]], $chatId);

            return;
        }
        $this->telegram->send($this->wizardPrompt($state), $chatId);
    }

    /**
     * Consume a plain-text (or /skip) reply while the wizard is active.
     * Returns false when the message is a different command and should be
     * dispatched through the normal command registry.
     */
    private function handleWizardInput(array $message, string $chatId, string $actor, string $text): bool
    {
        $state = $this->wizardStateFor($chatId, $actor);
        if ($state === null) {
            return false;
        }

        $parsed = $this->parseCommand($text);
        $command = $parsed[0] ?? null;
        if ($command !== null && $command !== '/skip') {
            return false;
        }
        $isSkip = $command === '/skip';
        $input = $isSkip ? '' : trim($text);
        $step = (string) ($state['step'] ?? 'email');
        $data = is_array($state['data'] ?? null) ? $state['data'] : [];
        $advance = function (string $nextStep) use (&$state, $chatId, $actor): void {
            $state['step'] = $nextStep;
            $this->putWizardState($chatId, $actor, $state);
            $this->sendWizardStep($chatId, $state);
        };

        if ($step === 'email') {
            if ($isSkip) {
                $this->telegram->send('An e-mail address is required so the customer receives the documents. Send a valid e-mail or /cancel.', $chatId);

                return true;
            }
            $email = mb_strtolower($input);
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->telegram->send("That doesn't look like an e-mail address. Please send a valid one (e.g. name@example.com) or /cancel.", $chatId);

                return true;
            }
            $user = User::where('email', $email)->first();
            $data['email'] = $email;
            $data['user_id'] = $user?->id;
            $data['customer_name'] = $user?->name;
            if ($user) {
                $data['sender_name'] = $data['sender_name'] ?? $user->name;
                $data['sender_phone'] = $data['sender_phone'] ?? $user->phone;
                $data['sender_email'] = $user->email;
            } else {
                $data['sender_email'] = $email;
            }
            $state['data'] = $data;
            $advance('service');

            return true;
        }

        if ($step === 'service') {
            if ($isSkip || $input === '') {
                $data['service_id'] = null;
                $state['data'] = $data;
                $advance('sender');

                return true;
            }
            $service = $this->resolveWizardService($input);
            if (! $service) {
                $this->telegram->sendWithButtons(
                    'I could not match "' . mb_substr($input, 0, 40) . '" to an active service. Choose one below, type a code (e.g. PO) or /skip.',
                    $this->wizardServiceButtons(),
                    $chatId
                );

                return true;
            }
            $data['service_id'] = $service->id;
            $data['service_name'] = $service->name;
            $state['data'] = $data;
            $advance('sender');

            return true;
        }

        if ($step === 'sender' || $step === 'recipient') {
            if ($isSkip) {
                $this->telegram->send(ucfirst($step) . ' name is required. Send: Name | Phone | Address | City | State | ZIP | Country', $chatId);

                return true;
            }
            $parts = $this->wizardParts($input);
            $name = (string) ($parts[0] ?? '');
            if ($name === '' || mb_strlen($name) > 255) {
                $this->telegram->send(ucfirst($step) . ' name is required. Format: Name | Phone | Address | City | State | ZIP | Country', $chatId);

                return true;
            }
            $country = strtoupper(trim((string) ($parts[6] ?? '')));
            if (! preg_match('/^[A-Z]{2}$/', $country)) {
                $country = 'US';
            }
            $prefix = $step;
            $data[$prefix . '_name'] = mb_substr($name, 0, 255);
            $data[$prefix . '_phone'] = $this->wizardNullable((string) ($parts[1] ?? ''), 30) ?: ($data[$prefix . '_phone'] ?? null);
            $data[$prefix . '_address'] = $this->wizardNullable((string) ($parts[2] ?? ''), 255);
            $data[$prefix . '_city'] = $this->wizardNullable((string) ($parts[3] ?? ''), 100);
            $data[$prefix . '_state'] = $this->wizardNullable((string) ($parts[4] ?? ''), 50);
            $data[$prefix . '_postal'] = $this->wizardNullable((string) ($parts[5] ?? ''), 20);
            $data[$prefix . '_country'] = $country;
            $state['data'] = $data;
            $advance($step === 'sender' ? 'recipient' : 'package');

            return true;
        }

        if ($step === 'package') {
            $parts = $this->wizardParts($input);
            $weight = trim((string) ($parts[0] ?? ''));
            if ($isSkip || $weight === '' || ! is_numeric($weight) || (float) $weight <= 0) {
                $this->telegram->send('Weight is required (kg, greater than 0). Format: weight | length | width | height | pieces — e.g. 2.5 | 30 | 20 | 10 | 1', $chatId);

                return true;
            }
            $dimensions = [];
            foreach ([1, 2, 3] as $index) {
                $raw = trim((string) ($parts[$index] ?? ''));
                if ($raw === '') {
                    $dimensions[] = null;
                    continue;
                }
                if (! is_numeric($raw) || (float) $raw <= 0) {
                    $this->telegram->send('Dimensions must be positive numbers in cm (or left blank). Format: weight | length | width | height | pieces — e.g. 2.5 | 30 | 20 | 10 | 1', $chatId);

                    return true;
                }
                $dimensions[] = round((float) $raw, 2);
            }
            $pieces = (int) ($parts[4] ?? '');
            $data['weight_kg'] = round((float) $weight, 2);
            $data['length_cm'] = $dimensions[0] ?? null;
            $data['width_cm'] = $dimensions[1] ?? null;
            $data['height_cm'] = $dimensions[2] ?? null;
            $data['packages'] = $pieces > 0 ? min($pieces, 100) : 1;
            $state['data'] = $data;
            $advance('value');

            return true;
        }

        if ($step === 'value') {
            if ($isSkip || $input === '') {
                $data['declared_value'] = null;
                $data['contents_type'] = null;
                $data['contents_detail'] = null;
                $state['data'] = $data;
                $advance('confirm');

                return true;
            }
            $parts = $this->wizardParts($input);
            $declared = trim((string) ($parts[0] ?? ''));
            if ($declared !== '' && (! is_numeric($declared) || (float) $declared < 0)) {
                $this->telegram->send('Declared value must be a number (USD, 0 or more). Format: declared value | contents — e.g. 250 | Documents, or /skip.', $chatId);

                return true;
            }
            $contents = trim(implode(' | ', array_slice($parts, 1)));
            $data['declared_value'] = $declared === '' ? null : round((float) $declared, 2);
            if ($contents === '') {
                $data['contents_type'] = null;
                $data['contents_detail'] = null;
            } else {
                $normalized = mb_strtolower(preg_replace('/\s+/', ' ', $contents) ?? $contents);
                $match = null;
                foreach (self::WIZARD_CONTENT_TYPES as $type) {
                    if ($normalized === $type || $normalized === str_replace('_', ' ', $type)) {
                        $match = $type;
                        break;
                    }
                }
                $data['contents_type'] = $match ?? 'other';
                $data['contents_detail'] = ($match === null || $match === 'other') ? mb_substr($contents, 0, 255) : null;
            }
            $state['data'] = $data;
            $advance('confirm');

            return true;
        }

        if ($step === 'confirm') {
            $response = mb_strtolower(trim($text));
            if ($isSkip) {
                $this->telegram->sendWithButtons('Tap ✅ Create shipment to create it, or ❌ Cancel to discard.', [[
                    ['text' => '✅ Create shipment', 'callback_data' => 'wconf:create'],
                    ['text' => '❌ Cancel', 'callback_data' => 'wconf:cancel'],
                ]], $chatId);

                return true;
            }
            if (in_array($response, ['create', 'confirm', 'yes', 'ok'], true)) {
                $this->confirmWizardCreate($state, $chatId, $actor, 0);

                return true;
            }
            if (in_array($response, ['cancel', 'no'], true)) {
                $this->forgetWizardState($chatId, $actor);
                $this->telegram->send('❌ Shipment creation cancelled. No shipment was created.', $chatId);

                return true;
            }
            $this->telegram->sendWithButtons('Tap ✅ Create shipment to create it, or ❌ Cancel to discard.', [[
                ['text' => '✅ Create shipment', 'callback_data' => 'wconf:create'],
                ['text' => '❌ Cancel', 'callback_data' => 'wconf:cancel'],
            ]], $chatId);

            return true;
        }

        return false;
    }

    private function resolveWizardService(string $input): ?Service
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        if (ctype_digit($input)) {
            return Service::where('is_active', true)->find((int) $input);
        }
        $code = strtoupper($input);
        $service = Service::where('is_active', true)->where('code', $code)->first();
        if ($service) {
            return $service;
        }
        $service = Service::where('is_active', true)->whereRaw('LOWER(name) = ?', [mb_strtolower($input)])->first();

        return $service ?: Service::where('is_active', true)->where('name', 'like', '%' . $input . '%')->first();
    }

    /** @return string[] pipe-separated fields, trimmed */
    private function wizardParts(string $input): array
    {
        return array_map(fn ($part) => trim((string) $part), explode('|', $input));
    }

    private function wizardNullable(string $value, int $max): ?string
    {
        $value = trim((string) preg_replace('/\s+/', ' ', $value));
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }

    private function cbWizardService(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $state = $this->wizardStateFor($chatId, $actor);
        if ($state === null) {
            $this->telegram->answerCallback($callbackId, 'No active shipment wizard — send /newshipment.');

            return;
        }
        if (($state['step'] ?? '') !== 'service') {
            $this->telegram->answerCallback($callbackId, 'Service already chosen — continue the current step.');

            return;
        }

        $serviceId = (int) ($parts[1] ?? 0);
        $service = $serviceId > 0 ? Service::where('is_active', true)->find($serviceId) : null;
        if ($serviceId > 0 && ! $service) {
            $this->telegram->answerCallback($callbackId, 'That service is no longer available.');

            return;
        }

        $data = is_array($state['data'] ?? null) ? $state['data'] : [];
        $data['service_id'] = $service?->id;
        if ($service) {
            $data['service_name'] = $service->name;
        }
        $state['data'] = $data;
        $state['step'] = 'sender';
        $this->putWizardState($chatId, $actor, $state);

        $this->telegram->answerCallback($callbackId, $service ? 'Service selected: ' . $service->name : 'No service selected.');
        $this->telegram->editMessage($chatId, $messageId, '✅ Service: ' . ($service?->name ?? 'none (manual)'), ['inline_keyboard' => []]);
        $this->sendWizardStep($chatId, $state);
    }

    private function cbWizardConfirm(array $parts, string $chatId, int $messageId, string $callbackId, string $actor): void
    {
        $verb = mb_strtolower((string) ($parts[1] ?? ''));
        $state = $this->wizardStateFor($chatId, $actor);
        if ($state === null) {
            $this->telegram->answerCallback($callbackId, 'This wizard expired — send /newshipment to start again.');

            return;
        }
        if (($state['step'] ?? '') !== 'confirm') {
            $this->telegram->answerCallback($callbackId, 'Finish the current step first.');

            return;
        }

        if ($verb === 'cancel') {
            $this->forgetWizardState($chatId, $actor);
            $this->telegram->answerCallback($callbackId, 'Cancelled.');
            $this->telegram->editMessage($chatId, $messageId, '❌ Shipment creation cancelled. No shipment was created.', ['inline_keyboard' => []]);

            return;
        }

        $this->telegram->answerCallback($callbackId, 'Creating shipment…', true);
        $this->telegram->editMessage($chatId, $messageId, '⏳ Creating the shipment and generating label, receipt and tracking summary…', ['inline_keyboard' => []]);
        $this->confirmWizardCreate($state, $chatId, $actor, $messageId);
    }

    private function confirmWizardCreate(array $state, string $chatId, string $actor, int $messageId): void
    {
        $result = $this->createShipmentFromWizard($state, $chatId, $actor);

        if ($result['ok']) {
            // Edit the confirmation card to a short marker (best effort) and send
            // the detailed success message as a fresh message so it is never lost
            // if the original card was scrolled away or deleted.
            if ($messageId > 0) {
                $this->telegram->editMessage($chatId, $messageId, '✅ Shipment created — details in the message below.');
            }
            $this->telegram->send($result['message'], $chatId);

            return;
        }

        if ($messageId > 0) {
            $this->telegram->editMessage($chatId, $messageId, $result['message']);
        } else {
            $this->telegram->send($result['message'], $chatId);
        }
    }

    /**
     * Create the shipment via ShipmentService::createShipment (admin actor),
     * audit it, push the three PDFs to Telegram and e-mail them to the customer.
     *
     * @return array{ok:bool, message:string, shipment?:Shipment}
     */
    private function createShipmentFromWizard(array $state, string $chatId, string $actor): array
    {
        $data = is_array($state['data'] ?? null) ? $state['data'] : [];
        $actorUser = User::find((int) ($state['actor_user_id'] ?? 0));
        if (! $actorUser || ! $actorUser->is_active || ! $actorUser->isStaff()) {
            return [
                'ok' => false,
                'message' => '⚠️ Your linked staff account is no longer active. Update telegram_actor_map and restart with /newshipment.',
            ];
        }

        $owner = ! empty($data['user_id']) ? User::find((int) $data['user_id']) : null;
        $service = ! empty($data['service_id']) ? Service::where('is_active', true)->find((int) $data['service_id']) : null;
        $isGuest = $owner === null;

        $payload = [
            'sender_name' => (string) ($data['sender_name'] ?? ''),
            'sender_phone' => $data['sender_phone'] ?? null,
            'sender_address' => $data['sender_address'] ?? null,
            'sender_city' => $data['sender_city'] ?? null,
            'sender_state' => $data['sender_state'] ?? null,
            'sender_postal' => $data['sender_postal'] ?? null,
            'sender_country' => $data['sender_country'] ?? 'US',
            'sender_email' => $data['sender_email'] ?? $data['email'] ?? null,
            'recipient_name' => (string) ($data['recipient_name'] ?? ''),
            'recipient_phone' => $data['recipient_phone'] ?? null,
            'recipient_address' => $data['recipient_address'] ?? null,
            'recipient_city' => $data['recipient_city'] ?? null,
            'recipient_state' => $data['recipient_state'] ?? null,
            'recipient_postal' => $data['recipient_postal'] ?? null,
            'recipient_country' => $data['recipient_country'] ?? 'US',
            'weight_kg' => (float) ($data['weight_kg'] ?? 0),
            'length_cm' => $data['length_cm'] ?? null,
            'width_cm' => $data['width_cm'] ?? null,
            'height_cm' => $data['height_cm'] ?? null,
            'packages' => (int) ($data['packages'] ?? 1),
            'declared_value' => $data['declared_value'] ?? null,
            'contents_type' => $data['contents_type'] ?? null,
            'contents_detail' => $data['contents_detail'] ?? null,
            'notes' => 'Created from Telegram by ' . $actor,
        ];
        if ($isGuest) {
            $payload['guest_name'] = $data['sender_name'] ?? $data['customer_name'] ?? null;
            $payload['guest_email'] = $data['email'] ?? null;
            $payload['guest_phone'] = $data['sender_phone'] ?? null;
        }

        try {
            $shipment = ShipmentService::createShipment(
                $payload,
                $owner,
                $actorUser->isOfficer() ? $actorUser : null,
                $service,
                $actorUser
            );
        } catch (Throwable $e) {
            Log::error('telegram shipment wizard creation failed', ['error' => $this->telegram->redact($e->getMessage())]);

            return [
                'ok' => false,
                'message' => "⚠️ The shipment could not be created — nothing was charged.\n"
                    . 'Reason: ' . Str::limit($this->telegram->redact($e->getMessage()), 180) . "\n"
                    . 'Tap ✅ Create shipment to retry, or /cancel.',
            ];
        }

        AuditLog::record('shipment.created_telegram', $shipment, [
            'tracking_number' => $shipment->tracking_number,
            'by' => $actor,
            'actor_user_id' => $actorUser->id,
            'chat_id' => $chatId,
            'customer_email' => $data['email'] ?? null,
            'service_id' => $service?->id,
            'guest' => $isGuest,
        ]);

        try {
            ShipmentService::notifyCreated($shipment);
        } catch (Throwable) {
            // notification fan-out is best-effort by design.
        }

        $sent = 0;
        try {
            $sent = $this->documents->sendToTelegram($shipment, $chatId);
        } catch (Throwable $e) {
            Log::warning('telegram shipment documents failed', ['error' => $this->telegram->redact($e->getMessage())]);
        }

        $emailed = null;
        try {
            $emailed = $this->documents->emailDocuments($shipment);
        } catch (Throwable $e) {
            Log::warning('telegram shipment customer e-mail failed', ['error' => $this->telegram->redact($e->getMessage())]);
        }

        $this->forgetWizardState($chatId, $actor);

        return [
            'ok' => true,
            'shipment' => $shipment,
            'message' => implode("\n", [
                '✅ Shipment created',
                'Tracking number: ' . $shipment->tracking_number,
                'Service: ' . ($service?->name ?? 'manual / no service'),
                'Customer: ' . ($data['email'] ?? '—') . ($isGuest ? ' (guest)' : ' (account)'),
                'Route: ' . $shipment->routeSummary(),
                'Documents uploaded to this chat: ' . $sent . '/3',
                'Documents e-mailed to customer: ' . ($emailed ?: 'no e-mail on file'),
                'Admin: ' . url('/portal/admin/shipments/' . $shipment->getKey()),
            ]),
        ];
    }

    // ------------------------------------------------------------------
    // Reply-based approvals + card helpers
    // ------------------------------------------------------------------

    /**
     * Accept plain-language approvals typed in the chat: "approve 12",
     * "reject 12 duplicate request" or a bare "approve"/"reject" (which gets a
     * short hint instead of silence). Replies to a card are handled first.
     */
    private function handlePlainApproval(string $text, string $chatId, string $actor): bool
    {
        if (!preg_match('/^(approve|reject)\b(.*)$/is', trim($text), $matches)) {
            return false;
        }
        $verb = mb_strtolower($matches[1]);
        $rest = trim((string) ($matches[2] ?? ''));

        // A bare "approve"/"reject" mid-wizard still belongs to the wizard flow.
        if ($rest === '' && $this->wizardStateFor($chatId, $actor) !== null) {
            return false;
        }

        // Only treat the message as an approval instruction when it is the bare
        // word or names a number; ordinary chat text ("approve the plan") is left alone.
        if ($rest !== '' && !preg_match('/^#?\d/', $rest)) {
            return false;
        }

        if (!preg_match('/^#?(\d+)(?:\s+(.*))?$/s', $rest, $parts)) {
            $this->telegram->send(
                "Which approval would you like to {$verb}? Send the number shown in /pending, e.g. /{$verb} 12.",
                $chatId
            );

            return true;
        }

        $pendingId = (int) $parts[1];
        $reason = trim((string) ($parts[2] ?? ''));
        $pending = PendingAction::find($pendingId);
        if (!$pending) {
            $this->telegram->send("I couldn't find approval #{$pendingId}. Send /pending to see what is waiting.", $chatId);

            return true;
        }

        $result = $verb === 'reject'
            ? $this->approvals->reject($pending, $actor, $reason !== '' ? $reason : 'Rejected by reply')
            : $this->approvals->execute($pending, $actor);
        $this->telegram->send(($result['ok'] ? '✅ ' : '⚠️ ') . $result['message'], $chatId);
        $this->updateApprovalCard($pending, $chatId, $actor, $result);

        return true;
    }

    private function handleReplyToApproval(array $message, string $chatId, string $actor, string $text): bool
    {
        $replyTo = $message['reply_to_message']['message_id'] ?? null;
        if (!$replyTo) {
            return false;
        }
        $pending = PendingAction::where('telegram_message_id', (int) $replyTo)->where('status', 'pending')->first();
        if (!$pending) {
            return false;
        }

        $lower = mb_strtolower(trim($text));
        $approve = in_array($lower, ['approve', 'confirm', 'yes', 'ok', 'y'], true);
        $reject = in_array($lower, ['reject', 'cancel', 'no', 'n'], true)
            || str_starts_with($lower, 'reject ')
            || str_starts_with($lower, 'cancel ');

        if ($approve || $reject) {
            $reason = 'Rejected by reply';
            if ($reject && str_starts_with($lower, 'reject ')) {
                $reason = trim(substr($text, 7)) ?: $reason;
            }
            $result = $reject
                ? $this->approvals->reject($pending, $actor, $reason)
                : $this->approvals->execute($pending, $actor);
            $this->telegram->send(($result['ok'] ? '✅ ' : '⚠️ ') . $result['message'], $chatId);
            $this->updateApprovalCard($pending, $chatId, $actor, $result);

            return true;
        }

        if ($pending->action === 'ticket_reply') {
            $payload = is_array($pending->payload) ? $pending->payload : [];
            $payload['text'] = $text;
            $pending->forceFill(['payload' => $payload])->save();
            $result = $this->approvals->execute($pending, $actor);
            $this->telegram->send(($result['ok'] ? '✅ ' : '⚠️ ') . $result['message'], $chatId);

            return true;
        }

        return false;
    }

    private function updateApprovalCard(PendingAction $pending, string $chatId, string $actor, array $result): void
    {
        if (!$pending->telegram_message_id) {
            return;
        }
        $pending->refresh();
        $state = $pending->status === 'done' ? 'approved' : ($pending->status === 'rejected' ? 'rejected' : 'not executed');
        $this->telegram->editMessage(
            $chatId,
            (int) $pending->telegram_message_id,
            "Approval #{$pending->id} {$state} by {$actor}.\n" . Str::limit($result['message'] ?? '', 1200)
        );
    }

    private function pendingActionLabel(PendingAction $pending): string
    {
        $action = (string) $pending->action;

        return self::ACTION_LABELS[$action] ?? ucfirst(str_replace('_', ' ', $action));
    }

    private function friendlySubject(PendingAction $pending): string
    {
        if (!$pending->subject_type) {
            return 'No linked record';
        }
        $class = class_basename((string) $pending->subject_type);
        $label = self::SUBJECT_LABELS[$class] ?? trim((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $class));

        return $label . ($pending->subject_id !== null ? ' #' . $pending->subject_id : '');
    }

    private function featureLabel(string $feature): string
    {
        return self::FEATURE_LABELS[$feature] ?? trim(str_replace('_', ' ', $feature));
    }

    private function pendingCardText(PendingAction $pending): string
    {
        $payload = is_array($pending->payload) ? $pending->payload : [];
        $lines = ["Approval #{$pending->id} — {$this->pendingActionLabel($pending)}"];
        if ($pending->subject_type) {
            $lines[] = 'About: ' . $this->friendlySubject($pending);
        }
        $summary = $this->payloadSummary($payload);
        if ($summary !== '') {
            $lines[] = 'Details: ' . $summary;
        }
        $lines[] = $pending->isExpired()
            ? '⚠️ This request has expired — it can no longer be approved.'
            : 'Expires: ' . ($pending->expires_at?->format('Y-m-d H:i') ?? 'never');
        $lines[] = 'Tap ✅ Approve or ❌ Reject below, or reply to this card.';

        return implode("\n", $lines);
    }

    private function claimCardText(Claim $claim): string
    {
        return "Claim CL-{$claim->id} [{$claim->status}] {$claim->subject}\n"
            . ($claim->tracking_number ? "Tracking: {$claim->tracking_number}\n" : '')
            . ($claim->amount ? 'Amount: $' . number_format((float) $claim->amount, 2) . "\n" : '')
            . 'Customer: ' . ($claim->user?->name ?? 'Guest') . "\n"
            . mb_substr((string) $claim->description, 0, 300);
    }

    /** Safe payload summary for chat cards: plain labels, never secrets/card data. */
    private function payloadSummary(array $payload): string
    {
        $labels = [
            'key' => 'Feature',
            'value' => 'Set to',
            'requested_by' => 'Requested by',
            'payment_id' => 'Payment',
            'shipment_id' => 'Shipment',
            'claim_id' => 'Claim',
            'payout_id' => 'Payout',
            'ticket_id' => 'Ticket',
            'email' => 'Account',
            'decision' => 'Decision',
            'text' => 'Message',
        ];
        $parts = [];
        foreach ($payload as $key => $value) {
            $key = (string) $key;
            if (preg_match('/pass|pin|otp|secret|token|card|pan|cvv|cvc|encrypted|authoriz|cookie|hash/i', $key)) {
                continue;
            }
            if (is_bool($value)) {
                $value = $key === 'value' ? ($value ? 'on' : 'off') : ($value ? 'yes' : 'no');
            } elseif (is_array($value)) {
                $value = implode(', ', array_map(static fn ($item) => is_scalar($item) ? (string) $item : '…', array_slice($value, 0, 5)));
            }
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            if ($key === 'key') {
                $value = $this->featureLabel($value);
            }
            $label = $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
            $parts[] = $label . ': ' . mb_substr($value, 0, 80);
            if (count($parts) >= 6) {
                break;
            }
        }

        return implode(' · ', $parts);
    }

    // ------------------------------------------------------------------
    // Parsing helpers
    // ------------------------------------------------------------------

    /** @return array{0:string,1:string}|null */
    private function parseCommand(string $text): ?array
    {
        if (!preg_match('/^\/([A-Za-z0-9_]+)(?:@[A-Za-z0-9_]+)?(?:\s+(.*))?$/s', $text, $matches)) {
            return null;
        }

        return ['/' . mb_strtolower($matches[1]), trim((string) ($matches[2] ?? ''))];
    }

    /** @return array{0:string,1:string} first token + remainder */
    private function splitArgs(string $args): array
    {
        $args = trim($args);
        if ($args === '') {
            return ['', ''];
        }
        $parts = preg_split('/\s+/', $args, 2) ?: [$args, ''];

        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    private function chatId(array $chat): string
    {
        return $this->telegram->normalizeChatId((string) ($chat['id'] ?? ''));
    }

    private function actorName(array $from): string
    {
        $username = trim((string) ($from['username'] ?? ''));
        if ($username !== '') {
            return '@' . $username;
        }
        $name = trim(((string) ($from['first_name'] ?? '')) . ' ' . ((string) ($from['last_name'] ?? '')));
        if ($name !== '') {
            return $name;
        }
        $id = $from['id'] ?? null;

        return $id !== null ? 'tg:' . $id : 'unknown';
    }

    private function updateType(array $update): string
    {
        foreach (['message', 'callback_query', 'edited_message', 'channel_post', 'inline_query', 'poll', 'my_chat_member'] as $type) {
            if (isset($update[$type])) {
                return $type;
            }
        }

        return 'unknown';
    }

    private function updateChatId(array $update): ?string
    {
        $source = $update['message'] ?? $update['callback_query'] ?? $update['edited_message'] ?? null;
        if (!is_array($source)) {
            return null;
        }
        $chatId = $this->chatId($source['chat'] ?? []);

        return $chatId !== '' ? $chatId : null;
    }

    /** Transient infra failures get an HTTP 5xx so Telegram retries. */
    private function isTransientFailure(Throwable $e): bool
    {
        return $e instanceof QueryException
            || $e instanceof \PDOException
            || $e instanceof ConnectionException;
    }

    // ------------------------------------------------------------------
    // Help, welcome, usage and typo hints
    // ------------------------------------------------------------------

    /**
     * Usage line with a concrete example, shown when a command is missing an
     * argument. Example: "Usage: /shipment 281397569145".
     */
    private function usage(string $command): string
    {
        $examples = [
            '/approve' => '/approve 12 — 12 is the approval number from /pending or the alert',
            '/reject' => '/reject 12 [reason] — e.g. /reject 12 duplicate request',
            '/broadcast' => '/broadcast Office closes at 5pm today.',
            '/reply' => '/reply 42 We are checking this now.',
            '/shipment' => '/shipment 281397569145',
            '/note' => '/note 281397569145 Left at front door',
            '/photo' => '/photo 281397569145 — then send the photo',
            '/podphoto' => '/podphoto 281397569145 — then send the POD photo',
            '/track' => '/track 281397569145',
            '/search' => '/search Memphis',
            '/users' => '/users name@example.com',
            '/suspend' => '/suspend name@example.com',
            '/activate' => '/activate name@example.com',
            '/deleteuser' => '/deleteuser name@example.com',
            '/claim' => '/claim CL-12',
            '/approveclaim' => '/approveclaim CL-12',
            '/rejectclaim' => '/rejectclaim CL-12',
            '/addlocation' => '/addlocation MEM | Memphis Hub | 1 FedEx Pkwy | Memphis | TN | 38120',
            '/modellocation' => '/modellocation MEM | Memphis Hub | 1 FedEx Pkwy | Memphis | TN | 38120',
            '/dellocation' => '/dellocation MEM',
            '/toggle' => '/toggle guest_shipping on',
            '/chat' => '/chat 12 — 12 is the chat number from /chats or the alert',
            '/replychat' => '/replychat 12 We are checking this now.',
            '/invalidate' => '/invalidate 281397569145 duplicate label',
            '/restore' => '/restore 281397569145',
        ];

        return 'Usage: ' . ($examples[$command] ?? $command);
    }

    /**
     * Friendly reply for an unknown or malformed command: closest matching
     * commands, /help, a few quick examples and a one-line tip.
     */
    private function unknownCommandText(string $command): string
    {
        $command = mb_strtolower(trim($command));
        $token = strtok($command, " \t\n\r") ?: $command;
        $tail = "Send /help for the full list, or try /status, /pending or /shipment 281397569145.\n"
            . 'Tip: commands use the numbers shown in alerts, e.g. /approve 12.';

        if (!preg_match('/^\/[a-z0-9_]+$/', $token)) {
            // Malformed slash text ("/", "/shipment!"): guess from the leading word.
            $guess = preg_replace('/[^a-z0-9_\/]/', '', $token) ?? '';
            $suggestions = preg_match('/^\/[a-z0-9_]+$/', $guess) ? $this->closestCommands($guess) : [];
            $lead = $suggestions !== []
                ? "🤔 That doesn't look like a command I know. Did you mean " . implode(' or ', $suggestions) . '?'
                : "🤔 That doesn't look like a command I know.";

            return $lead . "\n\n" . $tail;
        }

        $suggestions = $this->closestCommands($token);
        $lead = $suggestions !== []
            ? "🤔 I don't know {$token}. Did you mean " . implode(' or ', $suggestions) . '?'
            : "🤔 I don't know {$token} yet.";

        return $lead . "\n\n" . $tail;
    }

    /** @return string[] up to three registered commands closest to a typo */
    private function closestCommands(string $command): array
    {
        $scored = [];
        foreach (array_keys(self::COMMANDS) as $candidate) {
            $distance = levenshtein($command, $candidate);
            if ($distance <= 2 || str_starts_with($candidate, $command) || str_starts_with($command, $candidate)) {
                $scored[$candidate] = $distance;
            }
        }
        asort($scored);

        return array_slice(array_keys($scored), 0, 3);
    }

    /** Friendly /start greeting: what the bot is, a few useful commands, pointer to /help. */
    private function startText(string $actor): string
    {
        return implode("\n", [
            "👋 Hi {$actor} — welcome to the FedEx operations bot.",
            '',
            'I can check how things are going, show approvals waiting for you, and help you create shipments right here in Telegram.',
            '',
            'Start with these:',
            '• /pending — see what is waiting for approval',
            '• /status — quick bot and operations check',
            '• /newshipment — create a shipment step by step',
            '• /shipment 281397569145 — look up a shipment',
            '• /shipments — the 10 newest shipments, with status buttons',
            '',
            'Tap a menu button below anytime, or send /menu to show them again.',
            'Send /help anytime for the full list, grouped by what you need.',
        ]);
    }

    /** /menu — short pointer to the persistent reply keyboard and what it does. */
    private function menuText(): string
    {
        return implode("\n", [
            '📋 Menu — tap a button below to get started.',
            '',
            '• 📦 Shipments — the 10 newest shipments; open one or change its status',
            '• 🔍 Track a package — send a tracking number, or just type it on its own',
            '• ⏳ Pending approvals — approve or reject with buttons',
            '• 📝 Claims · 💳 Payments · 👥 Users · 📍 Locations · 🚚 Delivery changes',
            '• 🛠 Ops — status, health, stats, backup, setup and delivery buttons',
            '• 💬 Support chats — /chats lists recent customer chats; /chat <id> reads one; /replychat <id> <text> replies',
            '• 🚫 Invalidate — /invalidate <tracking> [reason] (or /void); /restore <tracking> undoes it',
            '',
            'The menu stays at the bottom of the chat. Send /help for the full command list.',
        ]);
    }

    /** Complete /help guide: short lines, grouped by purpose, one example per group. */
    private function helpText(): string
    {
        return implode("\n", [
            "🤖 FedEx ops bot — commands:",
            'Tap a menu button or send a command; ids come from alerts or /pending.',
            '',
            'Menu',
            '• /menu — show the menu buttons again',
            'Example: /menu',
            '',
            'Quick checks',
            '• /status — bot, webhook and today\'s activity',
            '• /health — database, cache and storage checks',
            '• /stats — shipments, tickets, exceptions and tracking pool',
            '• /pool — tracking numbers left',
            'Example: /status',
            '',
            'Approvals',
            '• /pending — approvals waiting (cards with buttons)',
            '• /approve <id> — approve one, e.g. /approve 12',
            '• /reject <id> [reason] — reject one, e.g. /reject 12 duplicate request',
            'Tap ✅ Approve or ❌ Reject on the card, reply "approve" / "reject", or send "approve 12".',
            'Example: /pending',
            '',
            'Claims',
            '• /claims — open claims, with approve/reject buttons',
            '• /claim CL-<id> — one claim in detail, e.g. /claim CL-12',
            '• /approveclaim CL-<id> · /rejectclaim CL-<id> — decide a claim',
            'Example: /claims',
            '',
            'Shipments',
            '• /newshipment — step-by-step creation wizard',
            '  Tip: send /cancel at any time to stop; nothing is created.',
            '• /shipments — 10 newest, with status buttons',
            '• /shipment <tracking> — full details + status buttons, e.g. /shipment 281397569145',
            '• /track <tracking> — latest events; a bare number works too',
            '• /search <text> — find shipments by tracking, sender or recipient name',
            '• Status: "status 281397569145 delivered" / "mark 281397569145 delivered"; Replying to a shipment message works too.',
            '• /note <tracking> <text> — customer-visible note (no text = prompted; 📝/📷/📦 buttons too)',
            '• /photo · /podphoto <tracking> — then send the photo (POD = delivered)',
            'Example: /shipment 281397569145',
            '',
            'Support chat',
            '• /chats — recent customer chats with Open buttons',
            '• /chat <id> — read a chat and its messages, e.g. /chat 12',
            '• /replychat <id> <text> — reply, e.g. /replychat 12 We are on it. (/chatreply too)',
            '• New customer messages alert this chat.',
            '',
            'Invalidating shipments',
            '• /invalidate <tracking> [reason] — e.g. /invalidate 281397569145 duplicate label',
            '• /void <tracking> [reason] — same as /invalidate',
            '• /restore <tracking> — restore an invalidated shipment',
            '',
            'Delivery changes',
            '• /delivery — pending requests with ✅ Approve / ❌ Decline buttons',
            '• /delivery <id> — one request in detail, e.g. /delivery 12',
            'Example: /delivery',
            '',
            'People',
            '• /users — newest accounts; /users <email> — account details, e.g. /users name@example.com',
            '• /suspend <email> — block sign-in · /activate <email> — restore sign-in',
            '• /deleteuser <email> — permanent deletion (needs approval)',
            'Example: /users name@example.com',
            '',
            'Sign-in security (MFA)',
            '• /mfa [email] — MFA status/buttons · /setpin <email> — reply PIN (hashed)',
            '• /mfa off <email> [hours] · /mfa global off [hours]|on — suspensions',
            '',
            'Payments & staff',
            '• /payments — card payments waiting for a manual charge',
            '• /staff — who is clocked in, plus pending staff payouts',
            'Example: /staff',
            '',
            'Locations',
            '• /locations — drop-off locations and their codes',
            '• /addlocation CODE | Name | Address | City | ST | ZIP — add/update',
            '• /modellocation CODE | Name | Address | City | ST | ZIP — edit one',
            '• /dellocation CODE — delete a location, e.g. /dellocation MEM',
            'Example: /locations',
            '',
            'Ops',
            '• /ops — buttons: status, health, stats, backup, setup, delivery',
            '• /backup — encrypted backup only; the password stays on Admin → Backups',
            '• /broadcast <text> — message every ops chat.',
            '• /reply <ticket_id> <text> — answer a support ticket, e.g. /reply 42 We are on it.',
            '• /toggle <feature> [on|off] — feature switch (needs approval)',
            '• /setup — step-by-step bot setup',
            '• /test — send a test alert to this chat',
            'Example: /setup',
            '',
            'Tips',
            '• Approval cards take buttons or replies.',
            '• /cancel stops wizard/prompts.',
            '• Secrets are never sent here.',
        ]);
    }

    /** Public helper kept for other controllers (shipment hold/COD release approvals). */
    public static function requestApproval(string $action, ?string $subjectType, ?int $subjectId, array $payload, string $prompt): ?PendingAction
    {
        return app(TelegramApprovalService::class)->request($action, $subjectType, $subjectId, $payload, $prompt);
    }
}
