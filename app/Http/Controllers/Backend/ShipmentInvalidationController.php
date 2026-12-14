<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\TrackingNumber;
use App\Services\ShipmentInvalidationService;
use Illuminate\Http\Request;

/**
 * Admin tracking control: invalidate / restore a shipment and its tracking
 * number, plus the tracking-number list actions (which route through the same
 * service so the pool row and its shipment always stay in sync).
 */
class ShipmentInvalidationController extends Controller
{
    public function __construct(private readonly ShipmentInvalidationService $invalidation)
    {
    }

    /** POST /portal/admin/shipments/{shipment}/invalidate */
    public function invalidate(Request $request, Shipment $shipment)
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $wasInvalidated = $shipment->isInvalidated();

        $this->invalidation->invalidate($shipment, $data['reason'] ?? null, $this->actor($request));

        return back()->with('success', $wasInvalidated
            ? __('ship_ops.invalidation.flash_already_invalidated', ['tracking' => $shipment->tracking_number])
            : __('ship_ops.invalidation.flash_invalidated', ['tracking' => $shipment->tracking_number]));
    }

    /** POST /portal/admin/shipments/{shipment}/restore */
    public function restore(Request $request, Shipment $shipment)
    {
        $wasInvalidated = $shipment->isInvalidated();

        $this->invalidation->restore($shipment, $this->actor($request));

        return back()->with('success', $wasInvalidated
            ? __('ship_ops.invalidation.flash_restored', ['tracking' => $shipment->tracking_number])
            : __('ship_ops.invalidation.flash_not_invalidated', ['tracking' => $shipment->tracking_number]));
    }

    /**
     * POST /portal/admin/tracking-numbers/{trackingNumber}/invalidate
     *
     * Overrides the legacy handler so the shipment's invalidated_at/reason and
     * status are set through the same service as the shipment page. The form's
     * invalid/void choice is still honoured for the tracking-number row.
     */
    public function invalidateTrackingNumber(Request $request, TrackingNumber $trackingNumber)
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:invalid,void'],
        ]);

        $target = $data['status'] ?? 'invalid';

        $shipment = $this->invalidation->invalidate(
            $trackingNumber->number,
            $data['reason'] ?? null,
            $this->actor($request)
        );

        if ($target === 'void') {
            $fresh = $trackingNumber->fresh();
            if ($fresh && $fresh->status !== 'void') {
                $fresh->forceFill(['status' => 'void'])->save();
            }
        }

        $trackingNumber->refresh();

        if ($shipment) {
            return back()->with('success', __('ship_ops.invalidation.flash_tracking_invalidated_shipment', [
                'tracking' => $trackingNumber->number,
                'shipment_status' => $shipment->statusLabel(),
            ]));
        }

        if (in_array($trackingNumber->status, ['invalid', 'void'], true)) {
            return back()->with('success', __('ship_ops.invalidation.flash_tracking_invalidated', [
                'tracking' => $trackingNumber->number,
            ]));
        }

        return back()->with('error', __('ship_ops.invalidation.flash_tracking_not_found', [
            'tracking' => $trackingNumber->number,
        ]));
    }

    /** POST /portal/admin/tracking-numbers/{trackingNumber}/reactivate (super_admin only, as before). */
    public function reactivateTrackingNumber(Request $request, TrackingNumber $trackingNumber)
    {
        $wasInvalid = in_array($trackingNumber->status, ['invalid', 'void'], true);

        $shipment = $this->invalidation->restore($trackingNumber->number, $this->actor($request));

        $trackingNumber->refresh();

        $restored = $wasInvalid || $shipment !== null;

        return back()->with('success', $restored
            ? __('ship_ops.invalidation.flash_tracking_reactivated', ['tracking' => $trackingNumber->number])
            : __('ship_ops.invalidation.flash_tracking_not_invalidated', ['tracking' => $trackingNumber->number]));
    }

    /** Audit actor label for HTTP actions (admin / super_admin / officer). */
    private function actor(Request $request): string
    {
        return (string) ($request->user()?->role ?: 'admin');
    }
}
