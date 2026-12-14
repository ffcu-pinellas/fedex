<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\DeliveryChangeRequest;
use App\Models\Shipment;
use App\Services\DeliveryChangeService;
use Illuminate\Http\Request;

/**
 * Customer-facing delivery change submission (C1).
 *
 * The options form lives on the user shipment page; this endpoint validates
 * the chosen option, records a DeliveryChangeRequest (and auto-applies it when
 * the admin has turned approval off), then returns to the shipment page with
 * the "Your delivery plan" confirmation.
 */
class DeliveryChangeController extends Controller
{
    public function __construct(private DeliveryChangeService $delivery) {}

    public function store(Request $request, Shipment $shipment)
    {
        $user = $request->user();
        abort_unless($user && (int) $shipment->user_id === (int) $user->id, 403);

        $data = $request->validate([
            'type' => ['required', 'string', 'max:40'],
            // Canonical names (also accepted from non-browser callers).
            'requested_for' => ['nullable', 'date'],
            'location_id' => ['nullable', 'integer'],
            // Per-option field names used by the customer form so hidden
            // options never collide when JavaScript is unavailable.
            'reschedule_date' => ['nullable', 'date'],
            'hold_until_date' => ['nullable', 'date'],
            'hold_location_id' => ['nullable', 'integer'],
            'hold_until_location_id' => ['nullable', 'integer'],
            'neighbour_name' => ['nullable', 'string', 'max:120'],
            'neighbour_address' => ['nullable', 'string', 'max:255'],
            'safe_place' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        // Normalise now so old input / errors refer to a canonical option.
        $type = DeliveryChangeRequest::normalizeType((string) $data['type']);
        $data['type'] = $type;

        // Map the option-specific form fields onto the canonical request keys.
        $data['requested_for'] = match ($type) {
            DeliveryChangeRequest::TYPE_RESCHEDULE => $data['reschedule_date'] ?? $data['requested_for'] ?? null,
            DeliveryChangeRequest::TYPE_HOLD_UNTIL => $data['hold_until_date'] ?? $data['requested_for'] ?? null,
            default => null,
        };
        $data['location_id'] = match ($type) {
            DeliveryChangeRequest::TYPE_HOLD_LOCATION => $data['hold_location_id'] ?? $data['location_id'] ?? null,
            DeliveryChangeRequest::TYPE_HOLD_UNTIL => $data['hold_until_location_id'] ?? $data['location_id'] ?? null,
            default => null,
        };

        try {
            $change = $this->delivery->createRequest($shipment, $data, $user, 'web');
        } catch (\InvalidArgumentException $e) {
            return back()->withInput($request->except(['photo', 'signature']))->withErrors(['delivery_change' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput($request->except(['photo', 'signature']))
                ->withErrors(['delivery_change' => __('delivery.errors.submit_failed')]);
        }

        $autoApproved = $change->status === DeliveryChangeRequest::STATUS_APPROVED;

        return redirect()
            ->route('user.shipments.show', $shipment)
            ->with('success', $autoApproved ? __('delivery.flash.auto_approved') : __('delivery.flash.submitted'))
            ->with('delivery_plan_id', $change->id);
    }
}
