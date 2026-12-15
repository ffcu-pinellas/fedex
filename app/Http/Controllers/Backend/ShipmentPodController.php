<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Shipment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Admin proof-of-delivery editing (C3 + ship-ops).
 *
 * Lets operations upload/replace the private delivery photo and signature,
 * record "Left with / location" (pod_location), "Signed by" (pod_by) and the
 * delivered / proof-captured timestamps. Files keep the existing convention:
 * private `local` disk under pods/{shipment_id}/, referenced by
 * shipments.pod_photo_path / pod_signature_path so the user + public POD
 * endpoints keep working unchanged.
 *
 * Works for any shipment (guest or user-owned) and for any status: uploading
 * proof never changes the shipment status. Individual removals
 * (remove_photo / remove_signature) only touch that one file, so the other
 * proof stays intact; remove_all clears every proof field + the POD dates while
 * leaving the shipment status alone. Every successful change is audited as
 * shipment.pod_updated.
 */
class ShipmentPodController extends Controller
{
    public function update(Request $request, Shipment $shipment)
    {
        $user = $request->user();
        abort_unless($user && $user->isStaff(), 403);

        $data = $request->validate([
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:20480'],
            'signature' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:20480'],
            'pod_location' => ['nullable', 'string', 'max:255'],
            'pod_by' => ['nullable', 'string', 'max:255'],
            'delivered_at' => ['nullable', 'date'],
            'pod_at' => ['nullable', 'date'],
            'remove_photo' => ['nullable', 'boolean'],
            'remove_signature' => ['nullable', 'boolean'],
            'remove_all' => ['nullable', 'boolean'],
        ]);

        $disk = Storage::disk('local');

        // ---- Remove all proof: photo, signature, location, signer and POD dates ----
        // Deliberately does not touch the shipment status (or its events/history).
        if ($request->boolean('remove_all')) {
            $updates = [];
            $changed = [];

            if ($shipment->pod_photo_path) {
                $this->deletePodFile($disk, $shipment->pod_photo_path);
                $updates['pod_photo_path'] = null;
                $changed[] = 'pod_photo_path';
            }
            if ($shipment->pod_signature_path) {
                $this->deletePodFile($disk, $shipment->pod_signature_path);
                $updates['pod_signature_path'] = null;
                $changed[] = 'pod_signature_path';
            }
            foreach (['pod_location', 'pod_by', 'pod_at', 'delivered_at'] as $field) {
                if ($shipment->{$field} !== null && $shipment->{$field} !== '') {
                    $updates[$field] = null;
                    $changed[] = $field;
                }
            }

            if ($updates === []) {
                return back()->with('success', __('ship_ops.pod.flash_nothing_to_remove', [
                    'tracking' => $shipment->tracking_number,
                ]));
            }

            $shipment->forceFill($updates)->save();

            AuditLog::record('shipment.pod_updated', $shipment, [
                'changed' => $changed,
                'remove_all' => true,
                'pod_photo_path' => $shipment->pod_photo_path,
                'pod_signature_path' => $shipment->pod_signature_path,
                'pod_location' => $shipment->pod_location,
                'pod_by' => $shipment->pod_by,
                'delivered_at' => optional($shipment->delivered_at)->toDateTimeString(),
                'pod_at' => optional($shipment->pod_at)->toDateTimeString(),
            ]);

            return back()->with('success', __('ship_ops.pod.flash_removed_all', [
                'tracking' => $shipment->tracking_number,
            ]));
        }

        $updates = [];
        $changed = [];

        // ---- Delivery photo (upload / replace / remove) ----
        if ($request->boolean('remove_photo') && $shipment->pod_photo_path) {
            $this->deletePodFile($disk, $shipment->pod_photo_path);
            $updates['pod_photo_path'] = null;
            $changed[] = 'pod_photo_path';
        }
        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store("pods/{$shipment->id}", 'local');
            app(\App\Services\ImageThumbnailService::class)->makeForPath($path);
            if ($shipment->pod_photo_path && $shipment->pod_photo_path !== $path) {
                $this->deletePodFile($disk, $shipment->pod_photo_path);
            }
            $updates['pod_photo_path'] = $path;
            $changed[] = 'pod_photo_path';
        }

