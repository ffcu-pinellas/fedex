<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Shipment;
use App\Models\TrackingNumber;
use Illuminate\Support\Str;

/**
 * Shipment / tracking-number invalidation (ship-ops).
 *
 * A single place used by the admin UI (ShipmentInvalidationController), the
 * admin tracking-number list and the Telegram control surface. Invalidating a
 * tracking number:
 *   - stamps the shipment with invalidated_at + invalidated_reason,
 *   - sets the shipment status to "cancelled" (delivered_at and POD stay),
 *   - marks the linked tracking_numbers row "invalid" (or "void" if already void)
 *     so public tracking hides it immediately,
 *   - writes an audit entry (shipment.invalidated).
 *
 * Restoring reverses the invalidation: the shipment goes back to
 * "label_created", the tracking row goes back to "assigned" (or "available"
 * for a pool-only number) and an audit entry (shipment.restored) is written.
 * Both operations are idempotent and never delete rows, events or proof.
 *
 * Accepted subject: a Shipment model or a tracking-number string (spaces and
 * dashes are normalised). A pool-only tracking number (no shipment) is still
 * invalidated and returns null, matching the "shipment or null" contract.
 */
class ShipmentInvalidationService
{
    /** Audit actor labels that should not be mistaken for a staff user id. */
    public const ACTOR_ADMIN = 'admin';
    public const ACTOR_TELEGRAM = 'telegram';

    /**
     * Invalidate a shipment (or a pool-only tracking number) and its tracking
     * number. Returns the invalidated shipment, or null when only a tracking
     * number row was found / nothing matched.
     */
    public function invalidate(Shipment|string $shipmentOrTrackingNumber, ?string $reason = null, string $actor = 'admin'): ?Shipment
    {
        $reason = $this->normalizeReason($reason);
        [$shipment, $tracking] = $this->resolve($shipmentOrTrackingNumber);

        // Legacy / manually-created shipments may not have a tracking-number
        // pool row. Create one so the number is hidden from public tracking
        // even before any shipment-level exclusion, and so the tracking list
        // can show/reactivate it.
        if ($shipment && ! $tracking) {
            $tracking = $this->ensureTrackingRow($shipment);
        }

        if ($shipment) {
            // Already invalidated: do not move timestamps or duplicate the audit
            // row, but repair a tracking row that is still usable.
            if ($shipment->invalidated_at !== null) {
                $this->markTrackingInvalid($tracking, $shipment->invalidated_reason ?? $reason);

                return $shipment;
            }

            $previousStatus = $shipment->status;

            $shipment->forceFill([
                'invalidated_at' => now(),
                'invalidated_reason' => $reason,
                'status' => 'cancelled',
            ])->save();

            $this->markTrackingInvalid($tracking, $reason);

            AuditLog::record('shipment.invalidated', $shipment, [
                'reason' => $reason,
                'by' => $actor,
                'tracking_number' => $shipment->tracking_number,
                'previous_status' => $previousStatus,
            ]);

            return $shipment;
        }

        // No shipment, but a tracking-number pool row exists: nullify the number.
        if ($tracking) {
            if (in_array($tracking->status, ['invalid', 'void'], true)) {
                return null;
            }

            $this->markTrackingInvalid($tracking, $reason);

            AuditLog::record('tracking.invalidated', $tracking, [
                'reason' => $reason,
                'by' => $actor,
                'tracking_number' => $tracking->number,
            ]);
        }

        return null;
    }

