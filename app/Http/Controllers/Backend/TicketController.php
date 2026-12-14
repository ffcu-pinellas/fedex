<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\NotifyService;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function index(Request $request)
    {
        $query = SupportTicket::with(['user', 'assignee'])->latest();
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        return view('admin.tickets.index', ['tickets' => $query->paginate(20)->withQueryString()]);
    }

    public function show(SupportTicket $ticket)
    {
        $ticket->load(['user', 'assignee', 'messages.sender']);
        return view('admin.tickets.show', [
            'ticket' => $ticket,
            'staff' => User::whereIn('role', ['super_admin', 'admin', 'officer'])->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, SupportTicket $ticket)
    {
        $data = $request->validate([
            'status' => ['required', 'in:open,in_progress,resolved,closed'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'admin_reply' => ['nullable', 'string', 'max:5000'],
        ]);
                $reply = trim((string) ($data['admin_reply'] ?? ''));
        unset($data['admin_reply']);
        // Only send a new message when the text actually changed; otherwise every
        // status/priority save re-sends the same reply to the customer.
        $isNewReply = $reply !== '' && $reply !== trim((string) $ticket->admin_reply);
        if ($isNewReply) {
            $data['admin_reply'] = $reply;
        }
        $ticket->update($data);
        if ($isNewReply) {
            TicketMessage::create([
                'ticket_id' => $ticket->id,
                'sender_id' => $request->user()->id,
                'sender_role' => $request->user()->role,
                'body' => $reply,
            ]);
            if ($ticket->user) {
                app(NotifyService::class)->push($ticket->user, 'ticket_reply', 'Support reply: ' . $ticket->subject, $reply, null, null,
                    ['name' => $ticket->user->name, 'subject' => $ticket->subject, 'reply' => $reply]);
            }
        }
        AuditLog::record('ticket.updated', $ticket, ['status' => $ticket->status]);
        return back()->with('success', 'Ticket updated' . ($reply ? ' and reply sent.' : '.'));
    }
}
