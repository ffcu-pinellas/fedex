<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Persistent two-way customer support chat.
 *
 * Conversations are identified publicly by an unguessable uuid token kept in
 * localStorage (sent with every request), a cookie and the session; signed-in
 * customers also fall back to their latest conversation. Customer messages and
 * staff replies live in support_messages and are exchanged by polling.
 */
class SupportChatService
{
    public const COOKIE = 'fedex_support_chat';

    public const SESSION_KEY = 'support_chat_token';

    public const MAX_MESSAGE_LENGTH = 2000;

    public function __construct(private SupportNotifier $notifier) {}

    /** Resolve the visitor's conversation (token → session/cookie → signed-in user's latest). */
    public function resolve(Request $request, ?string $token = null): ?SupportConversation
    {
        $candidates = [];
        if (is_string($token) && trim($token) !== '') {
            $candidates[] = trim($token);
        }
        $requestToken = trim((string) $request->input('token', ''));
        if ($requestToken !== '') {
            $candidates[] = $requestToken;
        }
        $cookie = trim((string) $request->cookie(self::COOKIE, ''));
        if ($cookie !== '') {
            $candidates[] = $cookie;
        }
        if ($request->hasSession()) {
            $sessionToken = trim((string) $request->session()->get(self::SESSION_KEY, ''));
            if ($sessionToken !== '') {
                $candidates[] = $sessionToken;
            }
        }

        $user = $request->user();
        foreach (array_unique($candidates) as $candidate) {
            if (! Str::isUuid($candidate)) {
                continue;
            }
            $conversation = SupportConversation::where('token', $candidate)->first();
            if (! $conversation) {
                continue;
            }
            // A signed-in customer may only open their own conversation. Guest
            // threads are bearer-token based (the uuid is unguessable).
            if ($conversation->user_id && $user && (int) $conversation->user_id !== (int) $user->id) {
                continue;
            }
            $this->remember($request, $conversation);

            return $conversation;
        }

        if ($user) {
            $conversation = SupportConversation::where('user_id', $user->id)
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->first();
            if ($conversation) {
                $this->remember($request, $conversation);
            }

            return $conversation;
        }

        return null;
    }

