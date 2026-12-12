<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Services\NotifyService;
use Illuminate\Http\Request;

class SupportTicketController extends Controller
{
    public function __construct(private NotifyService $notify) {}

    public function index(Request $request)
    {
        $user = $request->user();
        if ($user->isStaff()) {
            $tickets = SupportTicket::with(['user', 'assignee', 'latestMessage'])->latest()->paginate(20);
            return view('officer.tickets', ['tickets' => $tickets]);
        }
        return view('user.tickets.index', [
            'tickets' => $user->tickets()->with('latestMessage')->latest()->paginate(20),
        ]);
    }

    public function show(Request $request, SupportTicket $ticket)
    {
        $user = $request->user();
        $allowed = $ticket->user_id === $user->id
            || ($user->isStaff() && ($user->isAdmin() || $ticket->assigned_to === $user->id || $ticket->assigned_to === null));
        abort_unless($allowed, 403);
        $ticket->load(['user', 'assignee', 'messages.sender']);
        $view = $user->isStaff() ? 'officer.ticket-show' : 'user.tickets.show';
        return view($view, ['ticket' => $ticket]);
    }

    public function reply(Request $request, SupportTicket $ticket)
    {
        $user = $request->user();
        $allowed = $ticket->user_id === $user->id
            || ($user->isStaff() && ($user->isAdmin() || $ticket->assigned_to === $user->id || $ticket->assigned_to === null));
        abort_unless($allowed, 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $msg = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'sender_id' => $user->id,
            'sender_role' => $user->role,
            'body' => $data['body'],
        ]);
        if ($user->isStaff()) {
            $ticket->forceFill(['admin_reply' => $data['body'], 'status' => $ticket->status === 'closed' ? 'in_progress' : $ticket->status])->save();
            if ($ticket->user) {
                $this->notify->push($ticket->user, 'ticket_reply', 'Support reply: ' . $ticket->subject, $data['body'], null, null,
                    ['name' => $ticket->user->name, 'subject' => $ticket->subject, 'reply' => $data['body']]);
            }
        } else {
            $ticket->forceFill(['status' => 'open'])->save();
            $this->notify->pushAdmins('ticket_reply', 'Customer replied on ticket #' . $ticket->id, $ticket->subject, true);
        }
        AuditLog::record('ticket.reply', $ticket, ['message_id' => $msg->id]);
        return back()->with('success', 'Reply posted.');
    }
}
