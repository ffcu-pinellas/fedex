<?php

namespace App\Models;

use App\Services\TrackingNotificationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A public "notify me" subscription for one tracking number.
 *
 * Legacy rows only carried tracking_number + email + token; the tracking
 * notifications feature adds phone, channels[], events[], locale and an
 * active/unsubscribed_at pair so an unsubscribe is a disable (kept for the
 * admin subscriber list) instead of a hard delete.
 */
class TrackingSubscription extends Model
{
    protected $fillable = [
        'tracking_number', 'email', 'phone', 'channels', 'events',
        'token', 'locale', 'active', 'unsubscribed_at',
    ];

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'events' => 'array',
            'active' => 'boolean',
            'unsubscribed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $subscription) {
            if (! $subscription->token) {
                $subscription->token = Str::random(40);
            }
            if ($subscription->active === null) {
                $subscription->active = true;
            }
            if ($subscription->channels === null) {
                // Legacy e-mail-only sign-ups (portal.track.subscribe) get the
                // full event set so they keep receiving every tracked update.
                $subscription->channels = $subscription->phone && ! $subscription->email ? ['sms'] : ['email'];
            }
            if ($subscription->events === null) {
                $subscription->events = TrackingNotificationService::EVENTS;
            }
            if (! $subscription->locale) {
                $subscription->locale = in_array(app()->getLocale(), ['en', 'es'], true) ? app()->getLocale() : 'en';
            }
        });

        // Legacy e-mail-only re-subscribe (portal.track.subscribe) refreshes the
        // token without touching active; a fresh token means the visitor signed
        // up again, so reactivate the row instead of silently staying disabled.
        static::updating(function (self $subscription) {
            if ($subscription->isDirty('token') && ! $subscription->active) {
                $subscription->active = true;
                $subscription->unsubscribed_at = null;
            }
        });

        // The pre-existing public unsubscribe route calls $sub->delete(). Turn
        // that into a disable (active=false + unsubscribed_at) so the row is
        // retained for the admin list and the audit trail, and its token can
        // never send again. Admin "Remove" hard-deletes through the query
        // builder, which intentionally bypasses model events.
        static::deleting(function (self $subscription) {
            $subscription->forceFill([
                'active' => false,
                'unsubscribed_at' => now(),
            ])->save();

            return false;
        });
    }

    public function isActive(): bool
    {
        return (bool) $this->active && $this->unsubscribed_at === null;
    }

    /** Human list of the events this subscriber asked for ("picked_up, delivered"). */
    public function eventLabels(): string
    {
        $events = $this->events ?: TrackingNotificationService::EVENTS;
        $labels = array_map(
            fn (string $event): string => (string) __('tracking_notify.events.' . $event),
            array_values(array_intersect(TrackingNotificationService::EVENTS, (array) $events))
        );

        return $labels ? implode(', ', $labels) : '—';
    }
}
