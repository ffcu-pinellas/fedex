<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\AddressNormalizer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Real postal-address validation using the free US Census Geocoding API
 * (https://geocoding.geo.census.gov/geocoder/locations/onelineaddress,
 * no API key required).
 *
 * Statuses:
 * - verified    Census returned a matched, standardized address.
 * - unverified  Census returned no match (address may still be usable —
 *               manual entry is always allowed to continue).
 * - unavailable Check could not be performed (non-US address, API
 *               failure/timeout, or validation disabled). The UI must
 *               never claim "verified" in this state.
 *
 * Validation is advisory only: it never blocks shipment creation.
 * Enabled by the `address_validation_enabled` setting (default on
 * outside the test environment, where it stays off unless the setting
 * is explicitly stored, so the test suite never hits the network).
 */
class AddressValidationService
{
    public const CENSUS_URL = 'https://geocoding.geo.census.gov/geocoder/locations/onelineaddress';

    public static function enabled(): bool
    {
        $value = Setting::getValue('address_validation_enabled', null);
        if ($value !== null) {
            return (string) $value === '1';
        }

        return ! app()->environment('testing');
    }

    /**
     * Validate one party from normalized shipment-style keys
     * ({prefix}_address, _address2, _address3, _city, _state, _postal, _country)
     * or generic keys (address, address2, city, state, postal, country).
     *
     * @return array{status:string,message:string,matched_address:?string,standardized:?array,checked_at:string}
     */
    public static function validateParty(array $data, string $prefix = ''): array
    {
        $party = self::partyFields($data, $prefix);
        $checkedAt = now()->toIso8601String();

        if (! self::enabled()) {
            return [
                'status' => 'unavailable',
                'message' => 'Address verification is turned off. You can continue with the address as entered.',
                'matched_address' => null,
                'standardized' => null,
                'checked_at' => $checkedAt,
            ];
        }

        $country = AddressNormalizer::normalizeCountry($party['country'] ?? 'US');
        if ($country !== 'US') {
            return [
                'status' => 'unavailable',
                'message' => 'Address verification covers US addresses only — this address was not checked, but you can still ship to it.',
                'matched_address' => null,
                'standardized' => null,
                'checked_at' => $checkedAt,
            ];
        }

        $missing = [];
        foreach (['address' => 'street address', 'city' => 'city', 'state' => 'state', 'postal' => 'ZIP code'] as $key => $label) {
            if (trim((string) ($party[$key] ?? '')) === '') {
                $missing[] = $label;
            }
        }
        if ($missing !== []) {
            return [
                'status' => 'unverified',
                'message' => 'Address could not be verified — missing: ' . implode(', ', $missing) . '. You can still continue with manual entry.',
                'matched_address' => null,
                'standardized' => null,
                'checked_at' => $checkedAt,
            ];
        }

        $oneLine = trim(implode(', ', array_filter([
            trim(((string) ($party['address'] ?? '')) . ' ' . ((string) ($party['address2'] ?? '')) . ' ' . ((string) ($party['address3'] ?? ''))),
            $party['city'] ?? '',
            trim(((string) ($party['state'] ?? '')) . ' ' . ((string) ($party['postal'] ?? ''))),
        ])));

        try {
            $response = Http::timeout(5)
                ->connectTimeout(2)
                ->withHeaders(['User-Agent' => 'FedExPortal/1.0 (+' . url('/') . ')'])
                ->acceptJson()
                ->get(self::CENSUS_URL, [
                    'address' => $oneLine,
                    'benchmark' => 'Public_AR_Current',
                    'format' => 'json',
                ]);

            if (! $response->successful()) {
                Log::warning('address validation unavailable', ['error' => 'census http ' . $response->status()]);

                return self::unavailableResult($checkedAt);
            }

            $matches = $response->json('result.addressMatches') ?? [];
            $first = is_array($matches) ? ($matches[0] ?? null) : null;
            $matched = is_array($first) ? (string) ($first['matchedAddress'] ?? '') : '';

            if ($matched === '') {
                return [
                    'status' => 'unverified',
                    'message' => 'We could not verify this address — please check it and try again, or continue with manual entry.',
                    'matched_address' => null,
                    'standardized' => null,
                    'checked_at' => $checkedAt,
                ];
            }

            return [
                'status' => 'verified',
                'message' => 'Address verified.',
                'matched_address' => $matched,
                'standardized' => self::parseMatchedAddress($matched),
                'checked_at' => $checkedAt,
            ];
        } catch (\Throwable $e) {
            // Never log the address itself (exception messages can embed the query string).
            Log::warning('address validation unavailable', ['error' => 'census ' . $e::class]);

            return self::unavailableResult($checkedAt);
        }
    }

