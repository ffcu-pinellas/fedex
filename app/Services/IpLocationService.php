<?php

namespace App\Services;

use App\Models\IpGeolocation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * IP → human-readable location, hardened for the activity-notification pipeline:
 *  - HTTPS provider (ipwho.is, no key) instead of the old plain-HTTP ip-api call;
 *  - short connect/read timeout so nothing blocks a request;
 *  - two-level cache (application cache + ip_geolocations table);
 *  - private/reserved ranges short-circuit without any network call.
 */
class IpLocationService
{
    private const CACHE_TTL_DAYS = 30;

    private const FAILURE_TTL_MINUTES = 10;

    /** Human-readable location for an IP (cached). Private IPs short-circuit. */
    public function locationFor(?string $ip): string
    {
        if (!$ip) {
            return 'Unknown location';
        }
        if (!$this->isPublicIp($ip)) {
            return 'Local/private network';
        }

        $cacheKey = 'geoip:' . hash('sha256', $ip);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $row = IpGeolocation::find($ip);
            if ($row && $row->location && $row->location !== 'Unknown location') {
                Cache::put($cacheKey, $row->location, now()->addDays(self::CACHE_TTL_DAYS));

                return $row->location;
            }
        } catch (\Throwable) {
            // cache table/DB unavailable: fall through to the provider.
        }

        $location = $this->resolveFromProvider($ip);
        try {
            IpGeolocation::updateOrCreate(['ip' => $ip], ['location' => $location]);
        } catch (\Throwable) {
            // best effort only.
        }
        Cache::put(
            $cacheKey,
            $location,
            $location === 'Unknown location' ? now()->addMinutes(self::FAILURE_TTL_MINUTES) : now()->addDays(self::CACHE_TTL_DAYS)
        );

        return $location;
    }

    private function resolveFromProvider(string $ip): string
    {
        $url = rtrim((string) config('services.geoip.url', 'https://ipwho.is/'), '/');
        $ca = config('services.telegram.ca_bundle') ?: env('TELEGRAM_CA_BUNDLE');
        $verify = is_string($ca) && $ca !== '' && is_file($ca) ? $ca : true;

        // Primary: ipwho.is (HTTPS, no API key). Honour an explicit CA bundle so
        // the same hosts that need it for Telegram also resolve locations.
        try {
            $response = Http::timeout(4)
                ->connectTimeout(2)
                ->acceptJson()
                ->withOptions(['verify' => $verify])
                ->get($url . '/' . rawurlencode($ip), [
                    'fields' => 'success,city,region,country',
                ]);
            if ($response->successful() && $response->json('success') !== false) {
                $parts = array_filter([
                    trim((string) $response->json('city')),
                    trim((string) $response->json('region')),
                    trim((string) $response->json('country')),
                ]);
                if ($parts !== []) {
                    return implode(', ', array_unique($parts));
                }
            }
        } catch (\Throwable) {
            // fall through to the secondary provider.
        }

        // Fallback: ip-api.com (plain HTTP, no CA store required).
        try {
            $response = Http::timeout(4)
                ->connectTimeout(2)
                ->acceptJson()
                ->get('http://ip-api.com/json/' . rawurlencode($ip), [
                    'fields' => 'status,city,regionName,country',
                ]);
            if ($response->successful() && $response->json('status') === 'success') {
                $parts = array_filter([
                    trim((string) $response->json('city')),
                    trim((string) $response->json('regionName')),
                    trim((string) $response->json('country')),
                ]);
                if ($parts !== []) {
                    return implode(', ', array_unique($parts));
                }
            }
        } catch (\Throwable) {
            // both providers unavailable.
        }

        return 'Unknown location';
    }

    private function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * Backwards-compatible entry point. Auditing now calls ActivityNotifier
     * directly; this delegates so any legacy caller keeps one envelope format.
     */
    public function notifyActivity(string $action, $user = null, array $details = [], $subject = null): void
    {
        try {
            app(ActivityNotifier::class)->notify($action, $user, $details, $subject);
        } catch (\Throwable) {
            // notifications must never affect the caller.
        }
    }
}
