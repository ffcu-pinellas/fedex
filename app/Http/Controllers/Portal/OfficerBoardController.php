<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Api\TelegramWebhookController;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Shipment;
use App\Services\ShipmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class OfficerBoardController extends Controller
{
    private const COLUMNS = [
        'New labels' => ['label_created', 'pickup_scheduled'],
        'In transit' => ['picked_up', 'in_transit'],
        'Out for delivery' => ['out_for_delivery'],
        'Needs attention' => ['exception', 'on_hold'],
        'Delivered today' => ['delivered'],
    ];

    public function board(Request $request)
    {
        $user = $request->user();
        $columns = [];
        foreach (self::COLUMNS as $label => $statuses) {
            $q = Shipment::with(['service', 'user'])->whereIn('status', $statuses);
            if (!$user->isAdmin()) {
                $q->where(fn ($w) => $w->where('officer_id', $user->id)->orWhereNull('officer_id'));
            }
            if ($label === 'Delivered today') {
                $q->whereDate('delivered_at', today());
            }
            $columns[$label] = $q->latest()->take(30)->get();
        }
        return view('officer.board', [
            'columns' => $columns,
            'statuses' => Shipment::STATUSES,
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
            'podEnabled' => Setting::getValue('pod_enabled', '1') === '1',
        ]);
    }

    /** Drag-and-drop / quick status move (posts a tracking event). */
    public function move(Request $request, Shipment $shipment)
    {
        abort_unless($request->user()->isAdmin() || $shipment->officer_id === $request->user()->id || $shipment->officer_id === null, 403);
        $data = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', array_keys(Shipment::STATUSES))],
            'location_id' => ['nullable', 'exists:locations,id'],
        ]);
        if (!$shipment->officer_id && !$request->user()->isAdmin()) {
            $shipment->forceFill(['officer_id' => $request->user()->id])->save();
        }
        $eventType = match ($data['status']) {
            'label_created', 'pickup_scheduled', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'exception', 'on_hold', 'returned', 'cancelled' => $data['status'],
            default => 'in_transit',
        };
        $loc = !empty($data['location_id']) ? Location::find($data['location_id']) : null;
        ShipmentService::addEvent($shipment, [
            'type' => $eventType,
            'location_id' => $data['location_id'] ?? null,
            'city' => $loc?->city,
            'state' => $loc?->state,
            'country' => $loc?->country ?? 'US',
            'facility_code' => $loc?->code,
            'remark_visible' => 'Status updated to ' . $shipment->statusLabel() . ' by ' . $request->user()->name . '.',
            'event_at' => now(),
        ], $request->user());
        AuditLog::record('shipment.board_move', $shipment, ['status' => $data['status']]);
        return back()->with('success', "Shipment {$shipment->tracking_number} moved to {$shipment->statusLabel()}.");
    }

    /** Proof of delivery: photo upload and/or signature pad capture. */
    public function pod(Request $request, Shipment $shipment)
    {
        if (Setting::getValue('pod_enabled', '1') !== '1') {
            return back()->withErrors(['pod' => 'Proof-of-delivery capture is disabled by an administrator.']);
        }
        abort_unless($request->user()->isAdmin() || $shipment->officer_id === $request->user()->id || $shipment->officer_id === null, 403);
        $data = $request->validate([
            'photo' => ['nullable', 'file', 'max:20480', 'mimes:jpg,jpeg,png,webp'],
            'signature' => ['nullable', 'string'],
            'received_by' => ['nullable', 'string', 'max:120'],
        ]);
        // pod_by stores the human-readable signer ("Signed by"); use the name
        // captured on the door step, falling back to the capturing staff member.
        $updates = [
            'pod_by' => !empty($data['received_by']) ? $data['received_by'] : $request->user()->name,
            'pod_at' => now(),
        ];
        if ($request->hasFile('photo')) {
            $updates['pod_photo_path'] = $data['photo']->store("pods/{$shipment->id}", 'local');
            app(\App\Services\ImageThumbnailService::class)->makeForPath($updates['pod_photo_path']);
        }
        if (!empty($data['signature'])) {
            $b64 = preg_replace('/^data:image\/png;base64,/', '', $data['signature']);
            $bin = base64_decode($b64, true);
            if ($bin !== false && $bin !== '') {
                $path = "pods/{$shipment->id}/signature-" . now()->timestamp . '.png';
                Storage::disk('local')->put($path, $bin);
                $updates['pod_signature_path'] = $path;
            }
        }
        if (!isset($updates['pod_photo_path']) && !isset($updates['pod_signature_path'])) {
            return back()->withErrors(['pod' => 'Attach a delivery photo or capture a signature.']);
        }
        $shipment->forceFill($updates)->save();
        AuditLog::record('shipment.pod_uploaded', $shipment, ['received_by' => $data['received_by'] ?? null]);
        if ($shipment->status !== 'delivered') {
            ShipmentService::addEvent($shipment, [
                'type' => 'delivered',
                'remark_visible' => 'Delivered. Proof of delivery captured' . (!empty($data['received_by']) ? ' — received by ' . $data['received_by'] : '') . '.',
                'event_at' => now(),
            ], $request->user());
        }
        try {
            $notify = app(\App\Services\NotifyService::class);
            if ($shipment->user_id) {
                $notify->push($shipment->user, 'pod_uploaded', 'Proof of delivery: ' . $shipment->tracking_number, 'Photo/signature proof was captured on delivery.', (int) $shipment->id, (string) $shipment->tracking_number, []);
            }
        } catch (\Throwable) {
        }
        return back()->with('success', 'Proof of delivery saved for ' . $shipment->tracking_number . '.');
    }

    /** Request an ops approval (Telegram inline buttons) to release a hold or COD. */
    public function releaseRequest(Request $request, Shipment $shipment)
    {
        abort_unless($request->user()->isAdmin() || $shipment->officer_id === $request->user()->id, 403);
        $data = $request->validate(['kind' => ['required', 'in:hold,cod']]);
        $action = $data['kind'] === 'hold' ? 'hold_release' : 'cod_release';
        $prompt = $data['kind'] === 'hold'
            ? "Approve releasing the hold on shipment {$shipment->tracking_number}?"
            : "Approve releasing COD of $" . number_format((float) $shipment->cod_amount, 2) . " on shipment {$shipment->tracking_number}?";
        $pending = TelegramWebhookController::requestApproval($action, Shipment::class, $shipment->id, ['requested_by' => $request->user()->email], $prompt);
        AuditLog::record('shipment.release_requested', $shipment, ['kind' => $data['kind'], 'pending_id' => $pending?->id, 'telegram' => (bool) $pending]);
        return back()->with('success', $pending
            ? 'Approval requested in Telegram (#' . $pending->id . '). Approve it there to release.'
            : 'Telegram approvals are not configured — release matches from Admin → Shipments once enabled.');
    }
}
