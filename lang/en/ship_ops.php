<?php

/*
|--------------------------------------------------------------------------
| Ship-ops — English
|--------------------------------------------------------------------------
| POD editing improvements (per-file remove, remove-all, public preview) and
| tracking invalidation / restore. Kept in its own file so shared lang files
| and the delivery feature's lang file are never edited by ship-ops.
*/

return [
    'pod' => [
        'current_photo' => 'Current delivery photo',
        'current_signature' => 'Current signature',
        'replace_photo_hint' => 'Uploading a new photo replaces the current one.',
        'replace_signature_hint' => 'Uploading a new signature replaces the current one.',
        'remove_photo_button' => 'Remove photo',
        'remove_signature_button' => 'Remove signature',
        'remove_photo_confirm' => 'Remove the delivery photo? The stored file is deleted; the signature and other proof details stay.',
        'remove_signature_confirm' => 'Remove the signature image? The stored file is deleted; the delivery photo and other proof details stay.',
        'remove_photo_hint' => 'Removes only the delivery photo. The signature, location, signer and dates are kept.',
        'remove_signature_hint' => 'Removes only the signature image. The delivery photo, location, signer and dates are kept.',
        'remove_all_button' => 'Remove all proof',
        'remove_all_confirm' => 'Remove all proof of delivery for :tracking? The delivery photo, signature, location, signer and proof/delivery dates are cleared. The shipment status and tracking history are not changed.',
        'remove_all_hint' => 'Clears the photo, signature, location, signer, proof date and delivered date. The shipment status stays as it is (for example Delivered remains Delivered) and the tracking history is kept.',
        'remove_all_title' => 'Remove proof',
        'flash_removed_all' => 'All proof of delivery removed for :tracking. The shipment status was not changed.',
        'flash_nothing_to_remove' => 'There is no proof of delivery on file for :tracking.',
        'preview_public_photo' => 'Preview public POD photo',
        'preview_public_signature' => 'Preview public POD signature',
        'public_preview_hint' => 'Public proof links work only once the shipment status is Delivered; until then they return not found.',
        'upload_not_delivered_note' => 'Proof can be uploaded before the shipment is marked Delivered. Uploading proof does not change the shipment status — set it to Delivered on the Edit shipment page when the delivery is complete.',
        'remove_section_note' => 'Each remove button only affects its own item. Use Remove all proof to wipe every proof field at once.',
    ],

    'invalidation' => [
        'title' => 'Tracking control',
        'intro' => 'Invalidate a tracking number and its shipment to hide it from public tracking without deleting the shipment, its events or its proof of delivery. Restore brings it back.',
        'active' => 'Active',
        'invalidated_badge' => 'Invalidated',
        'status_summary' => 'Shipment status: :status · Tracking number: :tracking',
        'invalidated_notice' => 'This tracking number and shipment are invalidated. Public tracking returns not found while invalidated.',
        'invalidated_at' => 'Invalidated at',
        'reason' => 'Reason',
        'reason_optional' => 'Reason (optional)',
        'reason_placeholder' => 'e.g. Duplicate booking, label voided, fraud check',
        'no_reason' => 'No reason recorded',
        'invalidate_button' => 'Invalidate tracking & shipment',
        'invalidate_confirm' => 'Invalidate tracking number :tracking and its shipment? Public tracking will return not found, the shipment status becomes Cancelled, and the delivery proof stays on file.',
        'invalidate_hint' => 'Marks the tracking number invalid and sets the shipment to Cancelled. Delivery proof, delivered date and tracking history are kept. The action is audited as shipment.invalidated.',
        'restore_button' => 'Restore tracking & shipment',
        'restore_confirm' => 'Restore tracking number :tracking? The shipment returns to Label Created and the tracking number becomes active again.',
        'restore_hint' => 'Clears the invalidation, sets the shipment back to Label Created and reactivates the tracking number (assigned when linked to a shipment, available for a pool number). Audited as shipment.restored.',
        'flash_invalidated' => 'Tracking number :tracking and its shipment were invalidated. Public tracking now returns not found.',
        'flash_already_invalidated' => 'Tracking number :tracking was already invalidated; nothing was changed.',
        'flash_restored' => 'Tracking number :tracking was restored. The shipment is back to Label Created.',
        'flash_not_invalidated' => 'Tracking number :tracking was not invalidated; nothing was changed.',
        'flash_tracking_invalidated_shipment' => 'Tracking number :tracking was invalidated and its shipment is now :shipment_status.',
        'flash_tracking_invalidated' => 'Tracking number :tracking is invalid and no longer tracks publicly.',
        'flash_tracking_not_found' => 'Tracking number :tracking could not be invalidated.',
        'flash_tracking_reactivated' => 'Tracking number :tracking was reactivated.',
        'flash_tracking_not_invalidated' => 'Tracking number :tracking was not invalidated; nothing was changed.',
        'list_reason_placeholder' => 'Reason (required)',
        'list_invalidate_confirm' => 'Invalidate this tracking number and its shipment? Public tracking will return not found.',
        'list_reactivate_confirm' => 'Reactivate this tracking number? If it is linked to a shipment, the shipment returns to Label Created and the invalidation is cleared.',
    ],
];
