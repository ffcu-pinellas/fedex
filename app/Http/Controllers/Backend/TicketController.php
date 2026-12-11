<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SupportTicket;
use App\Models\User;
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
        $ticket->load(['user', 'assignee']);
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
        $ticket->update($data);
        AuditLog::record('ticket.updated', $ticket, ['status' => $ticket->status]);
        return back()->with('success', 'Ticket updated.');
    }
}