        // ---- Signature (upload / replace / remove) ----
        if ($request->boolean('remove_signature') && $shipment->pod_signature_path) {
            $this->deletePodFile($disk, $shipment->pod_signature_path);
            $updates['pod_signature_path'] = null;
            $changed[] = 'pod_signature_path';
        }
        if ($request->hasFile('signature')) {
            $path = $request->file('signature')->store("pods/{$shipment->id}", 'local');
            app(\App\Services\ImageThumbnailService::class)->makeForPath($path);
            if ($shipment->pod_signature_path && $shipment->pod_signature_path !== $path) {
                $this->deletePodFile($disk, $shipment->pod_signature_path);
            }
            $updates['pod_signature_path'] = $path;
            $changed[] = 'pod_signature_path';
        }

        // ---- Text fields: only update when the request actually carries them ----
        if ($request->exists('pod_location')) {
            $value = trim((string) $request->input('pod_location'));
            $updates['pod_location'] = $value !== '' ? $value : null;
            if ((string) $shipment->pod_location !== (string) ($updates['pod_location'] ?? '')) {
                $changed[] = 'pod_location';
            }
        }
        if ($request->exists('pod_by')) {
            $value = trim((string) $request->input('pod_by'));
            $updates['pod_by'] = $value !== '' ? $value : null;
            if ((string) $shipment->pod_by !== (string) ($updates['pod_by'] ?? '')) {
                $changed[] = 'pod_by';
            }
        }
        if ($request->exists('delivered_at')) {
            $updates['delivered_at'] = $request->filled('delivered_at') ? Carbon::parse((string) $request->input('delivered_at')) : null;
            $changed[] = 'delivered_at';
        }
        if ($request->exists('pod_at')) {
            $updates['pod_at'] = $request->filled('pod_at') ? Carbon::parse((string) $request->input('pod_at')) : null;
            $changed[] = 'pod_at';
        }

        // If proof is on file but no capture time is recorded yet, stamp it now
        // (or at the recorded delivery time).
        $photoNow = array_key_exists('pod_photo_path', $updates) ? $updates['pod_photo_path'] : $shipment->pod_photo_path;
        $signatureNow = array_key_exists('pod_signature_path', $updates) ? $updates['pod_signature_path'] : $shipment->pod_signature_path;
        $hasProof = (bool) ($photoNow || $signatureNow);
        $podAtNow = array_key_exists('pod_at', $updates) ? $updates['pod_at'] : $shipment->pod_at;
        if ($hasProof && ! $podAtNow && ! array_key_exists('pod_at', $updates)) {
            $deliveredNow = array_key_exists('delivered_at', $updates) ? $updates['delivered_at'] : $shipment->delivered_at;
            $updates['pod_at'] = $deliveredNow ?: now();
            $changed[] = 'pod_at';
        }

        if ($updates === []) {
            return back()->with('success', __('delivery.pod.flash_nothing'));
        }

        $shipment->forceFill($updates)->save();

        AuditLog::record('shipment.pod_updated', $shipment, [
            'changed' => array_values(array_unique($changed)),
            'pod_photo_path' => $shipment->pod_photo_path,
            'pod_signature_path' => $shipment->pod_signature_path,
            'pod_location' => $shipment->pod_location,
            'pod_by' => $shipment->pod_by,
            'delivered_at' => optional($shipment->delivered_at)->toDateTimeString(),
            'pod_at' => optional($shipment->pod_at)->toDateTimeString(),
        ]);

        return back()->with('success', __('delivery.pod.flash_saved', ['tracking' => $shipment->tracking_number]));
    }

    /** Delete an old POD file from the private disk (never touches anything outside pods/). */
    private function deletePodFile($disk, string $path): void
    {
        if ($path !== '' && str_starts_with($path, 'pods/')) {
            try {
                $disk->delete($path);
                $disk->delete(\App\Services\ImageThumbnailService::thumbPathFor($path));
            } catch (\Throwable) {
                // best-effort cleanup
            }
        }
    }
}
