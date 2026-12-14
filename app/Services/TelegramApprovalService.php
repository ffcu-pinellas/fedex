<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\PaymentCapture;
use App\Models\PendingAction;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\StaffPayoutRequest;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Models\TrackingEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Owns PendingAction creation + exactly-once execution.
 *
 * Guarantees:
 *  - execute() runs inside DB::transaction() with lockForUpdate() and re-checks
 *    `status`; the row is marked done only when the action handler succeeded;
 *  - reject() records rejected_by / rejection_reason and never executes;
 *  - unknown actions and handler domain failures leave the row pending (nothing
 *    is half-applied thanks to the surrounding transaction);
 *  - claim/payout decisions are idempotent by re-reading the subject status.
 *
 * Telegram action codes handled: payment_capture_approve, payment_capture_reject,
 * claim_decide, staff_payout, shipment_hold_release (+ legacy hold_release,
 * cod_release, user_delete, feature_toggle, ticket_reply).
 */
class TelegramApprovalService
{
    /** Settings that may be toggled through an approval (mirrors FeaturesSeeder feature flags). */
    public const FEATURE_KEYS = [
        'guest_shipping', 'registration_enabled', 'pod_enabled', 'sms_enabled',
        'telegram_enabled', 'mail_queue_enabled', 'maintenance_mode',
    ];

    private const APPROVAL_TTL_HOURS = 24;

    public function __construct(
        private NotifyService $notify,
        private UserDeletionService $deleter,
        private TelegramService $telegram,
    ) {}

    /** Create a pending approval and post the approve/reject keyboard. */
    public function request(
        string $action,
        ?string $subjectType,
        ?int $subjectId,
        array $payload,
        string $prompt,
        ?string $chatId = null
    ): ?PendingAction {
        if (!$this->telegram->enabled()) {
            return null;
        }
        $chatId = $chatId ?: ($this->telegram->chats()[0] ?? null);
        if (!$chatId) {
            return null;
        }
        if (!in_array($action, PendingAction::ACTIONS, true)) {
            Log::warning('telegram approval request rejected: unknown action', ['action' => $action]);

            return null;
        }

        $pending = PendingAction::create([
            'chat_id' => $chatId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'payload' => $payload,
            'status' => 'pending',
            'expires_at' => now()->addHours(self::APPROVAL_TTL_HOURS),
        ]);

        $cardText = trim($prompt) . "\n\nTap ✅ Approve or ❌ Reject below, or reply 'approve' / 'reject' to this card.";
        $messageId = $this->telegram->sendWithButtons($cardText, [[
            ['text' => '✅ Approve', 'callback_data' => 'pa:approve:' . $pending->id],
            ['text' => '❌ Reject', 'callback_data' => 'pa:reject:' . $pending->id],
        ]], $chatId);
        if ($messageId) {
            $pending->forceFill(['telegram_message_id' => $messageId])->save();
            $pending->refresh();
        }

        return $pending;
    }

    /**
     * Execute a pending action exactly once.
     *
     * @return array{ok:bool,message:string,status:string}
     */
    public function execute(PendingAction $pending, string $actor): array
    {
        $id = (int) $pending->getKey();
        try {
            $result = DB::transaction(function () use ($id, $actor) {
                /** @var PendingAction|null $locked */
                $locked = PendingAction::whereKey($id)->lockForUpdate()->first();
                if (!$locked) {
                    return ['ok' => false, 'message' => "Approval #{$id} no longer exists.", 'status' => 'missing'];
                }
                if ($locked->status !== 'pending') {
                    return ['ok' => false, 'message' => "Approval #{$id} is already {$locked->status}.", 'status' => (string) $locked->status];
                }
                if ($locked->isExpired()) {
                    $locked->markRejected($actor, 'Expired before approval');

                    return ['ok' => false, 'message' => "Approval #{$id} has expired and was not executed.", 'status' => 'expired'];
                }

                $handler = $this->handlers()[$locked->action] ?? null;
                if ($handler === null) {
                    return ['ok' => false, 'message' => "This approval type can't be run automatically yet, so nothing was changed (#{$id}).", 'status' => 'pending'];
                }

                $payload = is_array($locked->payload) ? $locked->payload : [];
                $message = $handler($locked, $payload, $actor);

                $locked->markExecuted($actor);

                return ['ok' => true, 'message' => $message, 'status' => 'done'];
            });
        } catch (\DomainException $e) {
            // Expected domain failure: transaction rolled back, row stays pending.
            return ['ok' => false, 'message' => $e->getMessage(), 'status' => 'pending'];
        } catch (\Throwable $e) {
            Log::error('pending action execution failed', [
                'pending_id' => $id,
                'error' => $this->telegram->redact($e->getMessage()),
            ]);

            return ['ok' => false, 'message' => 'Execution failed; nothing was changed. Check the application log.', 'status' => 'pending'];
        }

        if ($result['ok']) {
            $this->audit($pending, 'telegram_pending_executed', $actor, [
                'pending_id' => $id,
                'action' => $pending->action,
            ]);
        }

        return $result;
    }

