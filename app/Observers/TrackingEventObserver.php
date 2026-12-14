<?php

namespace App\Observers;

use App\Models\TrackingEvent;
use App\Services\TrackingNotificationService;

/**
 * Every new tracking scan (admin scan form, officer board, delivery flows,
 * Telegram status updates, seeders/wizard once they create events) is mapped to
 * pickup / in-transit / out-for-delivery / delivered and fanned out to
 * subscribers + the shipment owner. Failures are swallowed inside the service
 * so scan posting is never blocked by notifications.
 */
class TrackingEventObserver
{
    public function created(TrackingEvent $event): void
    {
        try {
            app(TrackingNotificationService::class)->handleTrackingEvent($event);
        } catch (\Throwable) {
            // TrackingNotificationService already logs; never break scan creation.
        }
    }
}
