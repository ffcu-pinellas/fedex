<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Resolves the real visitor IP behind Cloudflare / Render / reverse proxies.
 *
 * Laravel's TrustProxies already reads X-Forwarded-For, but this deployment
 * sits behind two hops (Cloudflare → Render → Apache) where the forwarded
 * chain can collapse to an internal 10.x address. Cloudflare's
 * CF-Connecting-IP (and common equivalents) always carry the visitor IP, so
 * audit logs, security records and Telegram activity alerts use those first.
 */
class ClientIp
{
    public static function fromRequest(?Request $request = null): ?string
    {
        $request ??= request();
        if (! $request) {
            return null;
        }

        foreach (['CF-Connecting-IP', 'True-Client-IP', 'X-Real-IP'] as $header) {
            $value = trim((string) $request->header($header, ''));
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_IP) !== false) {
                return $value;
            }
        }

        $forwarded = (string) $request->header('X-Forwarded-For', '');
        if ($forwarded !== '') {
            foreach (array_map('trim', explode(',', $forwarded)) as $candidate) {
                if (filter_var($candidate, FILTER_VALIDATE_IP) !== false
                    && filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                    return $candidate;
                }
            }
        }

        $ip = $request->ip();

        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
    }
}
