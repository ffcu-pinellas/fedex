<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportTicket extends Model
{
    protected $fillable = [
        'user_id', 'name', 'email', 'subject', 'message',
        'status', 'priority', 'assigned_to', 'admin_reply',
        'tracking_number', 'claim_reference', 'first_response_at', 'resolved_at',
    ];

    protected $casts = [
        'first_response_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public const STATUSES = ['open', 'in_progress', 'resolved', 'closed'];

    public function user() { return $this->belongsTo(User::class); }
    public function assignee() { return $this->belongsTo(User::class, 'assigned_to'); }
    public function messages() { return $this->hasMany(TicketMessage::class, 'ticket_id')->orderBy('created_at'); }
    public function latestMessage() { return $this->hasOne(TicketMessage::class, 'ticket_id')->latestOfMany('created_at'); }
    public function attachments() { return $this->hasMany(TicketAttachment::class, 'ticket_id')->oldest(); }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'in_progress' => 'In progress',
            'resolved' => 'Resolved',
            'closed' => 'Closed',
            default => 'Open',
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'open' => 'blue',
            'in_progress' => 'amber',
            'resolved' => 'green',
            'closed' => 'grey',
            default => 'blue',
        };
    }

    /** Hours we promise to reply to support tickets (setting: support_response_hours). */
    public static function responseHours(): int
    {
        $hours = (int) Setting::getValue('support_response_hours', 24);

        return max(1, min(336, $hours > 0 ? $hours : 24));
    }

    /** Date of the first staff message, used as a fallback for first_response_at. */
    public function firstResponseDate(): ?\Illuminate\Support\Carbon
    {
        if ($this->first_response_at) {
            return $this->first_response_at;
        }
        $staffMessage = $this->messages->first(fn ($m) => $m->isStaff());

        return $staffMessage?->created_at;
    }

    /**
     * Plain-English support timeline. Each step: key, label, date, state, note.
     *
     * @return array<int, array{key: string, label: string, date: \Illuminate\Support\Carbon|null, state: string, note: ?string}>
     */
    public function timeline(): array
    {
        $steps = [];
        $status = (string) $this->status;
        $hours = self::responseHours();
        $firstResponse = $this->firstResponseDate();

        // 1. We received your request.
        $steps[] = [
            'key' => 'received',
            'label' => __('claims.ticket_timeline.received'),
            'date' => $this->created_at,
            'state' => 'done',
            'note' => null,
        ];

        // 2. Our team is looking into it / replied. Stays the current step while
        // the ticket is still open or in progress, even after the first reply.
        $steps[] = [
            'key' => 'response',
            'label' => $firstResponse
                ? __('claims.ticket_timeline.replied')
                : __('claims.ticket_timeline.reviewing'),
            'date' => $firstResponse,
            'state' => in_array($status, ['open', 'in_progress'], true) ? 'active' : 'done',
            'note' => $firstResponse
                ? __('claims.ticket_timeline.replied_note', ['date' => $firstResponse->format('M j, Y g:i A')])
                : __('claims.ticket_timeline.promise_note', ['hours' => $hours]),
        ];

        // 3. Resolved.
        $isResolved = in_array($status, ['resolved', 'closed'], true);
        $resolvedDate = $this->resolved_at ?? ($isResolved ? $this->updated_at : null);
        $steps[] = [
            'key' => 'resolved',
            'label' => __('claims.ticket_timeline.resolved'),
            'date' => $resolvedDate,
            'state' => $status === 'resolved' ? 'active' : ($isResolved ? 'done' : 'upcoming'),
            'note' => $isResolved
                ? __('claims.ticket_timeline.resolved_note')
                : __('claims.ticket_timeline.resolved_pending_note'),
        ];

        // 4. Closed.
        if ($status === 'closed') {
            $steps[] = [
                'key' => 'closed',
                'label' => __('claims.ticket_timeline.closed'),
                'date' => $this->updated_at,
                'state' => 'active',
                'note' => __('claims.ticket_timeline.closed_note'),
            ];
        }

        return $steps;
    }
}
