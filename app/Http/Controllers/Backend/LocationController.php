<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Location;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function index(Request $request)
    {
        $query = Location::latest();
        if ($request->filled('q')) {
            $q = trim($request->string('q'));
            $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"));
        }
        return view('admin.locations.index', ['locations' => $query->paginate(20)->withQueryString()]);
    }

    public function create()
    {
        return view('admin.locations.create', ['location' => null]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $location = Location::create($data);
        AuditLog::record('location.created', $location);
        return redirect()->route('admin.locations.index')->with('success', 'Location created.');
    }

    public function edit(Location $location)
    {
        return view('admin.locations.create', ['location' => $location]);
    }

    public function update(Request $request, Location $location)
    {
        $location->update($request->validate($this->rules($location->id)));
        AuditLog::record('location.updated', $location);
        return redirect()->route('admin.locations.index')->with('success', 'Location updated.');
    }

    public function destroy(Location $location)
    {
        $location->update(['is_active' => false]);
        AuditLog::record('location.deactivated', $location);
        return back()->with('success', 'Location deactivated (kept for scan history).');
    }

    private function rules(?int $ignoreId = null): array
    {
        return [
            'code' => ['nullable', 'string', 'max:20', 'unique:locations,code,' . ($ignoreId ?? 'NULL')],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:' . implode(',', Location::TYPES)],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:50'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:2'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'hours' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
