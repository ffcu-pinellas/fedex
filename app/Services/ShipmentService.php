<?php

namespace App\Services;

use App\Models\Service;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\TrackingNumber;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ShipmentService
{
    /** Insurance premium for a coverage amount (setting insurance_rate_percent, default 2%). */
    public static function insurancePremium(float $coverage): float
    {
        $pct = (float) (Setting::getValue('insurance_rate_percent', '2') ?: 2);
        return round($coverage * $pct / 100, 2);
    }
    public static function estimateRate(Service $service, float $weightKg, $lengthCm = null, $widthCm = null, $heightCm = null): float
    {
        $billable = max(0.0, $weightKg);
        if ($lengthCm && $widthCm && $heightCm) {
            $volumetric = ((float) $lengthCm * (float) $widthCm * (float) $heightCm) / 5000;
            $billable = max($billable, $volumetric);
        }
        $price = (float) $service->base_rate + ((float) $service->per_kg_rate * $billable);
        return round($price, 2);
    }

    public static function claimTrackingNumber(string $format, ?string $serviceCode, ?User $by): TrackingNumber
    {
        $tn = TrackingNumber::where('format', $format)
            ->where('status', 'available')
            ->orderBy('id')
            ->first();
        if (! $tn) {
            $pool = TrackingNumberService::generatePool($format, 1, $serviceCode, $by);
            $tn = $pool[0] ?? null;
        }
        return $tn;
    }

    /**
     * Sanitize per-piece details from any caller shape:
     * list of {weight,length,width,height} (also accepts weight_kg/length_cm/...).
     * Returns [] when fewer than 2 usable pieces were supplied (single-package flow).
     *
     * @return array<int,array{weight:float,length:?float,width:?float,height:?float}>
     */
    public static function sanitizePieces($input): array
    {
        if (! is_array($input)) {
            return [];
        }
        $out = [];
        foreach ($input as $p) {
            if (! is_array($p)) {
                continue;
            }
            $weight = $p['weight'] ?? $p['weight_kg'] ?? null;
            if ($weight === null || $weight === '' || ! is_numeric($weight) || (float) $weight <= 0) {
                continue;
            }
            $num = function ($v) {
                return ($v === null || $v === '' || ! is_numeric($v)) ? null : (float) $v;
            };
            $out[] = [
                'weight' => round((float) $weight, 2),
                'length' => $num($p['length'] ?? $p['length_cm'] ?? null),
                'width' => $num($p['width'] ?? $p['width_cm'] ?? null),
                'height' => $num($p['height'] ?? $p['height_cm'] ?? null),
            ];
            if (count($out) >= 10) {
                break;
            }
        }

        return count($out) >= 2 ? $out : [];
    }

    public static function createShipment(array $data, ?User $owner, ?User $officer, ?Service $service, ?User $actor): Shipment
    {
        return DB::transaction(function () use ($data, $owner, $officer, $service, $actor) {
            $data = \App\Support\AddressNormalizer::normalizeShipment($data);

            // Multi-piece: sanitize per-box details (max 10), derive totals.
            $pieces = self::sanitizePieces($data['package_details'] ?? null);
            if ($pieces !== []) {
                $data['package_details'] = $pieces;
                $data['packages'] = count($pieces);
                $data['weight_kg'] = round(array_sum(array_column($pieces, 'weight')), 2);
                $data['length_cm'] = $pieces[0]['length'];
                $data['width_cm'] = $pieces[0]['width'];
                $data['height_cm'] = $pieces[0]['height'];
            } else {
                unset($data['package_details']);
                if (isset($data['packages'])) {
                    $data['packages'] = max(1, min(100, (int) $data['packages']));
                }
            }

            $format = $service?->tracking_format ?: '12';
            $tn = self::claimTrackingNumber($format, $service?->code, $actor);
            $rate = null;
            if ($service) {
                if ($pieces !== []) {
                    $rate = 0.0;
                    foreach ($pieces as $piece) {
                        $rate += self::estimateRate($service, (float) $piece['weight'], $piece['length'], $piece['width'], $piece['height']);
                    }
                } else {
                    $packages = max(1, (int) ($data['packages'] ?? 1));
                    $rate = self::estimateRate($service, (float) ($data['weight_kg'] ?? 0), $data['length_cm'] ?? null, $data['width_cm'] ?? null, $data['height_cm'] ?? null) * $packages;
                }
                $coverage = (float) ($data['insurance_amount'] ?? 0);
                if ($coverage > 0) {
                    $rate += self::insurancePremium($coverage);
                }
                $rate = round($rate, 2);
            }
            $estimated = $service ? now()->addDays((int) $service->estimated_days) : null;
            $shipment = Shipment::create(array_merge($data, [
                'tracking_number' => $tn->number,
                'tracking_number_id' => $tn->id,
                'user_id' => $owner?->id,
                'officer_id' => $officer?->id,
                'service_id' => $service?->id,
                'status' => 'label_created',
                'rate_amount' => $rate,
                'estimated_delivery_at' => $estimated,
            ]));
            $tn->update(['status' => 'assigned', 'shipment_id' => $shipment->id]);
            TrackingEvent::create([
                'shipment_id' => $shipment->id,
                'tracking_number' => $shipment->tracking_number,
                'type' => 'label_created',
                'city' => $data['sender_city'] ?? null,
                'state' => $data['sender_state'] ?? null,
                'country' => $data['sender_country'] ?? 'US',
                'remark_visible' => 'Shipping label created.',
                'event_at' => now(),
                'scanned_by' => $actor?->id,
            ]);
            return $shipment;
        });
    }

    public static function addEvent(Shipment $shipment, array $data, ?User $scanner): TrackingEvent
    {
        $event = TrackingEvent::create(array_merge($data, [
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'scanned_by' => $scanner?->id,
        ]));
        $statusMap = [
            'label_created' => 'label_created',
            'pickup_scheduled' => 'pickup_scheduled',
            'picked_up' => 'picked_up',
            'arrived_facility' => 'in_transit',
            'departed_facility' => 'in_transit',
            'in_transit' => 'in_transit',
            'out_for_delivery' => 'out_for_delivery',
            'delivered' => 'delivered',
            'exception' => 'exception',
            'on_hold' => 'on_hold',
            'returned' => 'returned',
            'cancelled' => 'cancelled',
        ];
        if (isset($statusMap[$event->type])) {
            $updates = ['status' => $statusMap[$event->type]];
            if ($event->type === 'picked_up') $updates['picked_up_at'] = $event->event_at;
            if ($event->type === 'delivered') $updates['delivered_at'] = $event->event_at;
            $shipment->update($updates);
        }

        // Lifecycle notifications (owner in-app/email, subscribers, Telegram ops feed).
        try {
            $notifyType = match ($shipment->status) {
                'delivered' => 'delivered',
                'exception', 'returned' => 'exception',
                'out_for_delivery' => 'out_for_delivery',
                'on_hold' => 'on_hold',
                default => 'status_changed',
            };
            $title = match ($notifyType) {
                'delivered' => 'Delivered: ' . $shipment->tracking_number,
                'exception' => 'Delivery exception: ' . $shipment->tracking_number,
                'out_for_delivery' => 'Out for delivery: ' . $shipment->tracking_number,
                'on_hold' => 'Shipment on hold: ' . $shipment->tracking_number,
                default => 'Status update: ' . $shipment->tracking_number,
            };
            app(NotifyService::class)->shipmentEvent($shipment, $notifyType, $title, (string) ($event->remark_visible ?? $event->typeLabel()), [
                'status' => $shipment->statusLabel(),
                'event' => (string) ($event->remark_visible ?? $event->typeLabel()),
                'location' => trim(($event->city ?? '') . ($event->state ? ', ' . $event->state : '')),
            ]);
        } catch (\Throwable) {
            // notifications must never break scan posting
        }

        return $event;
    }

    /** Notify owner/guest + ops feed that a shipment was created. */
    public static function notifyCreated(Shipment $shipment): void
    {
        try {
            $notify = app(NotifyService::class);
            $isGuest = $shipment->isGuest();
            $type = $isGuest ? 'guest_created' : 'shipment_created';
            $title = 'Shipment created: ' . $shipment->tracking_number;
            if ($shipment->user_id && $shipment->user) {
                $notify->push($shipment->user, $type, $title, 'Your shipment was created and a tracking number assigned.', (int) $shipment->id, (string) $shipment->tracking_number, [
                    'tracking_number' => (string) $shipment->tracking_number,
                    'service' => $shipment->service?->name ?? '',
                    'route' => $shipment->routeSummary(),
                    'recipient_name' => (string) $shipment->recipient_name,
                ]);
            }
            $guestEmail = $shipment->guest_email ?: $shipment->sender_email;
            if ($isGuest && $guestEmail) {
                app(MailerService::class)->sendTemplate('guest_created', $guestEmail, [
                    'tracking_number' => (string) $shipment->tracking_number,
                    'service' => $shipment->service?->name ?? '',
                    'recipient_name' => (string) $shipment->recipient_name,
                ]);
            }
            $notify->telegramEvent($type, $title . "\n" . $shipment->routeSummary() . ($isGuest ? ' (guest)' : ''));
            if ($isGuest) {
                $notify->pushAdmins('guest_created', 'Guest shipment created', (string) $shipment->tracking_number);
            }
        } catch (\Throwable) {
            // best-effort
        }
    }
}
