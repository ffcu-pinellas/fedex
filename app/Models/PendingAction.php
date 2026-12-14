<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A queued operations approval. Execution is idempotent: TelegramApprovalService
 * locks the row, re-checks `status`, executes the mapped handler, and only then
 * stamps `status = done` + `executed_at`.
 */
class PendingAction extends Model
{
    /** Supported action codes (execution map lives in TelegramApprovalService). */
    public const ACTIONS = [
        'payment_capture_approve',
        'payment_capture_reject',
        'claim_decide',
        'staff_payout',
        'shipment_hold_release',
        // legacy / still supported
        'hold_release',
        'cod_release',
        'user_delete',
        'feature_toggle',
        'ticket_reply',
    ];

    protected $fillable = [
        'chat_id', 'telegram_message_id', 'action', 'subject_type', 'subject_id',
        'payload', 'status', 'executed_by', 'executed_at', 'rejected_by',
        'rejection_reason', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'expires_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isExecuted(): bool
    {
        return $this->status === 'done' && $this->executed_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function markExecuted(string $actor): void
    {
        $this->forceFill([
            'status' => 'done',
            'executed_by' => $actor,
            'executed_at' => now(),
        ])->save();
    }

    public function markRejected(string $actor, ?string $reason = null): void
    {
        $this->forceFill([
            'status' => 'rejected',
            'rejected_by' => $actor,
            'rejection_reason' => $reason,
        ])->save();
    }
}
