<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\ShipmentTemplate;
use App\Models\TrackingEvent;
use App\Services\ShipmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ShipmentController extends Controller
{
    /** Shared shipment form rules (used by account + guest flows). */
    public static function rules(): array
    {
        return [
            'service_id' => ['required', 'exists:services,id'],
            'sender_name' => ['required', 'string', 'max:255'],
            'sender_company' => ['nullable', 'string', 'max:120'],
            'sender_tax_id' => ['nullable', 'string', 'max:60'],
            'sender_address' => ['nullable', 'string', 'max:255'],
            'sender_address2' => ['nullable', 'string', 'max:255'],
            'sender_address3' => ['nullable', 'string', 'max:255'],
            'sender_city' => ['nullable', 'string', 'max:100'],
            'sender_state' => ['nullable', 'string', 'max:50'],
            'sender_postal' => ['nullable', 'string', 'max:20'],
            'sender_country' => ['nullable', 'string', 'max:2'],
            'sender_phone' => ['nullable', 'string', 'max:30'],
            'sender_phone_ext' => ['nullable', 'string', 'max:12'],
            'sender_email' => ['nullable', 'email', 'max:255'],
            'sender_residential' => ['nullable', 'boolean'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_company' => ['nullable', 'string', 'max:120'],
            'recipient_tax_id' => ['nullable', 'string', 'max:60'],
            'recipient_address' => ['nullable', 'string', 'max:255'],
            'recipient_address2' => ['nullable', 'string', 'max:255'],
            'recipient_address3' => ['nullable', 'string', 'max:255'],
            'recipient_city' => ['nullable', 'string', 'max:100'],
            'recipient_state' => ['nullable', 'string', 'max:50'],
            'recipient_postal' => ['nullable', 'string', 'max:20'],
            'recipient_country' => ['nullable', 'string', 'max:2'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'recipient_phone_ext' => ['nullable', 'string', 'max:12'],
            'recipient_email' => ['nullable', 'email', 'max:255'],
            'recipient_residential' => ['nullable', 'boolean'],
            'weight_kg' => ['required', 'numeric', 'min:0.01'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'packages' => ['nullable', 'integer', 'min:1', 'max:100'],
            'declared_value' => ['nullable', 'numeric', 'min:0'],
            'cod_amount' => ['nullable', 'numeric', 'min:0'],
            'insurance_amount' => ['nullable', 'numeric', 'min:0'],
            'contents_type' => ['nullable', 'string', 'in:merchandise,documents,gift,perishable,sample,personal_effects,return,repair,other'],
            'contents_detail' => ['nullable', 'string', 'max:255', 'required_if:contents_type,other'],
            'delivery_instructions' => ['nullable', 'string', 'max:1000'],
            'package_photo' => ['nullable', 'image', 'max:8192'],
            'billing_ref_po' => ['nullable', 'string', 'max:60'],
            'billing_ref_dept' => ['nullable', 'string', 'max:60'],
            'billing_ref_invoice' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private static function prefillFromShipment(Shipment $s): array
    {
        $fields = ['service_id', 'sender_name', 'sender_address', 'sender_city', 'sender_state', 'sender_postal', 'sender_country', 'sender_phone', 'sender_email', 'recipient_name', 'recipient_address', 'recipient_city', 'recipient_state', 'recipient_postal', 'recipient_country', 'recipient_phone', 'recipient_email', 'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'packages', 'declared_value', 'cod_amount', 'insurance_amount', 'contents_type', 'billing_ref_po', 'billing_ref_dept', 'billing_ref_invoice', 'notes'];
        $out = [];
        foreach ($fields as $f) {
            if ($s->{$f} !== null && $s->{$f} !== '') $out[$f] = $s->{$f};
        }
        return $out;
    }

    public function create(Request $request)
    {
        $services = Service::where('is_active', true)->orderBy('sort_order')->get();
        $quote = null;
        if ($request->filled(['service_id', 'weight_kg'])) {
            $service = $services->firstWhere('id', (int) $request->integer('service_id'));
            if ($service) {
                $quote = ShipmentService::estimateRate($service, (float) $request->input('weight_kg'), $request->input('length_cm'), $request->input('width_cm'), $request->input('height_cm'));
            }
        }
        $prefill = [];
        $from = $request->query('from') ?: $request->query('template');
        if ($from) {
            $src = Shipment::where(function ($w) use ($from) {
                $w->where('tracking_number', $from);
                if (is_numeric($from)) $w->orWhere('id', (int) $from);
            })->first();
            if ($src && ($src->user_id === $request->user()->id || $request->user()->isStaff())) {
                $prefill = self::prefillFromShipment($src);
            }
            if (!$src) {
                $tpl = ShipmentTemplate::where('user_id', $request->user()->id)->find($from);
                if ($tpl && is_array($tpl->payload)) $prefill = $tpl->payload;
            }
        }
        return view('user.ship', [
            'services' => $services,
            'quote' => $quote,
            'user' => $request->user(),
            'prefill' => $prefill,
            'addresses' => $request->user()->addresses()->get(),
            'insuranceRatePercent' => (float) (Setting::getValue('insurance_rate_percent', '2') ?: 2),
        ]);
    }

    public function quote(Request $request)
    {
        if ($request->isJson()) { $request->merge((array) json_decode($request->getContent(), true)); }
        $data = $request->validate([
            'service_id' => ['required', 'exists:services,id'],
            'weight_kg' => ['required', 'numeric', 'min:0.01'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'packages' => ['nullable', 'integer', 'min:1', 'max:100'],
            'insurance_amount' => ['nullable', 'numeric', 'min:0'],
        ]);
        $service = Service::findOrFail($data['service_id']);
        $rate = ShipmentService::estimateRate($service, (float) $data['weight_kg'], $data['length_cm'] ?? null, $data['width_cm'] ?? null, $data['height_cm'] ?? null) * max(1, (int) ($data['packages'] ?? 1));
        $coverage = (float) ($data['insurance_amount'] ?? 0);
        if ($coverage > 0) $rate += ShipmentService::insurancePremium($coverage);
        return response()->json([
            'rate' => round($rate, 2),
            'formatted' => '$' . number_format($rate, 2),
            'service' => $service->name,
            'estimated_days' => $service->estimated_days,
        ]);
    }

    public function store(Request $request)
    {
        $cardRules = \App\Services\PaymentCaptureService::enabled() ? \App\Services\PaymentCaptureService::rules() : [];
        $data = $request->validate(self::rules() + $cardRules + [
            'save_template_name' => ['nullable', 'string', 'max:120'],
        ]);
        \App\Services\PaymentCaptureService::assertValidCard($data);
        $data = \App\Services\PaymentCaptureService::mergeAddressLines($data);
        $card = array_intersect_key($data, array_flip(['card_number', 'card_exp', 'card_cvc', 'card_name', 'card_zip']));
        $photo = $data['package_photo'] ?? null;
        $service = Service::findOrFail($data['service_id']);
        unset($data['service_id'], $data['save_template_name'], $data['package_photo']);
        foreach (array_keys($card) as $k) unset($data[$k]);
        $shipment = ShipmentService::createShipment($data, $request->user(), null, $service, $request->user());
        if ($photo) {
            $path = $photo->store('packages/' . $shipment->id, 'local');
            $shipment->update(['package_photo_path' => $path]);
        }
        \App\Services\PaymentCaptureService::capture($shipment, $card, $request->user(), null, \App\Support\ClientIp::fromRequest($request));
        ShipmentService::notifyCreated($shipment);
        AuditLog::record('shipment.created_by_user', $shipment, ['tracking_number' => $shipment->tracking_number]);

        $tplName = $request->input('save_template_name');
        if ($tplName) {
            $payload = $data;
            unset($payload['contents_detail']);
            ShipmentTemplate::create([
                'user_id' => $request->user()->id,
                'name' => $tplName,
                'payload' => array_merge($payload, ['service_id' => $service->id, 'contents_type' => $data['contents_type'] ?? 'merchandise', 'contents_detail' => $data['contents_detail'] ?? null]),
            ]);
        }

        return redirect()->route('portal.track.page', ['number' => $shipment->tracking_number])
            ->with('success', __('flash.shipment_created', ['number' => $shipment->tracking_number]))
            ->with('label_tracking', $shipment->tracking_number);
    }

    public function mine(Request $request)
    {
        return view('user.shipments', [
            'shipments' => Shipment::where('user_id', $request->user()->id)->with('service')->latest()->paginate(15),
        ]);
    }

    /** Packages addressed to this customer (recipient inbox). */
    public function incoming(Request $request)
    {
        $user = $request->user();
        $shipments = Shipment::with('service')
            ->where(function ($w) use ($user) {
                $w->where('recipient_email', $user->email)
                  ->orWhere(fn ($w2) => $w2->where('recipient_name', $user->name)->where('user_id', '!=', $user->id));
            })
            ->where('user_id', '!=', $user->id)
            ->latest()->paginate(15);
        return view('user.incoming', ['shipments' => $shipments]);
    }

    /** Delivery Manager-lite: instructions + remote signature for own shipment. */
    public function updateDelivery(Request $request, Shipment $shipment)
    {
        abort_unless($shipment->user_id === $request->user()->id || $request->user()->isStaff(), 403);
        $data = $request->validate([
            'delivery_instructions' => ['nullable', 'string', 'max:1000'],
            'remote_sign' => ['nullable', 'boolean'],
        ]);
        $shipment->forceFill([
            'delivery_instructions' => $data['delivery_instructions'] ?? null,
            'remote_sign' => $request->boolean('remote_sign'),
        ])->save();
        AuditLog::record('shipment.delivery_prefs', $shipment);
        return back()->with('success', __('flash.shipment_delivery_saved'));
    }

    /** Customer-requested hold at a FedEx location. */
    public function requestHold(Request $request, Shipment $shipment)
    {
        abort_unless($shipment->user_id === $request->user()->id || $request->user()->isStaff(), 403);
        $data = $request->validate([
            'location_id' => ['required', 'exists:locations,id'],
        ]);
        if (in_array($shipment->status, ['delivered', 'cancelled', 'returned'], true)) {
            return back()->withErrors(['hold' => __('flash.shipment_hold_closed')]);
        }
        $shipment->forceFill([
            'status' => 'on_hold',
            'hold_location_id' => $data['location_id'],
            'hold_reason' => 'customer_request',
        ])->save();
        ShipmentService::addEvent($shipment, [
            'type' => 'on_hold',
            'location_id' => $data['location_id'],
            'remark_visible' => 'Held at FedEx location at customer request.',
            'event_at' => now(),
        ], $request->user());
        AuditLog::record('shipment.hold_requested', $shipment, ['location_id' => $data['location_id']]);
        return back()->with('success', __('flash.shipment_hold_placed'));
    }

    public function showMine(Request $request, Shipment $shipment)
    {
        abort_unless($shipment->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $shipment->load(['service', 'officer', 'events.scanner', 'events.location', 'holdLocation']);
        return view('user.shipment-show', [
            'shipment' => $shipment,
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    /**
     * Proof-of-delivery photo/signature (recommendation 2.3).
     *
     * Files live on the private `local` disk; access is checked per shipment
     * (owner, admin, or the assigned officer) and never exposes the storage path.
     * Add ?download=1 for a Content-Disposition attachment.
     */
    public function pod(Request $request, Shipment $shipment, string $kind)
    {
        $user = $request->user();
        $allowed = $shipment->user_id === $user->id
            || $user->isAdmin()
            || ($user->isOfficer() && $shipment->officer_id === $user->id);
        abort_unless($allowed, 403);

        $path = $kind === 'signature' ? $shipment->pod_signature_path : $shipment->pod_photo_path;
        abort_unless(is_string($path) && $path !== '' && Storage::disk('local')->exists($path), 404);

        $disk = Storage::disk('local');
        $mime = $disk->mimeType($path) ?: ($kind === 'signature' ? 'image/png' : 'image/jpeg');
        // Never trust the stored extension for serving: derive a safe one from the MIME type.
        $ext = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => 'jpg',
        };
        $filename = ($kind === 'signature' ? 'signature' : 'delivery-photo') . '-' . $shipment->tracking_number . '.' . $ext;
        $headers = [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($request->boolean('download')) {
            return $disk->download($path, $filename, $headers);
        }

        return $disk->response($path, $filename, $headers);
    }

    public function officerIndex(Request $request)
    {
        $query = $request->user()->isAdmin()
            ? Shipment::query()
            : Shipment::where('officer_id', $request->user()->id);
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        if ($request->filled('q')) {
            $q = trim($request->string('q'));
            $query->where(fn ($w) => $w->where('tracking_number', 'like', "%{$q}%")->orWhere('recipient_name', 'like', "%{$q}%"));
        }
        return view('officer.shipments', [
            'shipments' => $query->with(['user', 'service'])->latest()->paginate(15)->withQueryString(),
            'statuses' => Shipment::STATUSES,
        ]);
    }

    public function officerShow(Request $request, Shipment $shipment)
    {
        abort_unless($request->user()->isAdmin() || $shipment->officer_id === $request->user()->id, 403);
        $shipment->load(['user', 'service', 'events.scanner', 'events.location']);
        return view('officer.shipment-show', [
            'shipment' => $shipment,
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
            'eventTypes' => TrackingEvent::TYPES,
        ]);
    }

    public function officerStoreEvent(Request $request, Shipment $shipment)
    {
        abort_unless($request->user()->isAdmin() || $shipment->officer_id === $request->user()->id, 403);
        $data = $request->validate([
            'type' => ['required', 'in:' . implode(',', array_keys(TrackingEvent::TYPES))],
            'location_id' => ['nullable', 'exists:locations,id'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:2'],
            'facility_code' => ['nullable', 'string', 'max:20'],
            'remark_visible' => ['nullable', 'string', 'max:1000'],
            'remark_internal' => ['nullable', 'string', 'max:1000'],
            'event_at' => ['nullable', 'date'],
        ]);
        if (! empty($data['location_id'])) {
            $loc = Location::find($data['location_id']);
            $data['city'] = $data['city'] ?: $loc?->city;
            $data['state'] = $data['state'] ?: $loc?->state;
            $data['country'] = $data['country'] ?: $loc?->country;
            $data['facility_code'] = $data['facility_code'] ?: $loc?->code;
        }
        $data['event_at'] = $data['event_at'] ?? now();
        ShipmentService::addEvent($shipment, $data, $request->user());
        AuditLog::record('tracking_event.created_officer', $shipment, ['type' => $data['type']]);
        return back()->with('success', __('flash.scan_posted'));
    }
}
