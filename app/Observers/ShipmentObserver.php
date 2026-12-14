<?php

namespace App\Observers;

use App\Models\Shipment;
use App\Services\TrackingNotificationService;

/**
 * Status/delivery changes made anywhere (admin shipment edit, officer board,
 * Telegram status command, delivery-change apply, wizard, automation) notify
 * tracking subscribers + the shipment owner. The dedupe log makes this safe
 * alongside the TrackingEvent observer and the Telegram notifier hook.
 */
class ShipmentObserver
{
    public function updated(Shipment $shipment): void
    {
        try {
            app(TrackingNotificationService::class)->handleShipmentUpdated($shipment);
        } catch (\Throwable) {
            // TrackingNotificationService already logs; never break shipment saves.
        }
    }
}
