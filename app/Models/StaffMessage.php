<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Staff chat message. recipient_id = null means the all-staff channel.
 * Attachments live on the private "local" disk and are only served through the
 * authenticated download route (never link straight to a file path).
 */
class StaffMessage extends Model
{
    protected $table = 'staff_messages';

    protected $fillable = [
        'sender_id', 'recipient_id', 'body', 'file_path', 'file_name', 'file_mime', 'file_size', 'read_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'file_size' => 'integer',
        ];
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient()
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /** Attachment authorization: sender, direct recipient, or any staff for the channel. */
    public function canBeViewedBy(User $user): bool
    {
        if ((int) $this->sender_id === (int) $user->id) {
            return true;
        }
        if ($this->recipient_id === null) {
            return $user->isStaff();
        }

        return (int) $this->recipient_id === (int) $user->id || $user->isAdmin();
    }

    /** @return array<string,mixed> payload used by the polling endpoint */
    public function toPollArray(): array
    {
        return [
            'id' => $this->id,
            'sender_id' => $this->sender_id,
            'sender_name' => $this->sender?->name,
            'body' => $this->body,
            'file_name' => $this->file_name,
            'file_url' => $this->file_path ? route('staff.messages.attachment', $this) : null,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'created_at_label' => optional($this->created_at)->format('M j, g:i A'),
            'mine' => auth()->id() === $this->sender_id,
        ];
    }
}
