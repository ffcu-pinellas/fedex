<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\Setting;
use App\Models\SupportTicket;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\NotifyService;
use App\Support\EvidenceUpload;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function index(Request $request)
    {
        $query = SupportTicket::with(['user', 'assignee'])->withCount(['attachments', 'messages'])->latest();
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return view('admin.tickets.index', [
            'tickets' => $query->paginate(20)->withQueryString(),
            'settings' => ['response_hours' => SupportTicket::responseHours()],
        ]);
    }

    public function show(SupportTicket $ticket)
    {
        $ticket->load(['user', 'assignee', 'messages.sender', 'messages.attachments', 'attachments.uploader']);
        $linkedClaim = null;
        if ($ticket->claim_reference && preg_match('/(\d+)/', (string) $ticket->claim_reference, $m)) {
            $linkedClaim = Claim::find((int) $m[1]);
        }

        return view('admin.tickets.show', [
            'ticket' => $ticket,
            'staff' => User::whereIn('role', ['super_admin', 'admin', 'officer'])->orderBy('name')->get(),
            'responseHours' => SupportTicket::responseHours(),
            'settings' => ['response_hours' => SupportTicket::responseHours()],
            'linkedClaim' => $linkedClaim,
        ]);
    }

    public function update(Request $request, SupportTicket $ticket)
    {
        $data = $request->validate(array_merge([
            'status' => ['required', 'in:open,in_progress,resolved,closed'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'admin_reply' => ['nullable', 'string', 'max:5000'],
        ], EvidenceUpload::rules()));

        $reply = trim((string) ($data['admin_reply'] ?? ''));
        $files = EvidenceUpload::files($request);
        // Only send a new message when the text actually changed or files were
        // attached; otherwise every status/priority save re-sends the old reply.
        $isNewReply = ($reply !== '' && $reply !== trim((string) $ticket->admin_reply)) || $files !== [];

        $updates = [];
        foreach (['status', 'priority', 'assigned_to'] as $key) {
            if (array_key_exists($key, $data)) {
                $updates[$key] = $data[$key];
            }
        }
        $newStatus = (string) ($updates['status'] ?? $ticket->status);
        if ($isNewReply) {
            $updates['admin_reply'] = $reply !== '' ? $reply : __('claims.ticket.attachment_reply');
            if (! $ticket->first_response_at) {
                $updates['first_response_at'] = now();
            }
        }
        if (in_array($newStatus, ['resolved', 'closed'], true)) {
            if (! $ticket->resolved_at) {
                $updates['resolved_at'] = now();
            }
        } elseif (in_array($newStatus, ['open', 'in_progress'], true)) {
            $updates['resolved_at'] = null;
        }

        $ticket->update($updates);

        if ($isNewReply) {
            $body = $reply !== '' ? $reply : __('claims.ticket.attachment_reply');
            $msg = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'sender_id' => $request->user()->id,
                'sender_role' => $request->user()->role,
                'body' => $body,
            ]);
            $stored = EvidenceUpload::store($request, 'tickets/' . $ticket->id);
            foreach ($stored as $attrs) {
                TicketAttachment::create($attrs + [
                    'ticket_id' => $ticket->id,
                    'ticket_message_id' => $msg->id,
                    'user_id' => $request->user()->id,
                ]);
            }
            if ($ticket->user) {
                app(NotifyService::class)->push($ticket->user, 'ticket_reply', 'Support reply: ' . $ticket->subject, $body, null, null,
                    ['name' => $ticket->user->name, 'subject' => $ticket->subject, 'reply' => $body]);
            }
        }

        AuditLog::record('ticket.updated', $ticket, [
            'status' => $ticket->status,
            'reply' => $isNewReply,
            'attachments' => count($files),
        ]);

        return back()->with('success', 'Ticket updated' . ($isNewReply ? ' and reply sent.' : '.'));
    }

    /** Save the support reply-promise hours shown on the help panel, support page and ticket views. */
    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'support_response_hours' => ['required', 'integer', 'min:1', 'max:336'],
        ]);
        Setting::setValue('support_response_hours', (string) $data['support_response_hours'], 'integer', 'support');
        AuditLog::record('ticket.settings_updated', null, ['hours' => (string) $data['support_response_hours']], $request->user());

        return back()->with('success', 'Support reply promise saved. Customers will see the new wording right away.');
    }
}
