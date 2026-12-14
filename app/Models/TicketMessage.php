<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketMessage extends Model
{
    protected $fillable = ['ticket_id', 'sender_id', 'sender_role', 'body', 'attachment_path'];

    public function ticket() { return $this->belongsTo(SupportTicket::class, 'ticket_id'); }
    public function sender() { return $this->belongsTo(User::class, 'sender_id'); }
    public function attachments() { return $this->hasMany(TicketAttachment::class, 'ticket_message_id')->oldest(); }
    public function isStaff(): bool { return in_array($this->sender_role, ['admin', 'officer', 'super_admin'], true); }
}
