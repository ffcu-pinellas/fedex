<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Claim extends Model
{
    protected $fillable = [
        'user_id', 'shipment_id', 'tracking_number', 'type', 'subject', 'description', 'amount',
        'status', 'admin_notes', 'resolution', 'decided_by', 'decided_at',
        'paid_at', 'payment_reference', 'review_started_at',
        'appealed_at', 'appealed_from_status', 'appeal_resolved_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'decided_at' => 'datetime',
        'paid_at' => 'datetime',
        'review_started_at' => 'datetime',
        'appealed_at' => 'datetime',
        'appeal_resolved_at' => 'datetime',
    ];

    public const STATUSES = ['open', 'in_review', 'approved', 'rejected', 'paid', 'closed', 'appealed'];

    /** Statuses that mean a decision has been made (and can be appealed). */
    public const DECIDED_STATUSES = ['approved', 'rejected', 'paid', 'closed'];

    /** Statuses in which the customer may still add or remove evidence. */
    public const OPEN_STATUSES = ['open', 'in_review', 'appealed'];

    public const TYPES = [
        'not_delivered' => 'Not delivered / missing package',
        'delay' => 'Delayed delivery',
        'damage' => 'Damaged package',
        'loss' => 'Lost package',
        'missing' => 'Missing item',
        'other' => 'Other',
    ];

    public const DEFAULT_PAYMENT_NOTE = 'If your claim is approved, we send your payment by check or bank transfer within 5 to 7 business days. We will email you when it is sent.';

    public const DEFAULT_STATUS_MESSAGE = 'We review every claim carefully. If we need more information, we will message you here. You can also reply on this page at any time.';

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function messages()
    {
        return $this->hasMany(ClaimMessage::class)->oldest();
    }

    public function attachments()
    {
        return $this->hasMany(ClaimAttachment::class)->oldest();
    }

    public function statusLabel(): string
    {
        if ($this->status === 'appealed') {
            return 'Appeal received';
        }

        return ucwords(str_replace('_', ' ', (string) $this->status));
    }

    public function typeLabel(): string
    {
        return __('claims.types.' . $this->type);
    }

    /** FedEx badge colour for the current status. */
    public function statusColor(): string
    {
        return match ($this->status) {
            'approved', 'paid' => 'green',
            'rejected' => 'red',
            'in_review', 'appealed' => 'amber',
            'closed' => 'grey',
            default => 'blue',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function canAppeal(): bool
    {
        return in_array($this->status, self::DECIDED_STATUSES, true);
    }

    /** Hours we promise to reply to claim questions (setting: claims_response_hours). */
    public static function responseHours(): int
    {
        $hours = (int) Setting::getValue('claims_response_hours', 48);

        return max(1, min(336, $hours > 0 ? $hours : 48));
    }

    /** How and when payment arrives (setting: claims_payment_note). */
    public static function paymentNote(): string
    {
        $stored = Setting::getValue('claims_payment_note');
        if (blank($stored) || ($stored === self::DEFAULT_PAYMENT_NOTE && app()->getLocale() !== 'en')) {
            return __('claims.defaults.payment_note');
        }

        return (string) $stored;
    }

    /** Plain status note shown on the claim page (setting: claims_status_message). */
    public static function statusMessage(): string
    {
        $stored = Setting::getValue('claims_status_message');
        if (blank($stored) || ($stored === self::DEFAULT_STATUS_MESSAGE && app()->getLocale() !== 'en')) {
            return __('claims.defaults.status_message');
        }

        return (string) $stored;
    }

    /**
     * Plain-English timeline built from the claim's real status + timestamps.
     * Each step: key, label, date (Carbon|null), state (done|active|upcoming), note.
     *
     * @return array<int, array{key: string, label: string, date: \Illuminate\Support\Carbon|null, state: string, note: ?string}>
     */
    public function timeline(): array
    {
        $steps = [];
        $status = (string) $this->status;
        $appealed = $this->appealed_at !== null || $status === 'appealed';
        $finalAfterAppeal = $appealed && in_array($status, ['approved', 'rejected', 'paid', 'closed'], true);
        $hours = self::responseHours();

        $decisionLabel = fn (?string $st): string => match ($st) {
            'approved', 'paid' => __('claims.timeline.approved_paid'),
            'rejected' => __('claims.timeline.not_approved'),
            default => __('claims.timeline.decision'),
        };
        $decisionNote = function (?string $st) use ($hours): ?string {
            if (in_array($st, ['approved', 'paid'], true)) {
                $parts = [];
                if ($this->paid_at) {
                    $sent = __('claims.timeline.payment_sent_note', ['date' => $this->paid_at->format('M j, Y')]);
                    if ($this->payment_reference) {
                        $sent .= ' ' . __('claims.timeline.payment_ref_note', ['ref' => $this->payment_reference]);
                    }
                    $parts[] = $sent;
                }
                if ($this->resolution) {
                    $parts[] = $this->resolution;
                }
                $parts[] = self::paymentNote();

                return implode("\n\n", array_filter($parts));
            }
            if ($st === 'rejected') {
                return $this->resolution ?: __('claims.timeline.not_approved_note', ['hours' => $hours]);
            }
            if ($st === 'closed') {
                return __('claims.timeline.closed_note');
            }

            return null;
        };

        // 1. We received it.
        $steps[] = [
            'key' => 'received',
            'label' => __('claims.timeline.received'),
            'date' => $this->created_at,
            'state' => ($status === 'open' && ! $appealed && ! $this->decided_at) ? 'active' : 'done',
            'note' => null,
        ];

        // 2. Under review.
        $reviewDate = $this->review_started_at;
        if (! $reviewDate && $status !== 'open') {
            $reviewDate = ($this->decided_at && ! $appealed) ? $this->decided_at : $this->updated_at;
        }
        if ($appealed) {
            $reviewState = 'done';
            $reviewNote = null;
        } elseif ($status === 'open') {
            $reviewState = 'upcoming';
            $reviewNote = __('claims.timeline.review_pending_note', ['hours' => $hours]);
        } elseif ($status === 'in_review') {
            $reviewState = 'active';
            $reviewNote = __('claims.timeline.review_active_note', ['hours' => $hours]);
        } else {
            $reviewState = 'done';
            $reviewNote = null;
        }
        $steps[] = [
            'key' => 'review',
            'label' => __('claims.timeline.review'),
            'date' => $reviewDate,
            'state' => $reviewState,
            'note' => $reviewNote,
        ];

        // 3. Decision — prior decision first when the claim is under appeal.
        if ($appealed) {
            $prior = in_array((string) $this->appealed_from_status, self::DECIDED_STATUSES, true)
                ? (string) $this->appealed_from_status
                : null;
            if ($prior) {
                $priorDate = $this->appealed_at ?? $this->updated_at;
                if ($this->decided_at && $this->appealed_at && $this->decided_at->lte($this->appealed_at)) {
                    $priorDate = $this->decided_at;
                }
                $steps[] = [
                    'key' => 'decision_prior',
                    'label' => $decisionLabel($prior),
                    'date' => $priorDate,
                    'state' => 'done',
                    'note' => $decisionNote($prior),
                ];
            } elseif ($this->decided_at) {
                $steps[] = [
                    'key' => 'decision_prior',
                    'label' => __('claims.timeline.decision_recorded'),
                    'date' => $this->decided_at,
                    'state' => 'done',
                    'note' => null,
                ];
            }
        } else {
            if (in_array($status, ['approved', 'rejected', 'paid'], true)) {
                $steps[] = [
                    'key' => 'decision',
                    'label' => $decisionLabel($status),
                    'date' => $this->paid_at ?? $this->decided_at ?? $this->updated_at,
                    'state' => 'active',
                    'note' => $decisionNote($status),
                ];
            } elseif ($status === 'closed') {
                if ($this->decided_at) {
                    $steps[] = [
                        'key' => 'decision',
                        'label' => __('claims.timeline.decision_recorded'),
                        'date' => $this->decided_at,
                        'state' => 'done',
                        'note' => __('claims.timeline.decision_recorded_note'),
                    ];
                }
            } else {
                $steps[] = [
                    'key' => 'decision',
                    'label' => __('claims.timeline.decision'),
                    'date' => null,
                    'state' => 'upcoming',
                    'note' => __('claims.timeline.decision_pending_note'),
                ];
            }
        }

        // 4. Appeal trail.
        if ($appealed) {
            $appealDate = $this->appealed_at ?? $this->updated_at;
            $appealState = ($status === 'appealed' && ! $this->appeal_resolved_at) ? 'active' : 'done';
            $appealNote = null;
            if ($status === 'appealed' && ! $this->appeal_resolved_at) {
                $appealNote = __('claims.timeline.appeal_note', [
                    'date' => $appealDate ? $appealDate->format('M j, Y') : '',
                    'hours' => $hours,
                ]);
            }
            $steps[] = [
                'key' => 'appeal',
                'label' => __('claims.timeline.appeal_received'),
                'date' => $appealDate,
                'state' => $appealState,
                'note' => $appealNote,
            ];

            if ($this->appeal_resolved_at) {
                $steps[] = [
                    'key' => 'appeal_reviewed',
                    'label' => __('claims.timeline.appeal_reviewed'),
                    'date' => $this->appeal_resolved_at,
                    'state' => ($status === 'in_review' && ! $finalAfterAppeal) ? 'active' : 'done',
                    'note' => __('claims.timeline.appeal_reviewed_note'),
                ];
            } elseif (in_array($status, ['open', 'in_review'], true)) {
                $steps[] = [
                    'key' => 'reopened',
                    'label' => __('claims.timeline.reopened'),
                    'date' => $this->updated_at ?? $appealDate,
                    'state' => 'active',
                    'note' => __('claims.timeline.reopened_note', ['hours' => $hours]),
                ];
            }

            if (in_array($status, ['approved', 'rejected', 'paid'], true)) {
                $steps[] = [
                    'key' => 'decision_final',
                    'label' => $decisionLabel($status),
                    'date' => $this->paid_at ?? $this->decided_at ?? $this->updated_at,
                    'state' => 'active',
                    'note' => $decisionNote($status),
                ];
            }
        }

        // 5. Closed.
        if ($status === 'closed') {
            $steps[] = [
                'key' => 'closed',
                'label' => __('claims.timeline.closed'),
                'date' => $this->updated_at,
                'state' => 'active',
                'note' => __('claims.timeline.closed_note'),
            ];
        }

        // Guarantee exactly one highlighted step, even for unusual legacy rows.
        $active = array_values(array_filter($steps, fn ($s) => $s['state'] === 'active'));
        if (count($active) === 0 && $steps !== []) {
            $steps[count($steps) - 1]['state'] = 'active';
        } elseif (count($active) > 1) {
            $lastKey = $active[count($active) - 1]['key'];
            foreach ($steps as &$step) {
                if ($step['state'] === 'active' && $step['key'] !== $lastKey) {
                    $step['state'] = 'done';
                }
            }
            unset($step);
        }

        return $steps;
    }
}
