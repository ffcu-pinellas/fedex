<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DeliveryChangeRequest;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Delivery-change rules, fees and application logic (C1).
 *
 * Public contract used by the admin UI, the user portal and the Telegram bot:
 *   - apply(DeliveryChangeRequest $request, string $actor = 'admin'): void
 *   - decline(DeliveryChangeRequest $request, string $actor = 'admin', ?string $note = null): void
 * Both are idempotent where it is safe to be (re-applying an applied request is
 * a no-op; declining an already-declined request only updates the note).
 */
class DeliveryChangeService
{
    public const EVENT_TYPE = 'delivery_change';

    /** Statuses after which no online delivery change is possible. */
    public const CLOSED_STATUSES = ['delivered', 'cancelled', 'returned'];

    /** Options that must be requested before the package goes out for delivery. */
    public const PRE_DELIVERY_ONLY = [
        DeliveryChangeRequest::TYPE_RESCHEDULE,
        DeliveryChangeRequest::TYPE_HOLD_LOCATION,
        DeliveryChangeRequest::TYPE_HOLD_UNTIL,
    ];

    // Setting keys owned by this feature.
    public const KEY_ENABLED = 'delivery_changes_enabled';
    public const KEY_OPTIONS = 'delivery_change_options';
    public const KEY_FEE = 'delivery_change_fee';
    public const KEY_FEES = 'delivery_change_fees';
    public const KEY_REQUIRE_APPROVAL = 'delivery_changes_require_approval';
    public const KEY_CUTOFF_NOTE = 'delivery_change_cutoff_note';
    public const KEY_HOLD_INSTRUCTIONS = 'delivery_change_hold_instructions';
    public const KEY_HOLD_DAYS = 'delivery_change_hold_days';

    public const SECTION = 'delivery';

    // ------------------------------------------------------------------
    // Settings
    // ------------------------------------------------------------------

    /** @return array<string,mixed> */
    public function settings(): array
    {
        $enabled = $this->truthy(Setting::getValue(self::KEY_ENABLED, '1'));
        $rawOptions = Setting::getValue(self::KEY_OPTIONS, null);
        if ($rawOptions === null) {
            $options = DeliveryChangeRequest::TYPES;
        } else {
            $options = array_values(array_intersect(
                DeliveryChangeRequest::TYPES,
                array_filter(array_map('trim', explode(',', (string) $rawOptions)))
            ));
        }

        return [
            'enabled' => $enabled,
            'enabled_options' => $options,
            'fee' => $this->defaultFee(),
            'fees' => $this->feeOverrides(),
            'require_approval' => $this->requiresApproval(),
            'cutoff_note' => (string) (Setting::getValue(self::KEY_CUTOFF_NOTE, '') ?: __('delivery.defaults.cutoff_note')),
            'hold_instructions' => (string) (Setting::getValue(self::KEY_HOLD_INSTRUCTIONS, '') ?: __('delivery.defaults.hold_instructions')),
            'hold_days' => $this->holdDays(),
        ];
    }

    public function isEnabled(): bool
    {
        return $this->truthy(Setting::getValue(self::KEY_ENABLED, '1'));
    }

    public function requiresApproval(): bool
    {
        return $this->truthy(Setting::getValue(self::KEY_REQUIRE_APPROVAL, '1'));
    }

    public function holdDays(): int
    {
        return max(1, min(60, (int) (Setting::getValue(self::KEY_HOLD_DAYS, '7') ?: 7)));
    }

    public function cutoffNote(): string
    {
        return (string) (Setting::getValue(self::KEY_CUTOFF_NOTE, '') ?: __('delivery.defaults.cutoff_note'));
    }

    public function holdInstructions(): string
    {
        return (string) (Setting::getValue(self::KEY_HOLD_INSTRUCTIONS, '') ?: __('delivery.defaults.hold_instructions'));
    }

    /** @return string[] */
    public function enabledOptions(): array
    {
        $raw = Setting::getValue(self::KEY_OPTIONS, null);
        if ($raw === null) {
            return DeliveryChangeRequest::TYPES;
        }

        return array_values(array_intersect(
            DeliveryChangeRequest::TYPES,
            array_filter(array_map('trim', explode(',', (string) $raw)))
        ));
    }

    public function defaultFee(): float
    {
        $raw = Setting::getValue(self::KEY_FEE, '0');
        return is_numeric($raw) ? max(0.0, round((float) $raw, 2)) : 0.0;
    }

