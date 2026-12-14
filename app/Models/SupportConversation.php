<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A two-way customer <-> support chat thread.
 *
 * Guest visitors are identified by the unguessable uuid `token`; signed-in
 * customers also carry user_id. `status` is open or closed.
 */
class SupportConversation extends Model
{
    protected $fillable = [
        'token', 'user_id', 'guest_name', 'guest_email', 'tracking_number',
        'subject', 'status', 'last_message_at',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
        'user_id' => 'integer',
    ];

    public const STATUSES = ['open', 'closed'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function messages()
    {
        return $this->hasMany(SupportMessage::class, 'conversation_id')->orderBy('id');
    }

    public function latestMessage()
    {
        return $this->hasOne(SupportMessage::class, 'conversation_id')->latestOfMany('id');
    }

    public function customerName(): string
    {
        return (string) ($this->guest_name ?: $this->user?->name ?: 'Guest');
    }

    public function customerEmail(): string
    {
        return (string) ($this->guest_email ?: $this->user?->email ?: '');
    }

    public function isOpen(): bool
    {
        return $this->status !== 'closed';
    }

    public function statusLabel(): string
    {
        return $this->isOpen() ? 'Open' : 'Closed';
    }

    /** Human reference shown to staff (e.g. CHAT-12). */
    public function reference(): string
    {
        return 'CHAT-' . $this->id;
    }

    /**
     * Public (customer) payload for the polling / state endpoints.
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'token' => $this->token,
            'reference' => $this->reference(),
            'status' => $this->status,
            'subject' => $this->subject,
            'tracking_number' => $this->tracking_number,
            'name' => $this->customerName(),
            'email' => $this->customerEmail(),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
        ];
    }
}
