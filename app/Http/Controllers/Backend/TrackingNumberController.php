<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\TrackingNumber;
use App\Services\TrackingNumberService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TrackingNumberController extends Controller
{
    public function index(Request $request)
    {
        $query = TrackingNumber::with(['generator', 'invalidator', 'shipment'])->latest();
        if ($request->filled('q')) {
            $query->where('number', 'like', '%' . trim($request->string('q')) . '%');
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('format')) {
            $query->where('format', $request->string('format'));
        }
        return view('admin.tracking.index', [
            'records' => $query->paginate(25)->withQueryString(),
            'formats' => TrackingNumberService::FORMATS,
            'stats' => TrackingNumber::selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function create()
    {
        return view('admin.tracking.generate', [
            'formats' => TrackingNumberService::FORMATS,
            'services' => Service::where('is_active', true)->orderBy('sort_order')->get(),
            'statuses' => TrackingNumber::STATUSES,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'format' => ['required', 'in:' . implode(',', array_keys(TrackingNumberService::FORMATS))],
            'count' => ['required', 'integer', 'min:1', 'max:500'],
            'service_code' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', 'in:available,assigned,used'],
        ]);
        $created = TrackingNumberService::generatePool($data['format'], (int) $data['count'], $data['service_code'] ?: null, $request->user());
        $initialStatus = $data['status'] ?? 'available';
        if ($initialStatus !== 'available') {
            foreach ($created as $tn) {
                $tn->update(['status' => $initialStatus]);
            }
        }
        AuditLog::record('tracking.generated', null, ['format' => $data['format'], 'count' => count($created), 'service_code' => $data['service_code'], 'status' => $initialStatus]);
        return redirect()->route('admin.tracking.index')->with('success', count($created) . ' tracking number(s) generated (' . $data['format'] . ' format) with status “' . $initialStatus . '”.');
    }

    public function manual(Request $request)
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:40'],
            'service_code' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', 'in:' . implode(',', TrackingNumber::STATUSES)],
        ]);
        $result = TrackingNumberService::validate($data['number']);
        if (! $result['valid']) {
            return back()->withErrors(['number' => $result['reason']]);
        }
        if (TrackingNumber::where('number', $result['number'])->exists()) {
            return back()->withErrors(['number' => 'This tracking number already exists in the system.']);
        }
        $status = $data['status'] ?? 'available';
        $tn = TrackingNumber::create([
            'number' => $result['number'],
            'format' => $result['format'],
            'service_code' => $data['service_code'] ?: null,
            'status' => $status,
            'generated_by' => $request->user()->id,
            'invalid_reason' => in_array($status, ['invalid', 'void'], true) ? 'Marked ' . $status . ' by admin on creation' : null,
            'invalidated_by' => in_array($status, ['invalid', 'void'], true) ? $request->user()->id : null,
            'invalidated_at' => in_array($status, ['invalid', 'void'], true) ? now() : null,
        ]);
        AuditLog::record('tracking.manual_add', $tn, ['status' => $status]);
        return back()->with('success', 'Tracking number ' . $tn->number . ' added with status “' . $status . '”.');
    }

    public function validateTool()
    {
        return view('admin.tracking.validate');
    }

    public function validateCheck(Request $request)
    {
        $data = $request->validate(['number' => ['required', 'string', 'max:40']]);
        $result = TrackingNumberService::validate($data['number']);
        $record = $result['valid'] ? TrackingNumber::with(['shipment', 'generator', 'invalidator'])->where('number', $result['number'])->first() : null;
        $result['record'] = $record;
        AuditLog::record('tracking.validated', $record, ['number' => $result['number'], 'valid' => $result['valid']]);
        return view('admin.tracking.validate', ['result' => $result, 'history' => TrackingNumber::with('shipment')->where('number', 'like', '%' . $result['number'] . '%')->latest()->take(5)->get()]);
    }

    public function invalidate(Request $request, TrackingNumber $trackingNumber)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:80'],
            'status' => ['nullable', 'in:invalid,void'],
        ]);
        $target = $data['status'] ?? 'invalid';
        $trackingNumber->update([
            'status' => $target,
            'invalid_reason' => $data['reason'],
            'invalidated_by' => $request->user()->id,
            'invalidated_at' => now(),
        ]);
        if ($trackingNumber->shipment_id && $trackingNumber->shipment) {
            $trackingNumber->shipment->update(['status' => 'cancelled']);
        }
        AuditLog::record('tracking.' . $target, $trackingNumber, ['reason' => $data['reason']]);
        return back()->with('success', 'Tracking number ' . $trackingNumber->number . ' marked ' . $target . '. It will no longer track publicly.');
    }

    public function reactivate(Request $request, TrackingNumber $trackingNumber)
    {
        TrackingNumberService::reactivate($trackingNumber);
        AuditLog::record('tracking.reactivated', $trackingNumber);
        return back()->with('success', 'Tracking number ' . $trackingNumber->number . ' reactivated.');
    }

    public function export(): StreamedResponse
    {
        $rows = TrackingNumber::where('status', 'available')->orderBy('number')->get(['number', 'format', 'service_code']);
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['tracking_number', 'format', 'service_code']);
            foreach ($rows as $r) {
                fputcsv($out, [$r->number, $r->format, $r->service_code]);
            }
            fclose($out);
        }, 'available-tracking-numbers.csv', ['Content-Type' => 'text/csv']);
    }
}