    /**
     * Reject a pending action (idempotent: only pending rows can be rejected).
     *
     * @return array{ok:bool,message:string,status:string}
     */
    public function reject(PendingAction $pending, string $actor, ?string $reason = null): array
    {
        $id = (int) $pending->getKey();
        $result = DB::transaction(function () use ($id, $actor, $reason) {
            /** @var PendingAction|null $locked */
            $locked = PendingAction::whereKey($id)->lockForUpdate()->first();
            if (!$locked) {
                return ['ok' => false, 'message' => "Approval #{$id} no longer exists.", 'status' => 'missing'];
            }
            if ($locked->status !== 'pending') {
                return ['ok' => false, 'message' => "Approval #{$id} is already {$locked->status}.", 'status' => (string) $locked->status];
            }
            $locked->markRejected($actor, $reason ?: 'Rejected via Telegram');

            return ['ok' => true, 'message' => "Approval #{$id} rejected. Nothing was executed.", 'status' => 'rejected'];
        });

        if ($result['ok']) {
            $this->audit($pending, 'telegram_pending_rejected', $actor, [
                'pending_id' => $id,
                'action' => $pending->action,
                'reason' => Str::limit((string) $reason, 150),
            ]);
        }

        return $result;
    }

    /**
     * Inline-keyboard claim decision (idempotent by claim status).
     *
     * @return array{ok:bool,message:string,status:string}
     */
    public function decideClaim(int $claimId, string $decision, string $actor): array
    {
        $decision = $this->normalizeDecision($decision);
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            return ['ok' => false, 'message' => 'Invalid claim decision.', 'status' => ''];
        }
        if ($claimId <= 0) {
            return ['ok' => false, 'message' => 'Invalid claim reference.', 'status' => ''];
        }

