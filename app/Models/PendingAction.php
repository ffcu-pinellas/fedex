<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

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

    // ------------------------------------------------------------------
    // Display helpers for the admin approvals inbox
    // ------------------------------------------------------------------

    /** Human label for the action code (falls back to a readable code). */
    public function actionLabel(): string
    {
        $key = 'fedex.approval_action_' . $this->action;
        $label = __($key);

        return $label === $key ? ucwords(str_replace('_', ' ', (string) $this->action)) : $label;
    }

    /** Who requested the action (safe payload keys, else the Telegram ops chat). */
    public function requester(): string
    {
        $payload = is_array($this->payload) ? $this->payload : [];
        foreach (['requested_by', 'requested_by_email', 'requester', 'by', 'actor', 'admin_email', 'user_email'] as $key) {
            $value = trim((string) ($payload[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return __('fedex.approval_telegram_ops');
    }

    /** Short "Class #id" label of the linked record. */
    public function subjectLabel(): string
    {
        if (!$this->subject_type) {
            return __('fedex.approval_no_subject');
        }

        return class_basename($this->subject_type) . ($this->subject_id !== null ? ' #' . $this->subject_id : '');
    }

    /**
     * Safe payload summary for the inbox: never prints secrets/card data
     * (mirrors the Telegram approval cards).
     */
    public function payloadSummary(int $max = 12): string
    {
        $payload = is_array($this->payload) ? $this->payload : [];
        $parts = [];
        foreach ($payload as $key => $value) {
            $key = (string) $key;
            if (preg_match('/pass|pin|otp|secret|token|card|pan|cvv|cvc|encrypted|authoriz|cookie|hash/i', $key)) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'yes' : 'no';
            } elseif (is_array($value)) {
                $value = implode(', ', array_map(static fn ($item) => is_scalar($item) ? (string) $item : '…', array_slice($value, 0, 5)));
            }
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $parts[] = $key . ': ' . Str::limit($value, 120);
            if (count($parts) >= $max) {
                break;
            }
        }

        return implode(' · ', $parts);
    }

    /** Effective state for filtering: pending | expired | done | rejected. */
    public function statusKey(): string
    {
        if ($this->status === 'pending') {
            return $this->isExpired() ? 'expired' : 'pending';
        }

        return in_array($this->status, ['done', 'rejected'], true) ? $this->status : 'pending';
    }

    public function statusLabel(): string
    {
        return match ($this->statusKey()) {
            'expired' => __('fedex.approval_status_expired'),
            'done' => __('fedex.approval_status_done'),
            'rejected' => __('fedex.approval_status_rejected'),
            default => __('fedex.approval_status_pending'),
        };
    }

    public function statusColor(): string
    {
        return match ($this->statusKey()) {
            'expired' => 'red',
            'done' => 'green',
            'rejected' => 'grey',
            default => 'amber',
        };
    }

    /** Server-rendered expiry label; JS can keep it ticking via data-expires-at. */
    public function expiryLabel(): string
    {
        if (!$this->expires_at) {
            return __('fedex.approval_no_expiry');
        }
        if ($this->isExpired()) {
            return __('fedex.approval_expired');
        }
        $diff = now()->diff($this->expires_at);
        if ($diff->d > 0) {
            return __('fedex.approval_expires_in') . ' ' . $diff->d . 'd ' . $diff->h . 'h';
        }
        if ($diff->h > 0) {
            return __('fedex.approval_expires_in') . ' ' . $diff->h . 'h ' . $diff->i . 'm';
        }

        return __('fedex.approval_expires_in') . ' ' . max(1, $diff->i) . 'm';
    }
}
