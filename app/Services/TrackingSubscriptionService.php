<?php

namespace App\Services;

use App\Models\Shipment;
use App\Models\TrackingSubscription;
use Illuminate\Support\Str;

/**
 * Single write-path for "notify me" subscriptions.
 *
 * The public endpoint (TrackingNotifyController), the legacy e-mail-only form
 * (PublicController::subscribeTrack) and the admin subscriber tools all resolve
 * to the same rows: one subscription per tracking number + e-mail (or phone for
 * SMS-only sign-ups), with channels[], events[], a token and active state.
 */
class TrackingSubscriptionService
{
    public const EVENTS = TrackingNotificationService::EVENTS;

    public const CHANNELS = TrackingNotificationService::CHANNELS;

    /** Normalize a tracking number the same way the public lookup does. */
    public function normalizeNumber(string $number): string
    {
        return TrackingNumberService::normalize($number);
    }

    /**
     * Normalize a phone number to an E.164-ish string: digits with an optional
     * leading "+", spaces / dashes / dots / parentheses removed, 00 → +.
     */
    public function normalizePhone(?string $phone): string
    {
        $value = trim((string) $phone);
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/[\s\-().]/', '', $value) ?? '';
        if (str_starts_with($value, '00')) {
            $value = '+' . substr($value, 2);
        }

        return $value;
    }

    /** E.164-ish: optional + then 7–15 digits, first digit non-zero. */
    public function isValidPhone(?string $phone): bool
    {
        $value = $this->normalizePhone($phone);

        return $value !== '' && preg_match('/^\+?[1-9]\d{6,14}$/', $value) === 1;
    }

    public function findShipment(string $number): ?Shipment
    {
        $normalized = $this->normalizeNumber($number);
        if ($normalized === '') {
            return null;
        }

        return Shipment::where('tracking_number', $normalized)->first();
    }

    public function findActive(string $number): ?TrackingSubscription
    {
        return TrackingSubscription::where('tracking_number', $this->normalizeNumber($number))
            ->where('active', true)
            ->latest('id')
            ->first();
    }

    /**
     * Create or update a subscription.
     *
     * @param  array{email?:string|null, phone?:string|null, channels?:array<int,string>, events?:array<int,string>, locale?:string|null}  $options
     */
    public function subscribe(string $number, array $options = []): TrackingSubscription
    {
        $normalized = $this->normalizeNumber($number);
        if ($normalized === '') {
            $normalized = mb_strtoupper(trim($number));
        }

        $email = mb_strtolower(trim((string) ($options['email'] ?? '')));
        $phone = $this->normalizePhone($options['phone'] ?? null);

        $channels = $this->filterList($options['channels'] ?? [], self::CHANNELS);
        if ($channels === []) {
            // Legacy e-mail-only aliases (no channels[] posted) default to e-mail.
            $channels = $email !== '' ? ['email'] : ($phone !== '' ? ['sms'] : []);
        }

        $events = $this->filterList($options['events'] ?? [], self::EVENTS);
        if ($events === []) {
            // Legacy sign-ups asked for "updates": keep all four.
            $events = self::EVENTS;
        }

        $locale = (string) ($options['locale'] ?? app()->getLocale());
        if (! in_array($locale, TrackingNotificationService::LOCALES, true)) {
            $locale = 'en';
        }

        $existing = $this->findExisting($normalized, $email, $phone);

        if ($existing) {
            $existing->fill([
                'email' => $email !== '' ? $email : $existing->email,
                'phone' => $phone !== '' ? $phone : $existing->phone,
                'channels' => $channels,
                'events' => $events,
                'locale' => $locale,
                'active' => true,
                'unsubscribed_at' => null,
            ]);
            if (! $existing->token) {
                $existing->token = Str::random(40);
            }
            $existing->save();

            return $existing->refresh();
        }

        return TrackingSubscription::create([
            'tracking_number' => $normalized,
            'email' => $email !== '' ? $email : null,
            'phone' => $phone !== '' ? $phone : null,
            'channels' => $channels,
            'events' => $events,
            'locale' => $locale,
            'token' => Str::random(40),
            'active' => true,
        ]);
    }

    /** Legacy email-only alias used by the old portal.track.subscribe form. */
    public function subscribeEmailOnly(string $number, string $email): TrackingSubscription
    {
        return $this->subscribe($number, [
            'email' => $email,
            'channels' => ['email'],
            'events' => self::EVENTS,
        ]);
    }

    /** Disable a subscription (keeps the row for the admin list / audit trail). */
    public function unsubscribe(TrackingSubscription|string $subscriptionOrToken): ?TrackingSubscription
    {
        $subscription = $subscriptionOrToken instanceof TrackingSubscription
            ? $subscriptionOrToken
            : TrackingSubscription::where('token', (string) $subscriptionOrToken)->first();

        if (! $subscription) {
            return null;
        }

        $subscription->forceFill([
            'active' => false,
            'unsubscribed_at' => now(),
        ])->save();

        return $subscription;
    }

    public function unsubscribeByToken(string $token): ?TrackingSubscription
    {
        return $this->unsubscribe($token);
    }

    /** Permanently remove a row (admin "Remove"); bypasses the model's disable-on-delete hook. */
    public function remove(TrackingSubscription $subscription): bool
    {
        return TrackingSubscription::whereKey($subscription->getKey())->delete() > 0;
    }

    /**
     * Find the row a sign-up should update:
     *  - e-mail match first (unique tracking_number + email),
     *  - then phone match for SMS-only rows / an existing SMS sign-up,
     *  - then a legacy e-mail-only row for the same number.
     */
    private function findExisting(string $number, string $email, string $phone): ?TrackingSubscription
    {
        $base = TrackingSubscription::where('tracking_number', $number);

        if ($email !== '') {
            $byEmail = (clone $base)->where('email', $email)->first();
            if ($byEmail) {
                return $byEmail;
            }
        }

        if ($phone !== '') {
            $byPhone = (clone $base)->where('phone', $phone)->first();
            if ($byPhone) {
                return $byPhone;
            }
        }

        if ($email !== '' && $phone === '') {
            // A legacy row might have the e-mail stored with different casing.
            return (clone $base)->whereRaw('LOWER(email) = ?', [$email])->first();
        }

        return null;
    }

    /**
     * @param  array<int, mixed>|string|null  $value
     * @param  array<int, string>  $allowed
     * @return array<int, string>
     */
    private function filterList(mixed $value, array $allowed): array
    {
        $items = is_array($value) ? $value : ($value === null ? [] : explode(',', (string) $value));
        $items = array_map(fn ($item): string => strtolower(trim((string) $item)), $items);

        return array_values(array_intersect($allowed, $items));
    }
}