    /** @return array<string,float> per-option fee overrides */
    public function feeOverrides(): array
    {
        $raw = Setting::getValue(self::KEY_FEES, '');
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (! is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $type => $fee) {
            $key = DeliveryChangeRequest::normalizeType((string) $type);
            if (in_array($key, DeliveryChangeRequest::TYPES, true) && is_numeric($fee)) {
                $out[$key] = max(0.0, round((float) $fee, 2));
            }
        }

        return $out;
    }

    public function feeFor(string $type): float
    {
        $type = DeliveryChangeRequest::normalizeType($type);
        $overrides = $this->feeOverrides();

        return array_key_exists($type, $overrides) ? (float) $overrides[$type] : $this->defaultFee();
    }

    public function feeDisplay(float|int|string $fee): string
    {
        $amount = (float) $fee;

        return $amount > 0 ? '$' . number_format($amount, 2) : __('delivery.free');
    }

    /**
     * Persist the admin settings panel. Input is the already-validated payload.
     *
     * @param  array<string,mixed>  $data
     * @return string[] changed setting keys
     */
    public function saveSettings(array $data): array
    {
        $options = array_values(array_intersect(
            DeliveryChangeRequest::TYPES,
            array_map('strval', (array) ($data['options'] ?? []))
        ));

        $overrides = [];
        foreach ((array) ($data['fees'] ?? []) as $type => $fee) {
            $key = DeliveryChangeRequest::normalizeType((string) $type);
            if (! in_array($key, DeliveryChangeRequest::TYPES, true)) {
                continue;
            }
            if ($fee === null || $fee === '') {
                continue;
            }
            $overrides[$key] = max(0.0, round((float) $fee, 2));
        }

        $values = [
            self::KEY_ENABLED => ! empty($data['enabled']) ? '1' : '0',
            self::KEY_OPTIONS => implode(',', $options),
            self::KEY_FEE => number_format(max(0.0, (float) ($data['fee'] ?? 0)), 2, '.', ''),
            self::KEY_FEES => json_encode($overrides, JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT),
            self::KEY_REQUIRE_APPROVAL => ! empty($data['require_approval']) ? '1' : '0',
            self::KEY_CUTOFF_NOTE => trim((string) ($data['cutoff_note'] ?? '')),
            self::KEY_HOLD_INSTRUCTIONS => trim((string) ($data['hold_instructions'] ?? '')),
            self::KEY_HOLD_DAYS => (string) max(1, min(60, (int) ($data['hold_days'] ?? 7))),
        ];

        $changed = [];
        foreach ($values as $key => $value) {
            $type = $key === self::KEY_REQUIRE_APPROVAL || $key === self::KEY_ENABLED ? 'bool' : 'string';
            $before = Setting::getValue($key, null);
            if ((string) $before !== (string) $value) {
                $changed[] = $key;
            }
            Setting::setValue($key, $value, $type, self::SECTION);
        }
        Setting::flushCache();

        return $changed;
    }

    // ------------------------------------------------------------------
    // Availability / options
    // ------------------------------------------------------------------

    public function isClosed(Shipment $shipment): bool
    {
        return in_array((string) $shipment->status, self::CLOSED_STATUSES, true);
    }

    /**
     * Null when the option can be requested right now, otherwise a machine
     * reason key: globally_disabled | disabled | closed | out_for_delivery |
     * signature_released | unknown.
     */
    public function unavailableReason(Shipment $shipment, string $type): ?string
    {
        $type = DeliveryChangeRequest::normalizeType($type);
        if (! in_array($type, DeliveryChangeRequest::TYPES, true)) {
            return 'unknown';
        }
        if (! $this->isEnabled()) {
            return 'globally_disabled';
        }
        if (! in_array($type, $this->enabledOptions(), true)) {
            return 'disabled';
        }
        if ($this->isClosed($shipment)) {
            return 'closed';
        }
        if (in_array($type, self::PRE_DELIVERY_ONLY, true) && $shipment->status === 'out_for_delivery') {
            return 'out_for_delivery';
        }
        if ($type === DeliveryChangeRequest::TYPE_RELEASE_SIGNATURE && $shipment->remote_sign) {
            return 'signature_released';
        }

        return null;
    }

    public function isAvailable(Shipment $shipment, string $type): bool
    {
        return $this->unavailableReason($shipment, $type) === null;
    }

