<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\SupportConversation;
use App\Models\SupportTicket;
use App\Services\SupportChatService;
use Illuminate\Http\Request;

/**
 * Staff inbox for the two-way customer support chat.
 *
 * Guarded by role:admin,super_admin,officer in routes/features/support_chat.php
 * (same roles that can work support tickets). Replying marks customer messages
 * read, reopens the thread when closed, and optionally emails the customer.
 */
class SupportChatAdminController extends Controller
{
    public function __construct(private SupportChatService $chat) {}

    public function index(Request $request)
    {
        $filter = (string) $request->query('status', 'open');
        if (! in_array($filter, ['open', 'closed', 'all'], true)) {
            $filter = 'open';
        }

        $query = SupportConversation::query()
            ->with(['user', 'latestMessage'])
            ->withCount([
                'messages as unread_count' => fn ($q) => $q->where('sender_type', 'customer')->whereNull('read_at'),
            ]);

        if ($filter !== 'all') {
            $query->where('status', $filter);
        }

        return view('admin.support-chat.index', [
            'conversations' => $query->orderByDesc('last_message_at')->orderByDesc('id')->paginate(25)->withQueryString(),
            'filter' => $filter,
            'responseHours' => SupportTicket::responseHours(),
        ]);
    }

    public function show(SupportConversation $conversation)
    {
        $conversation->load(['user', 'messages.sender']);
        $conversation->setRelation('messages', $conversation->messages()->orderBy('id')->get());

        return view('admin.support-chat.show', [
            'conversation' => $conversation,
            'responseHours' => SupportTicket::responseHours(),
            'unread' => $conversation->messages->where('sender_type', 'customer')->whereNull('read_at')->count(),
        ]);
    }

    public function reply(Request $request, SupportConversation $conversation)
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $this->chat->adminReply($conversation, (string) $data['body'], $request->user()->id, true);

        return redirect()
            ->route('admin.support-chat.show', $conversation)
            ->with('success', 'Reply sent to ' . ($conversation->customerName() ?: 'the customer') . '.');
    }

    public function close(SupportConversation $conversation)
    {
        $this->chat->close($conversation);

        return back()->with('success', 'Conversation ' . $conversation->reference() . ' closed.');
    }

    public function reopen(SupportConversation $conversation)
    {
        $this->chat->reopen($conversation);

        return back()->with('success', 'Conversation ' . $conversation->reference() . ' reopened.');
    }
}
