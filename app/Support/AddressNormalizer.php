<?php

namespace App\Support;

/**
 * Light-touch address cleanup applied at write time (ship, guest, address
 * book): trim/collapse whitespace, normalize US ZIPs to 5 (+4 when given),
 * uppercase/validate US state codes, default country US. International
 * free-text states/postals are only whitespace-cleaned — never mangled.
 */
class AddressNormalizer
{
    /** Valid USPS state/territory codes. */
    public const US_STATES = [
        'AL','AK','AZ','AR','CA','CO','CT','DE','DC','FL','GA','HI','ID','IL','IN','IA','KS','KY','LA','ME','MD','MA','MI','MN','MS','MO','MT','NE','NV','NH','NJ','NM','NY','NC','ND','OH','OK','OR','PA','RI','SC','SD','TN','TX','UT','VT','VA','WA','WV','WI','WY','AS','GU','MP','PR','VI','UM',
    ];

    public static function clean(?string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', trim((string) $value)));
    }

    public static function normalizePostal(?string $postal, string $country = 'US'): string
    {
        $postal = self::clean($postal);
        if (strtoupper($country) !== 'US') {
            return $postal;
        }
        $digits = preg_replace('/\D/', '', $postal) ?? '';
        if (strlen($digits) === 9) {
            return substr($digits, 0, 5) . '-' . substr($digits, 5, 4);
        }
        if (strlen($digits) >= 5) {
            return substr($digits, 0, 5);
        }

        return $postal;
    }

    public static function normalizeState(?string $state, string $country = 'US'): string
    {
        $state = self::clean($state);
        if (strtoupper($country) !== 'US') {
            return $state;
        }
        $upper = strtoupper($state);
        if (in_array($upper, self::US_STATES, true)) {
            return $upper;
        }
        // Accept a full state name typed into a free-text field by uppercasing
        // trailing code-like values only; full names pass through cleaned.
        return $state;
    }

    public static function normalizeCountry(?string $country): string
    {
        $country = strtoupper(self::clean($country));

        return $country === '' ? 'US' : $country;
    }

    /**
     * Normalize a sender/recipient-style field set in place (keys are the
     * full column names, e.g. sender_address / recipient_postal).
     *
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    public static function normalizeParty(array $data, string $prefix): array
    {
        $countryKey = $prefix . '_country';
        $country = self::normalizeCountry(isset($data[$countryKey]) ? (string) $data[$countryKey] : 'US');
        if (array_key_exists($countryKey, $data) || $country !== 'US') {
            $data[$countryKey] = $country;
        }
        foreach (['name', 'company', 'address', 'address2', 'address3', 'city'] as $field) {
            $key = $prefix . '_' . $field;
            if (array_key_exists($key, $data) && is_string($data[$key])) {
                $data[$key] = self::clean($data[$key]);
            }
        }
        $stateKey = $prefix . '_state';
        if (array_key_exists($stateKey, $data)) {
            $data[$stateKey] = self::normalizeState($data[$stateKey] !== null ? (string) $data[$stateKey] : null, $country);
        }
        $postalKey = $prefix . '_postal';
        if (array_key_exists($postalKey, $data)) {
            $data[$postalKey] = self::normalizePostal($data[$postalKey] !== null ? (string) $data[$postalKey] : null, $country);
        }
        $emailKey = $prefix . '_email';
        if (array_key_exists($emailKey, $data) && is_string($data[$emailKey])) {
            $data[$emailKey] = strtolower(self::clean($data[$emailKey]));
        }

        return $data;
    }

    /** Normalize both parties of a shipment payload. @param array<string,mixed> $data */
    public static function normalizeShipment(array $data): array
    {
        $data = self::normalizeParty($data, 'sender');
        $data = self::normalizeParty($data, 'recipient');

        return $data;
    }
}