        try {
            $result = $this->atomic(function () use ($claimId, $decision, $actor) {
                /** @var Claim|null $claim */
                $claim = Claim::whereKey($claimId)->lockForUpdate()->first();
                if (!$claim) {
                    throw new \DomainException("Claim CL-{$claimId} not found.");
                }
                if (!in_array($claim->status, ['open', 'in_review'], true)) {
                    return [
                        'ok' => true,
                        'message' => "Claim CL-{$claim->id} is already {$claim->status}.",
                        'status' => (string) $claim->status,
                        'changed' => false,
                    ];
                }
                $claim->forceFill([
                    'status' => $decision,
                    'decided_at' => now(),
                    'resolution' => ucfirst($decision) . ' via Telegram ops by ' . $actor . '.',
                ])->save();

                DB::afterCommit(fn () => $this->notifyClaimOwner($claim));

                return [
                    'ok' => true,
                    'message' => "Claim CL-{$claim->id} marked {$decision}.",
                    'status' => $decision,
                    'changed' => true,
                ];
            });
        } catch (\DomainException $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'status' => ''];
        } catch (\Throwable $e) {
            Log::error('claim decision failed', ['claim_id' => $claimId, 'error' => $this->telegram->redact($e->getMessage())]);

            return ['ok' => false, 'message' => 'Could not update the claim. Check the application log.', 'status' => ''];
        }

        if (($result['changed'] ?? false) === true) {
            AuditLog::record('telegram_claim_' . $decision, Claim::find($claimId), [
                'reference' => "CL-{$claimId}",
                'by' => $actor,
            ]);
        }

        unset($result['changed']);

        return $result;
    }

    /**
     * Inline-keyboard staff payout decision (idempotent by payout status).
     *
     * @return array{ok:bool,message:string,status:string}
     */
    public function decidePayout(int $payoutId, string $decision, string $actor): array
    {
        $decision = $this->normalizeDecision($decision);
        if (!in_array($decision, ['approved', 'rejected', 'paid'], true)) {
            return ['ok' => false, 'message' => 'Invalid payout decision.', 'status' => ''];
        }
        if ($payoutId <= 0) {
            return ['ok' => false, 'message' => 'Invalid payout reference.', 'status' => ''];
        }

        try {
            $result = $this->atomic(function () use ($payoutId, $decision, $actor) {
                /** @var StaffPayoutRequest|null $payout */
                $payout = StaffPayoutRequest::whereKey($payoutId)->lockForUpdate()->first();
                if (!$payout) {
                    throw new \DomainException("Payout request #{$payoutId} not found.");
                }
                $allowedFrom = $decision === 'paid' ? ['pending', 'approved'] : ['pending'];
                if (!in_array((string) $payout->status, $allowedFrom, true)) {
                    return [
                        'ok' => true,
                        'message' => "Payout #{$payout->id} is already {$payout->status}.",
                        'status' => (string) $payout->status,
                        'changed' => false,
                    ];
                }

                $notes = trim((string) $payout->notes);
                $notes = trim($notes . "\nTelegram: {$decision} by {$actor} at " . now()->toDateTimeString());
                $payout->forceFill(['status' => $decision, 'notes' => $notes])->save();

                return [
                    'ok' => true,
                    'message' => "Payout #{$payout->id} (" . number_format((float) $payout->amount, 2) . ') marked ' . $decision . '.',
                    'status' => $decision,
                    'changed' => true,
                ];
            });
        } catch (\DomainException $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'status' => ''];
        } catch (\Throwable $e) {
            Log::error('payout decision failed', ['payout_id' => $payoutId, 'error' => $this->telegram->redact($e->getMessage())]);

            return ['ok' => false, 'message' => 'Could not update the payout. Check the application log.', 'status' => ''];
        }

        if (($result['changed'] ?? false) === true) {
            AuditLog::record('telegram_payout_' . $decision, StaffPayoutRequest::find($payoutId), [
                'payout_id' => $payoutId,
                'by' => $actor,
            ]);
        }

        unset($result['changed']);

        return $result;
    }

    /**
     * Post an ops reply to a support ticket (used by /reply and ticket_reply actions).
     *
     * @return array{ok:bool,message:string}
     */
    public function replyToTicket(int $ticketId, string $text, string $actor): array
    {
        $text = trim($text);
        if ($ticketId <= 0 || $text === '') {
            return ['ok' => false, 'message' => 'Usage: /reply 42 We are checking this now.'];
        }

        try {
            $ticket = $this->atomic(function () use ($ticketId, $text, $actor) {
                /** @var SupportTicket|null $ticket */
                $ticket = SupportTicket::whereKey($ticketId)->lockForUpdate()->first();
                if (!$ticket) {
                    throw new \DomainException("Ticket #{$ticketId} not found.");
                }
                $admin = User::where('role', 'super_admin')->first() ?: User::where('role', 'admin')->first();
                $message = TicketMessage::create([
                    'ticket_id' => $ticket->id,
                    'sender_id' => $admin?->id,
                    'sender_role' => 'admin',
                    'body' => $text,
                ]);
                $ticket->forceFill(['admin_reply' => $text, 'status' => 'answered'])->save();

                DB::afterCommit(function () use ($ticket, $text) {
                    try {
                        if ($ticket->user) {
                            $this->notify->push(
                                $ticket->user,
                                'ticket_reply',
                                'Support reply: ' . $ticket->subject,
                                $text,
                                null,
                                null,
                                ['name' => $ticket->user->name, 'subject' => $ticket->subject, 'reply' => $text]
                            );
                        }
                    } catch (\Throwable) {
                        // customer notification is best-effort.
                    }
                });

                return $ticket;
            });
        } catch (\DomainException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            Log::error('telegram ticket reply failed', ['ticket_id' => $ticketId, 'error' => $this->telegram->redact($e->getMessage())]);

            return ['ok' => false, 'message' => 'Could not post the ticket reply. Check the application log.'];
        }

        try {
            AuditLog::record('telegram_ticket_reply', $ticket, ['ticket_id' => $ticket->id, 'by' => $actor]);
        } catch (\Throwable) {
        }

        return ['ok' => true, 'message' => "Reply posted to ticket #{$ticket->id}."];
    }

    // ------------------------------------------------------------------
    // Action handlers: PendingAction → concrete operations
    // ------------------------------------------------------------------

    /** @return array<string, callable(PendingAction, array, string): string> */
    private function handlers(): array
    {
        return [
            'payment_capture_approve' => fn (PendingAction $p, array $payload, string $actor) => $this->applyPaymentDecision($p, $payload, $actor, true),
            'payment_capture_reject' => fn (PendingAction $p, array $payload, string $actor) => $this->applyPaymentDecision($p, $payload, $actor, false),
            'claim_decide' => function (PendingAction $p, array $payload, string $actor) {
                $result = $this->decideClaim(
                    (int) ($payload['claim_id'] ?? $p->subject_id ?? 0),
                    (string) ($payload['decision'] ?? ''),
                    $actor
                );
                if (!$result['ok']) {
                    throw new \DomainException($result['message']);
                }

                return $result['message'];
            },
            'staff_payout' => function (PendingAction $p, array $payload, string $actor) {
                $result = $this->decidePayout(
                    (int) ($payload['payout_id'] ?? $p->subject_id ?? 0),
                    (string) ($payload['decision'] ?? ''),
                    $actor
                );
                if (!$result['ok']) {
                    throw new \DomainException($result['message']);
                }

                return $result['message'];
            },
            'shipment_hold_release' => fn (PendingAction $p, array $payload, string $actor) => $this->releaseHold($p, $payload),
            'hold_release' => fn (PendingAction $p, array $payload, string $actor) => $this->releaseHold($p, $payload),
            'cod_release' => fn (PendingAction $p, array $payload, string $actor) => $this->releaseCod($p, $payload),
            'feature_toggle' => fn (PendingAction $p, array $payload, string $actor) => $this->applyFeatureToggle($payload),
            'user_delete' => fn (PendingAction $p, array $payload, string $actor) => $this->applyUserDelete($p, $actor),
            'ticket_reply' => function (PendingAction $p, array $payload, string $actor) {
                $result = $this->replyToTicket(
                    (int) ($payload['ticket_id'] ?? $p->subject_id ?? 0),
                    (string) ($payload['text'] ?? ''),
                    $actor
                );
                if (!$result['ok']) {
                    throw new \DomainException($result['message']);
                }

                return $result['message'];
            },
        ];
    }

    private function applyPaymentDecision(PendingAction $pending, array $payload, string $actor, bool $approve): string
    {
        $paymentId = (int) ($payload['payment_id'] ?? $pending->subject_id ?? 0);
        /** @var PaymentCapture|null $payment */
        $payment = $paymentId > 0 ? PaymentCapture::find($paymentId) : null;
        if (!$payment) {
            throw new \DomainException("Payment #{$paymentId} not found.");
        }
        if ($payment->status !== 'pending_manual') {
            throw new \DomainException("Payment #{$payment->id} is already {$payment->status}.");
        }

        $payment->forceFill([
            'status' => $approve ? 'charged' : 'rejected',
            'processed_at' => now(),
        ])->save();

        $last4 = $payment->last4 ? ' ****' . $payment->last4 : '';
        $amount = number_format((float) $payment->amount, 2) . ' ' . $payment->currency;

        return "Payment #{$payment->id} ({$amount}{$last4}) marked " . ($approve ? 'charged' : 'rejected') . " by {$actor}.";
    }

    private function releaseHold(PendingAction $pending, array $payload): string
    {
        $shipmentId = (int) ($payload['shipment_id'] ?? $pending->subject_id ?? 0);
        $shipment = $shipmentId > 0 ? Shipment::find($shipmentId) : null;
        if (!$shipment) {
            throw new \DomainException("Shipment #{$shipmentId} not found.");
        }
        if ($shipment->status !== 'on_hold') {
            throw new \DomainException("Shipment {$shipment->tracking_number} is not on hold (status: {$shipment->statusLabel()}).");
        }

        $location = $shipment->hold_location_id ? $shipment->holdLocation : null;
        ShipmentService::addEvent($shipment, [
            'type' => 'in_transit',
            'location_id' => $shipment->hold_location_id,
            'city' => $location?->city,
            'state' => $location?->state,
            'country' => $location?->country ?? 'US',
            'facility_code' => $location?->code,
            'remark_visible' => 'Hold released.',
            'event_at' => now(),
        ], null);
        $shipment->forceFill(['hold_reason' => null])->save();

        return "Hold released for {$shipment->tracking_number}.";
    }

    private function releaseCod(PendingAction $pending, array $payload): string
    {
        $shipmentId = (int) ($payload['shipment_id'] ?? $pending->subject_id ?? 0);
        $shipment = $shipmentId > 0 ? Shipment::find($shipmentId) : null;
        if (!$shipment) {
            throw new \DomainException("Shipment #{$shipmentId} not found.");
        }
        if ((float) $shipment->cod_amount <= 0) {
            throw new \DomainException("No COD balance on {$shipment->tracking_number}.");
        }

        $amount = number_format((float) $shipment->cod_amount, 2);
        $shipment->forceFill(['cod_amount' => 0])->save();
        TrackingEvent::create([
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'type' => $shipment->status === 'delivered' ? 'delivered' : 'in_transit',
            'remark_visible' => "COD of \${$amount} released/collected.",
            'event_at' => now(),
        ]);

        return "COD \${$amount} released for {$shipment->tracking_number}.";
    }

    private function applyFeatureToggle(array $payload): string
    {
        $key = (string) ($payload['key'] ?? '');
        if (!in_array($key, self::FEATURE_KEYS, true)) {
            throw new \DomainException('Invalid feature key.');
        }
        $value = (bool) ($payload['value'] ?? false);
        Setting::setValue($key, $value ? '1' : '0', 'bool', 'features');

        return Str::headline($key) . ' is now ' . ($value ? 'ON' : 'OFF') . '.';
    }

    private function applyUserDelete(PendingAction $pending, string $actor): string
    {
        $user = $pending->subject_id ? User::find($pending->subject_id) : null;
        if (!$user) {
            throw new \DomainException('User no longer exists.');
        }
        $admin = User::where('role', 'super_admin')->first() ?: User::where('role', 'admin')->first();
        if (!$admin) {
            throw new \DomainException('No administrator account is available to execute the deletion.');
        }
        $result = $this->deleter->delete($user, $admin, 'Telegram approved deletion by ' . $actor);
        if (!($result['ok'] ?? false)) {
            throw new \DomainException((string) ($result['message'] ?? 'Deletion refused.'));
        }

        return (string) $result['message'];
    }

    private function normalizeDecision(string $decision): string
    {
        $decision = mb_strtolower(trim($decision));

        return match (true) {
            str_starts_with($decision, 'appr'), $decision === 'yes', $decision === 'approve' => 'approved',
            str_starts_with($decision, 'rej'), $decision === 'no' => 'rejected',
            $decision === 'pay', $decision === 'paid' => 'paid',
            default => $decision,
        };
    }

    /** Run inside the current transaction when nested, else open one. */
    private function atomic(callable $callback)
    {
        return DB::transactionLevel() > 0 ? $callback() : DB::transaction($callback);
    }

    private function notifyClaimOwner(Claim $claim): void
    {
        try {
            if ($claim->user) {
                $this->notify->push(
                    $claim->user,
                    'claim_update',
                    'Your claim CL-' . $claim->id . ' update',
                    'Status: ' . $claim->statusLabel(),
                    $claim->shipment_id
                );
            }
        } catch (\Throwable) {
            // best effort.
        }
    }

    private function audit(PendingAction $pending, string $action, string $actor, array $details): void
    {
        try {
            AuditLog::record($action, $pending, $details + ['by' => $actor]);
        } catch (\Throwable) {
        }
    }
}
