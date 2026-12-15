<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\ShipmentTemplate;
use App\Models\User;
use App\Support\AddressNormalizer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Address autocomplete suggestions for the ship/guest/address-book forms.
 *
 * Sources (in order):
 * - signed-in user: their address book, their past shipments
 *   (sender + recipient addresses), their shipment templates, FedEx locations
 * - guest: FedEx locations only (no other customers' addresses ever leak)
 * - external (US street/city lookups): OpenStreetMap Nominatim, free with
 *   no key; best-effort only — any failure simply drops that source.
 *
 * Manual typing is always allowed: suggestions are advisory, the forms
 * never require picking a suggestion.
 */
class AddressSuggestionService
{
    private const STATE_BY_NAME = [
        'alabama' => 'AL', 'alaska' => 'AK', 'arizona' => 'AZ', 'arkansas' => 'AR',
        'california' => 'CA', 'colorado' => 'CO', 'connecticut' => 'CT', 'delaware' => 'DE',
        'district of columbia' => 'DC', 'florida' => 'FL', 'georgia' => 'GA', 'hawaii' => 'HI',
        'idaho' => 'ID', 'illinois' => 'IL', 'indiana' => 'IN', 'iowa' => 'IA',
        'kansas' => 'KS', 'kentucky' => 'KY', 'louisiana' => 'LA', 'maine' => 'ME',
        'maryland' => 'MD', 'massachusetts' => 'MA', 'michigan' => 'MI', 'minnesota' => 'MN',
        'mississippi' => 'MS', 'missouri' => 'MO', 'montana' => 'MT', 'nebraska' => 'NE',
        'nevada' => 'NV', 'new hampshire' => 'NH', 'new jersey' => 'NJ', 'new mexico' => 'NM',
        'new york' => 'NY', 'north carolina' => 'NC', 'north dakota' => 'ND', 'ohio' => 'OH',
        'oklahoma' => 'OK', 'oregon' => 'OR', 'pennsylvania' => 'PA', 'rhode island' => 'RI',
        'south carolina' => 'SC', 'south dakota' => 'SD', 'tennessee' => 'TN', 'texas' => 'TX',
        'utah' => 'UT', 'vermont' => 'VT', 'virginia' => 'VA', 'washington' => 'WA',
        'west virginia' => 'WV', 'wisconsin' => 'WI', 'wyoming' => 'WY',
        'puerto rico' => 'PR', 'guam' => 'GU', 'virgin islands' => 'VI',
    ];

    /**
     * @return array<int,array{label:string,address:string,address2:string,city:string,state:string,postal:string,country:string,source:string}>
     */
    public static function suggestions(?User $user, string $q, string $field = 'address'): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $field = in_array($field, ['address', 'city', 'state', 'postal'], true) ? $field : 'address';

        $out = [];
        $seen = [];

        $push = function (array $item) use (&$out, &$seen, $q, $field) {
            $item = array_merge([
                'address' => '', 'address2' => '', 'city' => '', 'state' => '', 'postal' => '', 'country' => 'US', 'source' => 'local',
            ], $item);
            foreach (['address', 'address2', 'city', 'state', 'postal', 'country'] as $k) {
                $item[$k] = AddressNormalizer::clean((string) ($item[$k] ?? ''));
            }
            $item['state'] = AddressNormalizer::normalizeState($item['state'], $item['country'] ?: 'US');
            $item['postal'] = AddressNormalizer::normalizePostal($item['postal'], $item['country'] ?: 'US');
            if ($item['country'] === '') {
                $item['country'] = 'US';
            }
            $haystack = strtolower(implode(' ', [$item['address'], $item['city'], $item['state'], $item['postal']]));
            $needle = strtolower($q);
            $matches = match ($field) {
                'city' => str_contains(strtolower($item['city']), $needle),
                'postal' => str_contains($item['postal'], $needle),
                'state' => str_contains(strtolower($item['state']), $needle),
                default => str_contains($haystack, $needle),
            };
            if (! $matches) {
                return;
            }
            $item['label'] = self::label($item);
            $key = strtolower($item['label']);
            if ($key === '' || isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $out[] = $item;
        };

        if ($user) {
            Address::where('user_id', $user->id)->get()->each(function (Address $a) use ($push) {
                $push([
                    'address' => (string) ($a->address_line1 ?? ''),
                    'address2' => (string) ($a->address_line2 ?? ''),
                    'city' => (string) ($a->city ?? ''),
                    'state' => (string) ($a->state ?? ''),
                    'postal' => (string) ($a->postal ?? ''),
                    'country' => (string) ($a->country ?: 'US'),
                    'source' => 'address_book',
                ]);
            });

            Shipment::where('user_id', $user->id)->latest('id')->take(50)->get()->each(function (Shipment $s) use ($push) {
                foreach (['sender', 'recipient'] as $p) {
                    $push([
                        'address' => (string) ($s->{$p . '_address'} ?? ''),
                        'address2' => (string) ($s->{$p . '_address2'} ?? ''),
                        'city' => (string) ($s->{$p . '_city'} ?? ''),
                        'state' => (string) ($s->{$p . '_state'} ?? ''),
                        'postal' => (string) ($s->{$p . '_postal'} ?? ''),
                        'country' => (string) ($s->{$p . '_country'} ?: 'US'),
                        'source' => 'past_shipment',
                    ]);
                }
            });

            try {
                ShipmentTemplate::where('user_id', $user->id)->get()->each(function (ShipmentTemplate $t) use ($push) {
                    $payload = is_array($t->payload) ? $t->payload : [];
                    foreach (['sender', 'recipient'] as $p) {
                        $push([
                            'address' => (string) ($payload[$p . '_address'] ?? ''),
                            'address2' => (string) ($payload[$p . '_address2'] ?? ''),
                            'city' => (string) ($payload[$p . '_city'] ?? ''),
                            'state' => (string) ($payload[$p . '_state'] ?? ''),
                            'postal' => (string) ($payload[$p . '_postal'] ?? ''),
                            'country' => (string) ($payload[$p . '_country'] ?? 'US'),
                            'source' => 'template',
                        ]);
                    }
                });
            } catch (\Throwable) {
                // templates are an optional source
            }
        }

        Location::where('is_active', true)->get()->each(function (Location $l) use ($push) {
            $push([
                'address' => (string) ($l->address ?? ''),
                'address2' => '',
                'city' => (string) ($l->city ?? ''),
                'state' => (string) ($l->state ?? ''),
                'postal' => (string) ($l->postal_code ?? ''),
                'country' => (string) ($l->country ?: 'US'),
                'source' => 'location',
            ]);
        });

        if (count($out) < 8 && in_array($field, ['address', 'city'], true) && mb_strlen($q) >= 3) {
            foreach (self::nominatim($q) as $item) {
                $push($item);
            }
        }

        return array_slice($out, 0, 10);
    }

    /** OpenStreetMap Nominatim street/city suggestions (US-biased, best-effort, cached 10 min). */
    private static function nominatim(string $q): array
    {
        if (! AddressValidationService::enabled()) {
            return [];
        }

        $cacheKey = 'addr-nom-v1-' . sha1(strtolower($q));

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 600, function () use ($q) {
            try {
                $response = Http::timeout(3)
                    ->connectTimeout(1)
                    ->withHeaders(['User-Agent' => 'FedExPortal/1.0 (+' . url('/') . ')'])
                    ->acceptJson()
                    ->get('https://nominatim.openstreetmap.org/search', [
                        'q' => $q,
                        'format' => 'jsonv2',
                        'addressdetails' => '1',
                        'limit' => '5',
                        'countrycodes' => 'us',
                    ]);
                if (! $response->successful() || ! is_array($response->json())) {
                    return [];
                }

                $out = [];
                foreach ($response->json() as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $a = is_array($row['address'] ?? null) ? $row['address'] : [];
                    $street = trim(trim((string) ($a['house_number'] ?? '')) . ' ' . trim((string) ($a['road'] ?? '')));
                    if ($street === '') {
                        continue; // a match with no street can never pass address verification
                    }
                    $city = (string) ($a['city'] ?? $a['town'] ?? $a['village'] ?? $a['hamlet'] ?? $a['county'] ?? '');
                    $stateRaw = (string) ($a['state'] ?? '');
                    $state = self::STATE_BY_NAME[strtolower($stateRaw)] ?? strtoupper($stateRaw);
                    $out[] = [
                        'address' => $street,
                        'address2' => '',
                        'city' => $city,
                        'state' => $state,
                        'postal' => (string) ($a['postcode'] ?? ''),
                        'country' => 'US',
                        'source' => 'map',
                        '_has_number' => trim((string) ($a['house_number'] ?? '')) !== '',
                    ];
                }

                // Full street addresses (with a house number + ZIP) first: they are
                // the suggestions that can actually pass Census verification.
                usort($out, fn (array $x, array $y) => (($y['_has_number'] ?? false) <=> ($x['_has_number'] ?? false))
                    ?: ((($y['postal'] ?? '') !== '') <=> (($x['postal'] ?? '') !== '')));
                foreach ($out as &$item) {
                    unset($item['_has_number']);
                }
                unset($item);

                return $out;
            } catch (\Throwable $e) {
                Log::warning('address suggestions unavailable', ['error' => 'nominatim ' . $e::class]);

                return [];
            }
        });
    }

    private static function label(array $item): string
    {
        $line = trim(implode(' ', array_filter([$item['address'] ?? '', $item['address2'] ?? ''])));
        $tail = trim(trim((string) ($item['state'] ?? '')) . ' ' . trim((string) ($item['postal'] ?? '')));

        return trim(implode(', ', array_filter([$line, (string) ($item['city'] ?? ''), $tail])));
    }
}
