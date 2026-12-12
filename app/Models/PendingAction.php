<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PendingAction extends Model
{
    public const ACTIONS = ['hold_release', 'cod_release', 'user_delete', 'feature_toggle', 'ticket_reply'];

    protected $fillable = [
        'chat_id', 'telegram_message_id', 'action', 'subject_type', 'subject_id',
        'payload', 'status', 'executed_by', 'expires_at',
    ];

    protected function casts(): array
    {
        return ['payload' => 'array', 'expires_at' => 'datetime'];
    }

    public function isPending(): bool { return $this->status === 'pending'; }
    public function isExpired(): bool { return $this->expires_at && $this->expires_at->isPast(); }
}
