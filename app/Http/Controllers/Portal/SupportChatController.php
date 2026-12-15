<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\SupportChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public customer support chat endpoints (guest or signed-in).
 *
 *  GET  /portal/support/chat/state  — current conversation + messages + identity
 *  POST /portal/support/chat/send   — first message creates the conversation; later ones append
 *  GET  /portal/support/chat/poll   — new messages since ?after=<id> (staff replies)
 *
 * Conversations are identified by the uuid token stored in localStorage, the
 * `fedex_support_chat` cookie and the session; the legacy canned /portal/support/chat
 * endpoint in PublicController::chat stays intact for older clients.
 */
class SupportChatController extends Controller
{
    public function __construct(private SupportChatService $chat) {}

    /**
     * Bootstrap config for support-chat.js on pages that do not server-render
     * the #support-chat-config block (static mirror pages load it lazily via
     * the FedEx Assistant bridge). Same payload the public layout embeds.
     */
    public function config(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $user ? ['name' => $user->name, 'email' => $user->email] : null,
            'responseHours' => SupportTicket::responseHours(),
            'tracking' => mb_substr((string) ($request->query('tracking') ?: $request->query('number') ?: ''), 0, 40),
            'endpoints' => [
                'state' => url('/portal/support/chat/state'),
                'send' => url('/portal/support/chat/send'),
                'poll' => url('/portal/support/chat/poll'),
                'ticket' => url('/portal/support/ticket'),
            ],
            'csrf' => csrf_token(),
                'token' => (string) (session('support_chat_token') ?: $request->cookie(SupportChatService::COOKIE, '')),
            'i18n' => ['chat' => trans('support.chat'), 'contact' => trans('support.contact')],
        ])->header('Cache-Control', 'no-store');
    }

    public function state(Request $request): JsonResponse
    {
        $state = $this->chat->state($request, $this->token($request));

        return response()->json([
            'ok' => true,
            'conversation' => $state['conversation']?->toPublicArray(),
            'messages' => $state['messages']->map(fn ($m) => $m->toPublicArray())->values()->all(),
            'identity' => $state['identity'],
            'response_hours' => SupportTicket::responseHours(),
        ])->header('Cache-Control', 'no-store');
    }

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:' . SupportChatService::MAX_MESSAGE_LENGTH],
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'tracking_number' => ['nullable', 'string', 'max:40'],
            'subject' => ['nullable', 'string', 'max:255'],
            'token' => ['nullable', 'string', 'max:64'],
        ]);

        $result = $this->chat->sendCustomerMessage($request, $data);
        $conversation = $result['conversation'];
        $messages = $conversation->messages()->orderBy('id')->limit(200)->get();

        return response()->json([
            'ok' => true,
            'created' => $result['created'],
            'reference' => $conversation->reference(),
            'conversation' => $conversation->toPublicArray(),
            'message' => $result['message']->toPublicArray(),
            'messages' => $messages->map(fn ($m) => $m->toPublicArray())->values()->all(),
            'identity' => $this->chat->identityFor($request, $conversation),
        ])->header('Cache-Control', 'no-store');
    }

    public function poll(Request $request): JsonResponse
    {
        $after = max(0, (int) $request->query('after', 0));
        $result = $this->chat->poll($request, $this->token($request), $after);

        return response()->json([
            'ok' => true,
            'conversation' => $result['conversation']?->toPublicArray(),
            'messages' => $result['messages']->map(fn ($m) => $m->toPublicArray())->values()->all(),
            'response_hours' => SupportTicket::responseHours(),
        ])->header('Cache-Control', 'no-store');
    }

    private function token(Request $request): ?string
    {
        $token = trim((string) ($request->query('token') ?: $request->input('token', '')));

        return $token !== '' ? $token : null;
    }
}