    /** Persist the conversation token for this browser (session + long-lived cookie). */
    public function remember(Request $request, SupportConversation $conversation): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $conversation->token);
        }
        try {
            Cookie::queue(self::COOKIE, $conversation->token, 60 * 24 * 30);
        } catch (\Throwable) {
            // Cookie queue unavailable (CLI / tests without HTTP): session + client storage still work.
        }
    }

    /**
     * Bootstrap data for the chat widget: current conversation + messages + known identity.
     *
     * @return array{conversation:?SupportConversation,messages:\Illuminate\Support\Collection,identity:array{name:string,email:string,known:bool}}
     */
    public function state(Request $request, ?string $token = null): array
    {
        $conversation = $this->resolve($request, $token);
        $messages = collect();
        if ($conversation) {
            $this->markAdminMessagesRead($conversation);
            $messages = $conversation->messages()->orderBy('id')->limit(200)->get();
        }

        return [
            'conversation' => $conversation,
            'messages' => $messages,
            'identity' => $this->identityFor($request, $conversation),
        ];
    }

    /**
     * Store a customer message in the conversation (creating it on the first send).
     *
     * @param  array{message?:mixed,name?:mixed,email?:mixed,tracking_number?:mixed,subject?:mixed,token?:mixed}  $data
     * @return array{conversation:SupportConversation,message:SupportMessage,created:bool}
     */
    public function sendCustomerMessage(Request $request, array $data): array
    {
        $body = trim((string) ($data['message'] ?? ''));
        if ($body === '') {
            throw ValidationException::withMessages(['message' => 'Please type a message before sending.']);
        }
        if (mb_strlen($body) > self::MAX_MESSAGE_LENGTH) {
            throw ValidationException::withMessages(['message' => 'Messages can be at most ' . self::MAX_MESSAGE_LENGTH . ' characters.']);
        }

        $token = trim((string) ($data['token'] ?? ''));
        $conversation = $this->resolve($request, $token !== '' ? $token : null);
        $user = $request->user();
        $providedName = trim((string) ($data['name'] ?? ''));
        $providedEmail = trim((string) ($data['email'] ?? ''));
        $tracking = $this->normalizeTracking($data['tracking_number'] ?? null);

        if (! $conversation) {
            [$name, $email] = $this->requireIdentity($user, $conversation, $providedName, $providedEmail);
            $conversation = SupportConversation::create([
                'token' => (string) Str::uuid(),
                'user_id' => $user?->id,
                'guest_name' => $name,
                'guest_email' => $email,
                'tracking_number' => $tracking,
                'subject' => $this->deriveSubject($body, $tracking),
                'status' => 'open',
                'last_message_at' => now(),
            ]);
            $created = true;
        } else {
            $created = false;
            $user = $user ?: null;
            $existingName = trim((string) $conversation->guest_name);
            $existingEmail = trim((string) $conversation->guest_email);
            if ($user) {
                // Link a guest thread to the now signed-in customer and use their account details.
                $updates = ['user_id' => $conversation->user_id ?: $user->id];
                if ($existingName === '') {
                    $updates['guest_name'] = $user->name;
                }
                if ($existingEmail === '') {
                    $updates['guest_email'] = $user->email;
                }
            } elseif ($existingName === '' || $existingEmail === '') {
                [$name, $email] = $this->requireIdentity(null, $conversation, $providedName, $providedEmail);
                $updates = ['guest_name' => $existingName !== '' ? $existingName : $name, 'guest_email' => $existingEmail !== '' ? $existingEmail : $email];
            } else {
                $updates = [];
            }
            if ($tracking !== '' && empty($conversation->tracking_number)) {
                $updates['tracking_number'] = $tracking;
            }
            if (empty($conversation->subject) && trim((string) ($data['subject'] ?? '')) !== '') {
                $updates['subject'] = Str::limit(trim((string) $data['subject']), 200);
            }
            $updates['status'] = 'open';
            $updates['last_message_at'] = now();
            $conversation->forceFill($updates)->save();
            $this->remember($request, $conversation);
        }

        $message = SupportMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'customer',
            'sender_id' => $user?->id,
            'body' => $body,
        ]);

        $conversation->forceFill(['last_message_at' => now(), 'status' => 'open'])->save();

        try {
            AuditLog::record('support_chat.message', $conversation, ['message_id' => $message->id, 'sender' => 'customer']);
        } catch (\Throwable) {
        }

        $this->notifier->chatMessageReceived($conversation, $message, $request);

        return ['conversation' => $conversation->fresh(), 'message' => $message, 'created' => $created];
    }

    /**
     * Poll for messages after a given id. Marks staff messages as read by the customer.
     *
     * @return array{conversation:?SupportConversation,messages:\Illuminate\Support\Collection}
     */
    public function poll(Request $request, ?string $token = null, int $after = 0): array
    {
        $conversation = $this->resolve($request, $token);
        if (! $conversation) {
            return ['conversation' => null, 'messages' => collect()];
        }
        $this->markAdminMessagesRead($conversation);
        $messages = $conversation->messages()
            ->when($after > 0, fn ($q) => $q->where('id', '>', $after))
            ->orderBy('id')
            ->limit(200)
            ->get();

        return ['conversation' => $conversation, 'messages' => $messages];
    }

    /** Staff reply from the admin inbox or Telegram: stores, marks read, reopens, emails customer. */
    public function adminReply(SupportConversation $conversation, string $body, ?int $adminId = null, bool $emailCustomer = true): SupportMessage
    {
        $body = trim($body);
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Please write a reply before sending.']);
        }
        if (mb_strlen($body) > 5000) {
            $body = mb_substr($body, 0, 5000);
        }

        $message = SupportMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'admin',
            'sender_id' => $adminId,
            'body' => $body,
        ]);

        $conversation->forceFill(['last_message_at' => now(), 'status' => 'open'])->save();
        $this->markCustomerMessagesRead($conversation);

        try {
            AuditLog::record('support_chat.reply', $conversation, ['message_id' => $message->id, 'sender' => 'admin', 'admin_id' => $adminId]);
        } catch (\Throwable) {
        }

        if ($emailCustomer) {
            $this->notifier->adminReplied($conversation, $message);
        }

        return $message;
    }

    public function close(SupportConversation $conversation): void
    {
        $conversation->forceFill(['status' => 'closed'])->save();
        try {
            AuditLog::record('support_chat.closed', $conversation, []);
        } catch (\Throwable) {
        }
    }

    public function reopen(SupportConversation $conversation): void
    {
        $conversation->forceFill(['status' => 'open'])->save();
        try {
            AuditLog::record('support_chat.reopened', $conversation, []);
        } catch (\Throwable) {
        }
    }

    public function markCustomerMessagesRead(SupportConversation $conversation): int
    {
        return $conversation->messages()
            ->where('sender_type', 'customer')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function markAdminMessagesRead(SupportConversation $conversation): int
    {
        return $conversation->messages()
            ->where('sender_type', 'admin')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    /**
     * Identity known for this visitor (signed-in user details, else captured guest details).
     *
     * @return array{name:string,email:string,known:bool}
     */
    public function identityFor(Request $request, ?SupportConversation $conversation = null): array
    {
        $user = $request->user();
        $name = $user?->name ?? '';
        $email = $user?->email ?? '';
        if ($conversation) {
            if ($name === '') {
                $name = (string) $conversation->guest_name;
            }
            if ($email === '') {
                $email = (string) $conversation->guest_email;
            }
        }

        return ['name' => (string) $name, 'email' => (string) $email, 'known' => $name !== '' && $email !== ''];
    }

    /**
     * @return array{0:string,1:string} name + email
     */
    private function requireIdentity($user, ?SupportConversation $conversation, string $providedName, string $providedEmail): array
    {
        if ($user) {
            $name = trim((string) $user->name) ?: $providedName;
            $email = trim((string) $user->email) ?: $providedEmail;
            if ($name === '' || $email === '') {
                throw ValidationException::withMessages(['email' => 'Please add your name and email so we can reply.']);
            }

            return [$name, $email];
        }

        $validator = Validator::make(
            ['name' => $providedName, 'email' => $providedEmail],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255']]
        );
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return [$providedName, mb_substr($providedEmail, 0, 255)];
    }

    private function normalizeTracking($value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }
        try {
            $normalized = TrackingNumberService::normalize($raw);
        } catch (\Throwable) {
            $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw) ?? $raw);
        }

        return mb_substr((string) $normalized, 0, 40);
    }

    private function deriveSubject(string $body, string $tracking): string
    {
        $first = trim(preg_replace('/\s+/', ' ', $body) ?? $body);
        if ($first === '') {
            return $tracking !== '' ? 'Support chat — tracking ' . $tracking : 'Support chat';
        }

        return Str::limit($first, 80);
    }
}
