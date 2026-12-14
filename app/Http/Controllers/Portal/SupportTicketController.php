<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\SupportTicket;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Services\NotifyService;
use App\Services\TrackingNumberService;
use App\Support\EvidenceFile;
use App\Support\EvidenceUpload;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
            'responseHours' => SupportTicket::responseHours(),
        ]);
    }

    public function create(Request $request)
    {
        abort_if($request->user()->isStaff(), 403);
        $user = $request->user();

        $tracking = trim((string) $request->query('tracking', ''));
        if ($tracking !== '') {
            $tracking = TrackingNumberService::normalize($tracking);
        }
        $claimRef = $this->normalizeClaimRef($request->query('claim'));
        $subject = trim((string) $request->query('subject', ''));

        if ($claimRef !== null) {
            $claimId = (int) preg_replace('/\D/', '', $claimRef);
            $claim = $claimId ? Claim::find($claimId) : null;
            $ownsClaim = $claim && ($claim->user_id === $user->id || ($claim->shipment && $claim->shipment->user_id === $user->id));
            if ($ownsClaim) {
                if ($tracking === '' && $claim->tracking_number) {
                    $tracking = $claim->tracking_number;
                }
            }
            if ($subject === '') {
                $subject = __('claims.ticket.subject_claim', ['ref' => $claimRef]);
            }
        }
        if ($subject === '' && $tracking !== '') {
            $subject = __('claims.ticket.subject_tracking', ['tracking' => $tracking]);
        }

        return view('user.tickets.create', [
            'tracking' => $tracking,
            'subject' => $subject,
            'claimReference' => $claimRef,
            'responseHours' => SupportTicket::responseHours(),
            'name' => $user->name,
            'email' => $user->email,
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_if($user->isStaff(), 403);
        $data = $request->validate(array_merge([
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'tracking_number' => ['nullable', 'string', 'max:40'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'claim_reference' => ['nullable', 'string', 'max:40'],
        ], EvidenceUpload::rules()));

        $tracking = ! empty($data['tracking_number']) ? TrackingNumberService::normalize($data['tracking_number']) : null;
        $claimRef = $this->normalizeClaimRef($data['claim_reference'] ?? $request->input('claim'));
        $subject = trim((string) $data['subject']);
        if ($tracking) {
            $subject .= ' [Tracking: ' . $tracking . ']';
        }

        $ticket = SupportTicket::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'subject' => $subject,
            'message' => $data['message'],
            'priority' => $data['priority'] ?? 'normal',
            'status' => 'open',
            'tracking_number' => $tracking,
            'claim_reference' => $claimRef,
        ]);
        $msg = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'sender_id' => $user->id,
            'sender_role' => $user->role,
            'body' => $data['message'],
        ]);
        $attachments = $this->storeAttachments($request, $ticket, $msg->id, $user->id);

        // Admin in-app notifications + the direct Telegram ops alert are sent by
        // TicketObserver for every ticket source, so they are not duplicated here.
        AuditLog::record('ticket.created_by_user', $ticket, ['subject' => $ticket->subject, 'attachments' => $attachments]);

        return redirect()->route('user.tickets.show', $ticket)->with('success', __('flash.ticket_created', ['id' => $ticket->id]));
    }

    public function show(Request $request, SupportTicket $ticket)
    {
        $user = $request->user();
        abort_unless($this->canView($ticket, $user), 403);
        $ticket->load(['user', 'assignee', 'messages.sender', 'messages.attachments', 'attachments.uploader']);
        $view = $user->isStaff() ? 'officer.ticket-show' : 'user.tickets.show';

        return view($view, [
            'ticket' => $ticket,
            'responseHours' => SupportTicket::responseHours(),
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket)
    {
        $user = $request->user();
        abort_unless($this->canView($ticket, $user), 403);
        $data = $request->validate(array_merge(['body' => ['nullable', 'string', 'max:5000']], EvidenceUpload::rules()));

        $body = trim((string) ($data['body'] ?? ''));
        $files = EvidenceUpload::files($request);
        if ($body === '' && $files === []) {
            throw ValidationException::withMessages(['body' => __('claims.errors.message_or_attachment')]);
        }
        if ($body === '') {
            $body = __('claims.ticket.attachment_reply');
        }

        $msg = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'sender_id' => $user->id,
            'sender_role' => $user->role,
            'body' => $body,
        ]);
        $this->storeAttachments($request, $ticket, $msg->id, $user->id);

        if ($user->isStaff()) {
            $updates = ['admin_reply' => $body];
            if ($ticket->status === 'closed') {
                $updates['status'] = 'in_progress';
            }
            if (! $ticket->first_response_at) {
                $updates['first_response_at'] = now();
            }
            $ticket->forceFill($updates)->save();
            if ($ticket->user) {
                $this->notify->push($ticket->user, 'ticket_reply', 'Support reply: ' . $ticket->subject, $body, null, null,
                    ['name' => $ticket->user->name, 'subject' => $ticket->subject, 'reply' => $body]);
            }
        } else {
            $ticket->forceFill(['status' => 'open', 'resolved_at' => null])->save();
            $this->notify->pushAdmins('ticket_reply', 'Customer replied on ticket #' . $ticket->id, $ticket->subject, true);
        }
        AuditLog::record('ticket.reply', $ticket, ['message_id' => $msg->id]);

        return back()->with('success', __('flash.reply_posted'));
    }

    /** View/download a ticket attachment: ticket owner or support staff only. */
    public function attachment(Request $request, SupportTicket $ticket, TicketAttachment $attachment)
    {
        abort_unless($attachment->ticket_id === $ticket->id, 404);
        $user = $request->user();
        abort_unless($user && $this->canView($ticket, $user), 403);

        return EvidenceFile::respond(
            (string) $attachment->path,
            (string) $attachment->original_name,
            $attachment->mime,
            $request->boolean('download')
        );
    }

    private function canView(SupportTicket $ticket, $user): bool
    {
        if (! $user) {
            return false;
        }

        return $ticket->user_id === $user->id
            || ($user->isStaff() && ($user->isAdmin() || $ticket->assigned_to === $user->id || $ticket->assigned_to === null));
    }

    private function normalizeClaimRef($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(?:CL-?)?(\d{1,9})$/i', $value, $m)) {
            return 'CL-' . $m[1];
        }
        if (preg_match('/^CL-[A-Za-z0-9-]{1,16}$/i', $value)) {
            return strtoupper($value);
        }

        return null;
    }

    /** @return int number of stored files */
    private function storeAttachments(Request $request, SupportTicket $ticket, ?int $messageId, ?int $userId): int
    {
        $stored = EvidenceUpload::store($request, 'tickets/' . $ticket->id);
        foreach ($stored as $attrs) {
            TicketAttachment::create($attrs + [
                'ticket_id' => $ticket->id,
                'ticket_message_id' => $messageId,
                'user_id' => $userId,
            ]);
        }

        return count($stored);
    }
}