    /**
     * Validate a full shipment payload (sender + recipient).
     *
     * @return array{sender:array,recipient:array}
     */
    public static function validateShipment(array $data): array
    {
        return [
            'sender' => self::validateParty($data, 'sender'),
            'recipient' => self::validateParty($data, 'recipient'),
        ];
    }

    /**
     * Run validation over a shipment payload and merge the result columns
     * (sender_address_status, recipient_address_status, address_validation,
     * address_validated_at) into it. Best-effort: any failure leaves the
     * payload untouched (statuses stay null = never checked).
     */
    public static function applyToShipmentData(array $data): array
    {
        try {
            if (! self::enabled()) {
                return $data;
            }
            $results = self::validateShipment($data);
            $data['sender_address_status'] = $results['sender']['status'];
            $data['recipient_address_status'] = $results['recipient']['status'];
            $data['address_validation'] = $results;
            $data['address_validated_at'] = now();

            return $data;
        } catch (\Throwable) {
            return $data;
        }
    }

    /** @return array{address:string,address2:string,city:string,state:string,postal:string,country:string} */
    public static function partyFields(array $data, string $prefix = ''): array
    {
        $get = function (string $field) use ($data, $prefix) {
            if ($prefix !== '' && array_key_exists($prefix . '_' . $field, $data)) {
                return (string) ($data[$prefix . '_' . $field] ?? '');
            }

            return (string) ($data[$field] ?? '');
        };

        return [
            'address' => AddressNormalizer::clean($get('address')),
            'address2' => AddressNormalizer::clean($get('address2')),
            'city' => AddressNormalizer::clean($get('city')),
            'state' => AddressNormalizer::normalizeState($get('state'), 'US'),
            'postal' => AddressNormalizer::normalizePostal($get('postal'), 'US'),
            'country' => AddressNormalizer::normalizeCountry($get('country') ?: 'US'),
        ];
    }

    /**
     * Parse a Census matched address ("123 MAIN ST APT 4, CITY, ST, 75137")
     * into generic fields.
     *
     * @return array{address:string,address2:string,city:string,state:string,postal:string,country:string}
     */
    public static function parseMatchedAddress(string $matched): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $matched)), fn ($p) => $p !== ''));
        $out = ['address' => $matched, 'address2' => '', 'city' => '', 'state' => '', 'postal' => '', 'country' => 'US'];
        if (count($parts) >= 4) {
            $out['postal'] = (string) array_pop($parts);
            $out['state'] = (string) array_pop($parts);
            $out['city'] = (string) array_pop($parts);
            $out['address'] = implode(', ', $parts);
        } elseif (count($parts) === 3) {
            [$out['address'], $out['city'], $statePostal] = $parts;
            $bits = preg_split('/\s+/', trim($statePostal)) ?: [];
            $out['state'] = (string) ($bits[0] ?? '');
            $out['postal'] = (string) ($bits[1] ?? '');
        }

        return $out;
    }

    private static function unavailableResult(string $checkedAt): array
    {
        return [
            'status' => 'unavailable',
            'message' => 'Address verification is unavailable right now — you can still continue with the address as entered.',
            'matched_address' => null,
            'standardized' => null,
            'checked_at' => $checkedAt,
        ];
    }
}