    /** Plain-English availability note for an option, given the shipment's current state. */
    public function availabilityNote(Shipment $shipment, string $type): string
    {
        $type = DeliveryChangeRequest::normalizeType($type);
        $reason = $this->unavailableReason($shipment, $type);

        if ($reason === null) {
            $key = 'delivery.option_notes.' . $type;
            $note = __($key);

            return $note === $key ? '' : $note;
        }

        return match ($reason) {
            'closed' => __('delivery.unavailable.closed', ['status' => strtolower($shipment->statusLabel())]),
            'out_for_delivery' => __('delivery.unavailable.out_for_delivery'),
            'signature_released' => __('delivery.unavailable.signature_released'),
            'globally_disabled' => __('delivery.unavailable.globally_disabled'),
            'disabled' => __('delivery.unavailable.disabled'),
            default => __('delivery.unavailable.unknown'),
        };
    }

    /**
     * Every configurable option with its fee, availability and plain-English note.
     *
     * @return array<int,array{type:string,label:string,help:string,fee:float,fee_display:string,available:bool,enabled:bool,note:string,reason:?string}>
     */
    public function optionsFor(Shipment $shipment, ?User $user = null): array
    {
        $enabledOptions = $this->enabledOptions();
        $out = [];
        foreach (DeliveryChangeRequest::TYPES as $type) {
            $fee = $this->feeFor($type);
            $reason = $this->unavailableReason($shipment, $type);
            $out[] = [
                'type' => $type,
                'label' => __('delivery.types.' . $type),
                'help' => __('delivery.option_help.' . $type),
                'fee' => $fee,
                'fee_display' => $this->feeDisplay($fee),
                'available' => $reason === null,
                'enabled' => in_array($type, $enabledOptions, true),
                'note' => $this->availabilityNote($shipment, $type),
                'reason' => $reason,
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Create
    // ------------------------------------------------------------------

    /**
     * Validate and store a new request. Auto-approves + applies it when the
     * admin has switched `delivery_changes_require_approval` off.
     *
     * @param  array<string,mixed>  $data  type, requested_for, location_id, neighbour_name, neighbour_address, safe_place, note
     *
     * @throws \InvalidArgumentException when the request is not valid for this shipment
     */
    public function createRequest(Shipment $shipment, array $data, ?User $user = null, string $actor = 'web'): DeliveryChangeRequest
    {
        $type = DeliveryChangeRequest::normalizeType((string) ($data['type'] ?? ''));
        if (! in_array($type, DeliveryChangeRequest::TYPES, true)) {
            throw new \InvalidArgumentException(__('delivery.errors.unknown_option'));
        }
        $reason = $this->unavailableReason($shipment, $type);
        if ($reason !== null) {
            throw new \InvalidArgumentException($this->availabilityNote($shipment, $type));
        }

        $attributes = $this->attributesFor($shipment, $type, $data);

        return DB::transaction(function () use ($shipment, $attributes, $user, $actor, $type) {
            $request = DeliveryChangeRequest::create(array_merge($attributes, [
                'shipment_id' => $shipment->id,
                'user_id' => $user?->id ?? $shipment->user_id,
                'type' => $type,
                'fee' => $this->feeFor($type),
                'status' => DeliveryChangeRequest::STATUS_PENDING,
            ]));

            AuditLog::record('delivery_change.requested', $request, [
                'shipment_id' => $shipment->id,
                'tracking_number' => $shipment->tracking_number,
                'type' => $type,
                'summary' => $request->summary(),
                'fee' => (float) $request->fee,
                'actor' => $actor,
                'requires_approval' => $this->requiresApproval(),
            ]);

            if (! $this->requiresApproval()) {
                $this->apply($request->fresh(['shipment', 'location']), $actor === 'web' ? 'auto' : $actor);
            }

            return $request->fresh(['shipment', 'location', 'user']);
        });
    }

    /**
     * Per-type field validation + normalisation.
     *
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     *
     * @throws \InvalidArgumentException
     */
    private function attributesFor(Shipment $shipment, string $type, array $data): array
    {
        $note = isset($data['note']) && trim((string) $data['note']) !== '' ? Str::limit(trim((string) $data['note']), 1000, '') : null;
        $tomorrow = Carbon::today()->addDay()->startOfDay();
        $requestedFor = ! empty($data['requested_for']) ? Carbon::parse((string) $data['requested_for'])->startOfDay() : null;

        $base = ['note' => $note, 'requested_for' => null, 'location_id' => null, 'neighbour_name' => null, 'neighbour_address' => null, 'safe_place' => null];

        switch ($type) {
            case DeliveryChangeRequest::TYPE_RESCHEDULE:
                if (! $requestedFor || $requestedFor->lt($tomorrow)) {
                    throw new \InvalidArgumentException(__('delivery.errors.date_too_soon'));
                }
                $base['requested_for'] = $requestedFor->toDateString();
                break;

            case DeliveryChangeRequest::TYPE_HOLD_LOCATION:
                $location = $this->activeLocation($data['location_id'] ?? null);
                if (! $location) {
                    throw new \InvalidArgumentException(__('delivery.errors.choose_location'));
                }
                $base['location_id'] = $location->id;
                break;

            case DeliveryChangeRequest::TYPE_HOLD_UNTIL:
                if (! $requestedFor || $requestedFor->lt($tomorrow)) {
                    throw new \InvalidArgumentException(__('delivery.errors.hold_date_too_soon'));
                }
                $base['requested_for'] = $requestedFor->toDateString();
                if (! empty($data['location_id'])) {
                    $location = $this->activeLocation($data['location_id']);
                    if (! $location) {
                        throw new \InvalidArgumentException(__('delivery.errors.choose_location'));
                    }
                    $base['location_id'] = $location->id;
                }
                break;

            case DeliveryChangeRequest::TYPE_NEIGHBOUR:
                $name = trim((string) ($data['neighbour_name'] ?? ''));
                $address = trim((string) ($data['neighbour_address'] ?? ''));
                if ($name === '') {
                    throw new \InvalidArgumentException(__('delivery.errors.neighbour_name_required'));
                }
                if ($address === '') {
                    throw new \InvalidArgumentException(__('delivery.errors.neighbour_address_required'));
                }
                $base['neighbour_name'] = Str::limit($name, 120, '');
                $base['neighbour_address'] = Str::limit($address, 255, '');
                break;

            case DeliveryChangeRequest::TYPE_SAFE_PLACE:
                $place = trim((string) ($data['safe_place'] ?? ''));
                if ($place === '') {
                    throw new \InvalidArgumentException(__('delivery.errors.safe_place_required'));
                }
                $base['safe_place'] = Str::limit($place, 500, '');
                break;

            case DeliveryChangeRequest::TYPE_RELEASE_SIGNATURE:
                // Nothing extra to capture.
                break;
        }

        return $base;
    }

    private function activeLocation($id): ?Location
    {
        if (! is_numeric($id)) {
            return null;
        }

        return Location::where('id', (int) $id)->where('is_active', true)->first();
    }

    // ------------------------------------------------------------------
    // Apply / decline
    // ------------------------------------------------------------------

    /**
     * Approve + apply a delivery change to its shipment.
     *
     * @param  string  $actor  'admin', 'telegram', 'auto', ... (recorded in audit/event)
     *
     * @throws \RuntimeException when the request cannot be applied any more
     */
    public function apply(DeliveryChangeRequest $request, string $actor = 'admin'): void
    {
        $request->loadMissing(['shipment', 'location', 'user']);
        $shipment = $request->shipment;
        if (! $shipment) {
            throw new \RuntimeException(__('delivery.errors.shipment_missing'));
        }

        // Safe idempotency: an already-applied request is a no-op.
        if ($request->status === DeliveryChangeRequest::STATUS_APPROVED && $request->applied_at !== null) {
            return;
        }
        if ($request->status === DeliveryChangeRequest::STATUS_DECLINED) {
            throw new \RuntimeException(__('delivery.errors.declined_cannot_apply'));
        }
        if ($request->status === DeliveryChangeRequest::STATUS_CANCELLED) {
            throw new \RuntimeException(__('delivery.errors.cancelled_cannot_apply'));
        }

        $type = DeliveryChangeRequest::normalizeType($request->type);
        if (! in_array($type, DeliveryChangeRequest::TYPES, true)) {
            throw new \RuntimeException(__('delivery.errors.unknown_option'));
        }
        if ($this->isClosed($shipment)) {
            throw new \RuntimeException(__('delivery.errors.shipment_closed_apply', ['status' => strtolower($shipment->statusLabel())]));
        }
        if (in_array($type, self::PRE_DELIVERY_ONLY, true) && $shipment->status === 'out_for_delivery') {
            throw new \RuntimeException(__('delivery.unavailable.out_for_delivery'));
        }

        $old = $shipment->only([
            'status', 'estimated_delivery_at', 'hold_location_id', 'hold_reason',
            'delivery_instructions', 'remote_sign', 'pod_location', 'pod_by', 'delivered_at', 'pod_at',
        ]);

        $summary = $this->applySummary($request, $type);
        $actorUser = auth()->user();
        $actorUser = $actorUser instanceof User ? $actorUser : null;

        DB::transaction(function () use ($request, $shipment, $type, $summary, $actor, $actorUser, $old) {
            $this->applyToShipment($request, $shipment, $type);
            $shipment->save();

            // Timeline event: "Delivery change approved: …" at the hold location
            // (when there is one) or at "Customer request".
            $eventLocation = $this->eventLocation($request, $shipment);
            ShipmentService::addEvent($shipment, array_merge([
                'type' => self::EVENT_TYPE,
                'remark_visible' => 'Delivery change approved: ' . $summary . '.',
                'remark_internal' => 'Request #' . $request->id . ' applied by ' . $actor . '.',
                'event_at' => now(),
            ], $eventLocation), $actorUser);

            $request->forceFill([
                'status' => DeliveryChangeRequest::STATUS_APPROVED,
                'fee' => $request->fee !== null ? $request->fee : $this->feeFor($type),
                'reviewed_by' => $actorUser?->isStaff() ? $actorUser->id : $request->reviewed_by,
                'reviewed_at' => $request->reviewed_at ?? now(),
                'applied_at' => now(),
            ])->save();

            AuditLog::record('delivery_change.approved', $request, [
                'shipment_id' => $shipment->id,
                'tracking_number' => $shipment->tracking_number,
                'type' => $type,
                'summary' => $summary,
                'fee' => (float) $request->fee,
                'actor' => $actor,
                'old' => $old,
                'new' => $shipment->only(array_keys($old)),
                'event_type' => self::EVENT_TYPE,
            ]);

            $this->notifyCustomer($shipment, $request, 'approved', $summary);
            $this->notifyTrackingService($shipment, $old);
        });
    }

    /**
     * Decline a pending request without touching the shipment.
     *
     * @param  string  $actor  'admin', 'telegram', ...
     */
    public function decline(DeliveryChangeRequest $request, string $actor = 'admin', ?string $note = null): void
    {
        $request->loadMissing(['shipment', 'user']);

        if ($request->status === DeliveryChangeRequest::STATUS_APPROVED && $request->applied_at !== null) {
            throw new \RuntimeException(__('delivery.errors.approved_cannot_decline'));
        }
        if ($request->status === DeliveryChangeRequest::STATUS_DECLINED) {
            if ($note !== null && trim($note) !== '' && trim($note) !== (string) $request->admin_note) {
                $request->forceFill(['admin_note' => Str::limit(trim($note), 1000, '')])->save();
            }

            return;
        }

        $note = $note !== null && trim($note) !== '' ? Str::limit(trim($note), 1000, '') : $request->admin_note;
        $actorUser = auth()->user();
        $actorUser = $actorUser instanceof User ? $actorUser : null;

        DB::transaction(function () use ($request, $actor, $note, $actorUser) {
            $request->forceFill([
                'status' => DeliveryChangeRequest::STATUS_DECLINED,
                'admin_note' => $note,
                'reviewed_by' => $actorUser?->isStaff() ? $actorUser->id : $request->reviewed_by,
                'reviewed_at' => now(),
            ])->save();

            $shipment = $request->shipment;
            AuditLog::record('delivery_change.declined', $request, [
                'shipment_id' => $request->shipment_id,
                'tracking_number' => $shipment?->tracking_number,
                'type' => DeliveryChangeRequest::normalizeType($request->type),
                'summary' => $request->summary(),
                'note' => $note,
                'actor' => $actor,
            ]);

            if ($shipment) {
                $this->notifyCustomer($shipment, $request, 'declined', $request->summary(), $note);
            }
        });
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /** @return array<string,mixed> */
    private function applyToShipment(DeliveryChangeRequest $request, Shipment $shipment, string $type): void
    {
        $location = $request->location_id ? ($request->location ?? Location::find($request->location_id)) : null;

        switch ($type) {
            case DeliveryChangeRequest::TYPE_RESCHEDULE:
                $shipment->estimated_delivery_at = $this->deliveryDate($request, $shipment);
                // A reschedule lifts a previous customer hold once the new date is set.
                if ($shipment->hold_reason === 'Customer hold request') {
                    $shipment->hold_reason = null;
                    if ($shipment->status === 'on_hold') {
                        $shipment->status = 'in_transit';
                    }
                }
                break;

            case DeliveryChangeRequest::TYPE_HOLD_LOCATION:
                $shipment->hold_location_id = $location?->id;
                $shipment->status = 'on_hold';
                $shipment->hold_reason = 'Customer hold request';
                break;

            case DeliveryChangeRequest::TYPE_HOLD_UNTIL:
                $shipment->hold_reason = 'Customer hold request';
                $shipment->estimated_delivery_at = $this->deliveryDate($request, $shipment);
                if ($location) {
                    $shipment->hold_location_id = $location->id;
                }
                $shipment->status = 'on_hold';
                break;

            case DeliveryChangeRequest::TYPE_NEIGHBOUR:
                $line = __('delivery.instructions.neighbour', [
                    'name' => (string) $request->neighbour_name,
                    'address' => (string) $request->neighbour_address,
                ]);
                $shipment->delivery_instructions = $this->appendInstruction($shipment->delivery_instructions, $line);
                break;

            case DeliveryChangeRequest::TYPE_SAFE_PLACE:
                $line = __('delivery.instructions.safe_place', ['place' => (string) $request->safe_place]);
                $shipment->delivery_instructions = $this->appendInstruction($shipment->delivery_instructions, $line);
                break;

            case DeliveryChangeRequest::TYPE_RELEASE_SIGNATURE:
                $shipment->remote_sign = true;
                break;
        }
    }

    /** New estimated-delivery timestamp: requested date, keeping the existing time-of-day. */
    private function deliveryDate(DeliveryChangeRequest $request, Shipment $shipment): ?Carbon
    {
        if (! $request->requested_for) {
            return $shipment->estimated_delivery_at;
        }
        $time = $shipment->estimated_delivery_at ?: Carbon::parse('17:00');
        $date = $request->requested_for->copy();

        return $date->setTime((int) $time->hour, (int) $time->minute, 0);
    }

    private function appendInstruction(?string $existing, string $line): string
    {
        $existing = trim((string) $existing);

        return $existing === '' ? $line : $existing . "\n" . $line;
    }

    /** @return array<string,mixed> */
    private function eventLocation(DeliveryChangeRequest $request, Shipment $shipment): array
    {
        $location = $request->location_id
            ? ($request->location ?? Location::find($request->location_id))
            : ($shipment->hold_location_id ? Location::find($shipment->hold_location_id) : null);

        if ($location) {
            return [
                'location_id' => $location->id,
                'city' => $location->city,
                'state' => $location->state,
                'country' => $location->country ?: 'US',
                'facility_code' => $location->code,
            ];
        }

        return [
            'city' => __('delivery.event_location_customer_request'),
            'state' => null,
            'country' => null,
            'facility_code' => null,
        ];
    }

    private function applySummary(DeliveryChangeRequest $request, string $type): string
    {
        // Reuse the model's human summary; it reads the request's location relation.
        return $request->summary();
    }

    /** Best-effort in-app notification (never breaks the approval). */
    private function notifyCustomer(Shipment $shipment, DeliveryChangeRequest $request, string $outcome, string $summary, ?string $note = null): void
    {
        try {
            $userId = $shipment->user_id ?? $request->user_id;
            if (! $userId) {
                return;
            }
            $approved = $outcome === 'approved';
            $title = $approved
                ? __('delivery.notify.approved_title', ['tracking' => $shipment->tracking_number])
                : __('delivery.notify.declined_title', ['tracking' => $shipment->tracking_number]);
            $body = $approved
                ? __('delivery.notify.approved_body', ['summary' => $summary])
                : __('delivery.notify.declined_body', ['summary' => $summary, 'note' => $note ?: __('delivery.notify.no_reason')]);
            UserNotification::create([
                'user_id' => $userId,
                'type' => 'delivery_change',
                'title' => $title,
                'body' => $body,
                'shipment_id' => $shipment->id,
                'tracking_number' => $shipment->tracking_number,
                'data' => ['request_id' => $request->id, 'outcome' => $outcome, 'summary' => $summary],
            ]);
        } catch (\Throwable) {
            // notifications are best-effort
        }
    }

    /**
     * Optional hook: TrackingNotificationService is owned by another feature;
     * call it only when present (guarded, never breaks approval).
     *
     * @param  array<string,mixed>  $old
     */
    private function notifyTrackingService(Shipment $shipment, array $old): void
    {
        try {
            $class = 'App\\Services\\TrackingNotificationService';
            if (class_exists($class) && method_exists($class, 'shipmentStatusChanged')) {
                app($class)->shipmentStatusChanged($shipment, $old);
            }
        } catch (\Throwable) {
            // optional integration
        }
    }

    private function truthy($value): bool
    {
        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }
}
