<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\AuditLog;
use App\Services\AddressValidationService;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    private function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:80'],
            'kind' => ['required', 'in:sender,recipient,both'],
            'company' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:50'],
            'postal' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:2'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    private function normalize(array $data): array
    {
        $n = \App\Support\AddressNormalizer::class;
        $country = $n::normalizeCountry((string) ($data['country'] ?? 'US'));
        $data['country'] = $country;
        foreach (['label', 'company', 'contact_name', 'address_line1', 'address_line2', 'city'] as $f) {
            if (isset($data[$f]) && is_string($data[$f])) {
                $data[$f] = $n::clean($data[$f]);
            }
        }
        if (array_key_exists('state', $data)) {
            $data['state'] = $n::normalizeState($data['state'] !== null ? (string) $data['state'] : null, $country);
        }
        if (array_key_exists('postal', $data)) {
            $data['postal'] = $n::normalizePostal($data['postal'] !== null ? (string) $data['postal'] : null, $country);
        }
        if (! empty($data['email'])) {
            $data['email'] = strtolower($n::clean((string) $data['email']));
        }

        return $data;
    }

    public function index(Request $request)
    {
        return view('user.addresses.index', [
            'addresses' => $request->user()->addresses()->paginate(20),
        ]);
    }

    /** Run the real Census check over an address-book entry (advisory storage only). */
    private function applyValidation(array $data): array
    {
        if (! AddressValidationService::enabled()) {
            return $data;
        }
        try {
            $result = AddressValidationService::validateParty([
                'address' => $data['address_line1'] ?? '',
                'address2' => $data['address_line2'] ?? '',
                'city' => $data['city'] ?? '',
                'state' => $data['state'] ?? '',
                'postal' => $data['postal'] ?? '',
                'country' => $data['country'] ?? 'US',
            ]);
            $data['validation_status'] = $result['status'];
            $data['validation_details'] = $result;
            $data['validated_at'] = now();
        } catch (\Throwable) {
            // validation is best-effort; saving the address must never fail because of it
        }

        return $data;
    }

    public function store(Request $request)
    {
        $data = $this->applyValidation($this->normalize($request->validate($this->rules())));
        $data['is_default'] = $request->boolean('is_default');
        $data['user_id'] = $request->user()->id;
        if ($data['is_default']) {
            Address::where('user_id', $request->user()->id)->update(['is_default' => false]);
        }
        $a = Address::create($data);
        AuditLog::record('address.created', $a);
        return back()->with('success', __('flash.address_saved'));
    }

    public function update(Request $request, Address $address)
    {
        abort_unless($address->user_id === $request->user()->id, 403);
        $data = $this->applyValidation($this->normalize($request->validate($this->rules())));
        $data['is_default'] = $request->boolean('is_default');
        if ($data['is_default']) {
            Address::where('user_id', $request->user()->id)->where('id', '!=', $address->id)->update(['is_default' => false]);
        }
        $address->update($data);
        AuditLog::record('address.updated', $address);
        return back()->with('success', __('flash.address_updated'));
    }

    public function destroy(Request $request, Address $address)
    {
        abort_unless($address->user_id === $request->user()->id, 403);
        $address->delete();
        AuditLog::record('address.deleted', null, ['address_id' => $address->id]);
        return back()->with('success', __('flash.address_deleted'));
    }

    public function export(Request $request)
    {
        $rows = $request->user()->addresses()->get();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['label', 'kind', 'company', 'contact_name', 'email', 'phone', 'address_line1', 'address_line2', 'city', 'state', 'postal', 'country']);
        foreach ($rows as $a) {
            fputcsv($out, [$a->label, $a->kind, $a->company, $a->contact_name, $a->email, $a->phone, $a->address_line1, $a->address_line2, $a->city, $a->state, $a->postal, $a->country]);
        }
        rewind($out);
        return response(stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="address-book.csv"',
        ]);
    }

    public function import(Request $request)
    {
        $data = $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $path = $data['file']->getRealPath();
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle);
        $count = 0;
        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 5) continue;
            $assoc = array_combine($header, array_pad($row, count($header), null));
            if (empty($assoc['contact_name'])) continue;
            Address::create([
                'user_id' => $request->user()->id,
                'label' => $assoc['label'] ?: ($assoc['contact_name'] ?? 'Imported'),
                'kind' => in_array($assoc['kind'] ?? '', ['sender', 'recipient', 'both'], true) ? $assoc['kind'] : 'both',
                'company' => $assoc['company'] ?? null,
                'contact_name' => $assoc['contact_name'],
                'email' => $assoc['email'] ?? null,
                'phone' => $assoc['phone'] ?? null,
                'address_line1' => $assoc['address_line1'] ?? null,
                'address_line2' => $assoc['address_line2'] ?? null,
                'city' => $assoc['city'] ?? null,
                'state' => $assoc['state'] ?? null,
                'postal' => $assoc['postal'] ?? null,
                'country' => $assoc['country'] ?: 'US',
            ]);
            $count++;
        }
        fclose($handle);
        AuditLog::record('address.imported', null, ['count' => $count]);
        return back()->with('success', __('flash.addresses_imported', ['count' => $count]));
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $query = $request->user()->addresses();
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('label', 'like', "%{$q}%")
                ->orWhere('contact_name', 'like', "%{$q}%")
                ->orWhere('company', 'like', "%{$q}%")
                ->orWhere('city', 'like', "%{$q}%"));
        }
        return response()->json($query->take(20)->get()->map(fn (Address $a) => [
            'id' => $a->id, 'label' => $a->label, 'summary' => $a->summary(),
            'fields' => $a->toShipmentFields('recipient'),
        ])->values());
    }
}