    /**
     * Restore a previously invalidated shipment (or a tracking-number row that
     * was invalidated on its own). Idempotent: restoring something that is not
     * invalidated changes nothing and writes no audit row.
     */
    public function restore(Shipment|string $shipmentOrTrackingNumber, string $actor = 'admin'): ?Shipment
    {
        [$shipment, $tracking] = $this->resolve($shipmentOrTrackingNumber);

        if ($shipment) {
            $shipmentWasInvalidated = $shipment->invalidated_at !== null;
            $trackingWasInvalid = $tracking !== null && in_array($tracking->status, ['invalid', 'void'], true);

            if (! $shipmentWasInvalidated && ! $trackingWasInvalid) {
                return $shipment;
            }

            $previousStatus = $shipment->status;
            $previousReason = $shipment->invalidated_reason;

            $shipment->forceFill([
                'invalidated_at' => null,
                'invalidated_reason' => null,
                'status' => 'label_created',
            ])->save();

            if ($trackingWasInvalid && $tracking) {
                $this->reactivateTracking($tracking, linkedToShipment: true);
            }

            AuditLog::record('shipment.restored', $shipment, [
                'by' => $actor,
                'tracking_number' => $shipment->tracking_number,
                'previous_status' => $previousStatus,
                'previous_reason' => $previousReason,
                'restored_status' => 'label_created',
            ]);

            return $shipment;
        }

        // Pool-only tracking number: reactivate it when it is invalid/void.
        if ($tracking && in_array($tracking->status, ['invalid', 'void'], true)) {
            $this->reactivateTracking($tracking);

            AuditLog::record('tracking.reactivated', $tracking, [
                'by' => $actor,
                'tracking_number' => $tracking->number,
            ]);
        }

        return null;
    }

    /**
     * Resolve the subject to [shipment, tracking-number row].
     *
     * @return array{0: ?Shipment, 1: ?TrackingNumber}
     */
    private function resolve(Shipment|string $subject): array
    {
        if ($subject instanceof Shipment) {
            $tracking = $subject->trackingNumberRecord
                ?: TrackingNumber::where('number', $subject->tracking_number)->first()
                ?: TrackingNumber::where('shipment_id', $subject->id)->first();

            return [$subject, $tracking];
        }

        $normalized = TrackingNumberService::normalize($subject);
        if ($normalized === '') {
            return [null, null];
        }

        $tracking = TrackingNumber::where('number', $normalized)->first();
        $shipment = Shipment::where('tracking_number', $normalized)->first();

        if (! $shipment && $tracking?->shipment_id) {
            $shipment = Shipment::find($tracking->shipment_id);
        }

        if ($shipment && ! $tracking) {
            $tracking = $shipment->trackingNumberRecord
                ?: TrackingNumber::where('number', $shipment->tracking_number)->first()
                ?: TrackingNumber::where('shipment_id', $shipment->id)->first();
        }

        return [$shipment, $tracking];
    }

    /** Create the missing tracking-number row for a shipment so it can be invalidated / restored. */
    private function ensureTrackingRow(Shipment $shipment): TrackingNumber
    {
        $tracking = TrackingNumber::create([
            'number' => $shipment->tracking_number,
            'format' => TrackingNumberService::detectFormat($shipment->tracking_number) ?? '12',
            'service_code' => $shipment->service?->code,
            'status' => 'assigned',
            'shipment_id' => $shipment->id,
        ]);

        if (! $shipment->tracking_number_id) {
            $shipment->forceFill(['tracking_number_id' => $tracking->id])->save();
        }

        return $tracking;
    }

    /** Mark a still-usable tracking row invalid, keeping any existing void status. */
    private function markTrackingInvalid(?TrackingNumber $tracking, ?string $reason): void
    {
        if (! $tracking || in_array($tracking->status, ['invalid', 'void'], true)) {
            return;
        }

        $tracking->forceFill([
            'status' => 'invalid',
            // tracking_numbers.invalid_reason is varchar(50); the full reason
            // stays on the shipment and in the audit details.
            'invalid_reason' => $reason !== null ? Str::limit($reason, 50, '') : null,
            'invalidated_at' => now(),
            'invalidated_by' => auth()->check() ? auth()->id() : null,
        ])->save();
    }

    /** Put a tracking row back into the usable pool (assigned when linked). */
    private function reactivateTracking(TrackingNumber $tracking, bool $linkedToShipment = false): void
    {
        $tracking->forceFill([
            'status' => ($linkedToShipment || $tracking->shipment_id) ? 'assigned' : 'available',
            'invalid_reason' => null,
            'invalidated_by' => null,
            'invalidated_at' => null,
        ])->save();
    }

    private function normalizeReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        $reason = trim($reason);

        return $reason === '' ? null : Str::limit($reason, 255, '');
    }
}
