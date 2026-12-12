<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportTicket extends Model
{
    protected $fillable = [
        'user_id', 'name', 'email', 'subject', 'message',
        'status', 'priority', 'assigned_to', 'admin_reply',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function assignee() { return $this->belongsTo(User::class, 'assigned_to'); }
    public function messages() { return $this->hasMany(TicketMessage::class, 'ticket_id')->orderBy('created_at'); }
    public function latestMessage() { return $this->hasOne(TicketMessage::class, 'ticket_id')->latestOfMany('created_at'); }
}
