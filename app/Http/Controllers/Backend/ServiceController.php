<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Service;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index()
    {
        return view('admin.services.index', ['services' => Service::orderBy('sort_order')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $data['is_active'] = $request->boolean('is_active', true);
        $service = Service::create($data);
        AuditLog::record('service.created', $service);
        return back()->with('success', 'Service created.');
    }

    public function update(Request $request, Service $service)
    {
        $data = $request->validate($this->rules($service->id));
        $data['is_active'] = $request->boolean('is_active');
        $service->update($data);
        AuditLog::record('service.updated', $service);
        return back()->with('success', 'Service updated.');
    }

    public function destroy(Service $service)
    {
        $service->update(['is_active' => false]);
        AuditLog::record('service.deactivated', $service);
        return back()->with('success', 'Service deactivated.');
    }

    private function rules(?int $ignoreId = null): array
    {
        return [
            'code' => ['required', 'string', 'max:30', 'unique:services,code,' . ($ignoreId ?? 'NULL')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'base_rate' => ['required', 'numeric', 'min:0'],
            'per_kg_rate' => ['required', 'numeric', 'min:0'],
            'estimated_days' => ['required', 'integer', 'min:1', 'max:60'],
            'tracking_format' => ['required', 'in:12,15,20,22,34,DT'],
            'sort_order' => ['nullable', 'integer'],
        ];
    }
}
