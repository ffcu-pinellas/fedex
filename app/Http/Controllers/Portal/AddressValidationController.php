<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\AddressSuggestionService;
use App\Services\AddressValidationService;
use Illuminate\Http\Request;

/**
 * AJAX endpoints behind the "Perform address check" buttons and the
 * address autocomplete on the ship/guest/address-book forms.
 *
 * Check: real US Census validation returning verified | unverified |
 * unavailable plus a standardized address suggestion. Advisory only —
 * the forms always allow manual entry and never block on the result.
 */
class AddressValidationController extends Controller
{
    /** Signed-in check (ship form). */
    public function check(Request $request)
    {
        $result = AddressValidationService::validateParty($this->partyInput($request));

        return response()->json($result);
    }

    /** Public guest check (guest shipping form), rate-limited at the route. */
    public function guestCheck(Request $request)
    {
        $result = AddressValidationService::validateParty($this->partyInput($request));

        return response()->json($result);
    }

    /** Signed-in autocomplete (address book + past shipments + locations). */
    public function suggest(Request $request)
    {
        return response()->json([
            'suggestions' => AddressSuggestionService::suggestions(
                $request->user(),
                (string) $request->query('q', ''),
                (string) $request->query('field', 'address')
            ),
        ]);
    }

    /** Public guest autocomplete (locations + map suggestions only). */
    public function guestSuggest(Request $request)
    {
        return response()->json([
            'suggestions' => AddressSuggestionService::suggestions(
                null,
                (string) $request->query('q', ''),
                (string) $request->query('field', 'address')
            ),
        ]);
    }

    private function partyInput(Request $request): array
    {
        $data = $request->validate([
            'address' => ['nullable', 'string', 'max:255'],
            'address2' => ['nullable', 'string', 'max:255'],
            'address3' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'postal' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:2'],
        ]);

        // Shipment-style callers may send sender_*/recipient_* for one party.
        foreach (['', 'sender_', 'recipient_'] as $prefix) {
            if ($prefix !== '' && ($request->filled($prefix . 'address') || $request->filled($prefix . 'city'))) {
                foreach (['address', 'address2', 'address3', 'city', 'state', 'postal', 'country'] as $field) {
                    $data[$field] = $request->input($prefix . $field);
                }
                break;
            }
        }

        if (! empty($data['address2']) || ! empty($data['address3'])) {
            $data['address2'] = trim((string) ($data['address2'] ?? '') . ' ' . (string) ($data['address3'] ?? ''));
        }

        return $data;
    }
}
