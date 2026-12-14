<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One message inside a support conversation.
 *
 * sender_type: customer | admin | system. `read_at` is set on customer
 * messages when staff reply / read them, and on admin messages when the
 * customer's poll/state request has delivered them.
 */
class SupportMessage extends Model
{
    protected $fillable = ['conversation_id', 'sender_type', 'sender_id', 'body', 'read_at'];

    protected $casts = [
        'read_at' => 'datetime',
        'conversation_id' => 'integer',
        'sender_id' => 'integer',
    ];

    public function conversation()
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function isFromCustomer(): bool
    {
        return $this->sender_type === 'customer';
    }

    public function isFromAdmin(): bool
    {
        return $this->sender_type === 'admin';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'sender_type' => $this->sender_type,
            'body' => $this->body,
            'created_at' => $this->created_at?->toIso8601String(),
            'read_at' => $this->read_at?->toIso8601String(),
        ];
    }
}
