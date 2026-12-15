<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\ShipmentDraft;
use App\Models\ShipmentTemplate;
use App\Models\TrackingEvent;
use App\Services\PaymentCaptureService;
use App\Services\ShipmentPhotoService;
use App\Services\ShipmentPricingService;
use App\Services\ShipmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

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
            // Free-text State/Province/Region for non-US countries; US keeps its select.
            'sender_state' => ['nullable', 'string', 'max:100'],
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
            'recipient_state' => ['nullable', 'string', 'max:100'],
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
            'package_details' => ['nullable', 'array', 'max:10'],
            'package_details.*.weight' => ['nullable', 'numeric', 'min:0.01', 'max:10000'],
            'package_details.*.length' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'package_details.*.width' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'package_details.*.height' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'declared_value' => ['nullable', 'numeric', 'min:0'],
            'cod_amount' => ['nullable', 'numeric', 'min:0'],
            'insurance_amount' => ['nullable', 'numeric', 'min:0'],
            'contents_type' => ['nullable', 'string', 'in:merchandise,documents,gift,perishable,sample,personal_effects,return,repair,other'],
            'contents_detail' => ['nullable', 'string', 'max:255', 'required_if:contents_type,other'],
            'delivery_instructions' => ['nullable', 'string', 'max:1000'],
            // Legacy single photo (kept for backwards compatibility); new forms send package_photos[].
            'package_photo' => ['nullable', 'image', 'max:20480'],
            'billing_ref_po' => ['nullable', 'string', 'max:60'],
            'billing_ref_dept' => ['nullable', 'string', 'max:60'],
            'billing_ref_invoice' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'saved_card_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * Fields copied from a past shipment into the create form ("Ship again").
     * Card data is never included.
     */
    private static function prefillFromShipment(Shipment $s): array
    {
        $fields = [
            'service_id', 'contents_type', 'contents_detail',
            'sender_name', 'sender_company', 'sender_tax_id', 'sender_address', 'sender_address2', 'sender_address3',
            'sender_city', 'sender_state', 'sender_postal', 'sender_country', 'sender_phone', 'sender_phone_ext',
            'sender_email', 'sender_residential',
            'recipient_name', 'recipient_company', 'recipient_tax_id', 'recipient_address', 'recipient_address2',
            'recipient_address3', 'recipient_city', 'recipient_state', 'recipient_postal', 'recipient_country',
            'recipient_phone', 'recipient_phone_ext', 'recipient_email', 'recipient_residential',
            'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'packages', 'declared_value', 'cod_amount',
            'insurance_amount', 'delivery_instructions', 'billing_ref_po', 'billing_ref_dept', 'billing_ref_invoice',
            'notes',
        ];
        $out = [];
        foreach ($fields as $f) {
            if ($s->{$f} !== null && $s->{$f} !== '') {
                $out[$f] = $s->{$f};
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ C11: saved cards (guarded)

    /**
     * Saved-card checkout is a cross-feature contract with the billing module.
     * Every entry point is guarded with class_exists()/method_exists()/table
     * checks so shipping keeps working if that module is absent.
     */
    private function savedCardsAvailable(): bool
    {
        return PaymentCaptureService::enabled()
            && class_exists(\App\Models\SavedCard::class)
            && method_exists(PaymentCaptureService::class, 'captureSavedCard');
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\SavedCard> */
    private function savedCardsFor($user)
    {
        if (! $user || ! $this->savedCardsAvailable()) {
            return collect();
        }

        try {
            if (! Schema::hasTable('saved_cards')) {
                return collect();
            }

            return \App\Models\SavedCard::where('user_id', $user->id)
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Resolve a submitted saved_card_id for the signed-in owner.
     *
     * Returns null when the saved-card subsystem is unavailable (so the caller
     * falls back to raw card capture). Throws a validation error when the
     * subsystem is present but the card is not usable by this customer.
     */
    private function resolveSavedCard($user, $id)
    {
        if (! $user || ! $this->savedCardsAvailable()) {
            return null;
        }

        try {
            if (! Schema::hasTable('saved_cards')) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        $card = \App\Models\SavedCard::where('user_id', $user->id)->find((int) $id);
        if (! $card) {
            throw ValidationException::withMessages([
                'saved_card_id' => __('ship.payment.saved_card_invalid'),
            ]);
        }
        if ($card->isExpired()) {
            throw ValidationException::withMessages([
                'saved_card_id' => __('ship.payment.saved_card_expired'),
            ]);
        }

        return $card;
    }

    // ------------------------------------------------------------------ C11: drafts

    /** Whitelist draft fields; never store card data, files or tokens. */
    public static function sanitizeDraftData(array $data): array
    {
        $allowed = array_flip(array_merge(
            array_keys(self::rules()),
            ['use_alt_billing', 'guest_name', 'guest_email', 'guest_phone']
        ));
        unset($allowed['package_photo'], $allowed['saved_card_id']);

        $out = [];
        foreach ($data as $key => $value) {
            if (! isset($allowed[$key])) {
                continue;
            }
            // Never accept card fields even if a future rule adds one.
            if (str_starts_with((string) $key, 'card_')) {
                continue;
            }
            if (is_scalar($value) || $value === null) {
                $out[$key] = mb_substr((string) $value, 0, 2000);
            }
        }

        return $out;
    }

    /** Persist the in-progress wizard (DB for signed-in users, session for guests). */
    public function saveDraft(Request $request)
    {
        $user = $request->user();
        $raw = $request->input('data', []);
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        $data = self::sanitizeDraftData(is_array($raw) ? $raw : []);
        $step = max(1, min(6, (int) $request->input('current_step', 1)));
        $now = now();

        if ($user) {
            if (! in_array($user->role, ['user', 'officer', 'admin', 'super_admin'], true)) {
                abort(403);
            }
            $draft = ShipmentDraft::updateOrCreate(
                ['user_id' => $user->id],
                ['data' => $data, 'current_step' => $step]
            );
            $savedAt = $draft->updated_at ?? $now;
        } else {
            // Guests: drafts live in the session so returning to the form restores them.
            $request->session()->put('guest_ship_draft', [
                'data' => $data,
                'current_step' => $step,
                'saved_at' => $now->toIso8601String(),
            ]);
            $savedAt = $now;
        }

        return response()->json([
            'ok' => true,
            'saved_at' => $savedAt->toIso8601String(),
            'current_step' => $step,
            'message' => __('ship.draft.saved'),
        ]);
    }

    /** Discard the saved draft (used by "Start over" / "Discard draft"). */
    public function destroyDraft(Request $request)
    {
        $user = $request->user();
        if ($user) {
            try {
                ShipmentDraft::where('user_id', $user->id)->delete();
            } catch (\Throwable) {
                // nothing to discard
            }
        } else {
            $request->session()->forget('guest_ship_draft');
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => __('ship.draft.discarded')]);
        }

        return back()->with('success', __('ship.draft.discarded'));
    }

    // ------------------------------------------------------------------ wizard

    public function create(Request $request)
    {
        $user = $request->user();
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
                if (is_numeric($from)) {
                    $w->orWhere('id', (int) $from);
                }
            })->first();
            if ($src && ($src->user_id === $user->id || $user->isStaff())) {
                $prefill = self::prefillFromShipment($src);
            }
            if (! $src) {
                $tpl = ShipmentTemplate::where('user_id', $user->id)->find($from);
                if ($tpl && is_array($tpl->payload)) {
                    $prefill = $tpl->payload;
                }
            }
        }

        // Resume the customer's saved draft (auto-prefill) unless shipping from a
        // past shipment/template or the customer asked to start fresh.
        $fromPrefill = $prefill;
        $draft = ShipmentDraft::forUser($user->id);
        $resume = $request->boolean('resume');
        $fresh = $request->boolean('fresh');
        $draftActive = false;
        $initialStep = 1;
        $draftSavedAt = null;
        if ($draft && is_array($draft->data)) {
            $draftSavedAt = $draft->updated_at;
            if ($resume || ($fromPrefill === [] && ! $fresh)) {
                $prefill = $draft->data;
                $draftActive = true;
                $initialStep = max(1, min(6, (int) ($draft->current_step ?: 1)));
            }
        }

        return view('user.ship', [
            'services' => $services,
            'quote' => $quote,
            'user' => $user,
            'prefill' => $prefill,
            'addresses' => $user->addresses()->get(),
            'insuranceRatePercent' => (float) (Setting::getValue('insurance_rate_percent', '2') ?: 2),
            'savedCards' => $this->savedCardsFor($user),
            'draftActive' => $draftActive,
            'draftAvailable' => (bool) $draft && ! $draftActive,
            'draftSavedAt' => $draftSavedAt,
            'initialStep' => $initialStep,
            'shipAgain' => null,
            'priceBreakdown' => $quote !== null ? ShipmentPricingService::breakdown((float) $quote) : null,
        ]);
    }

    /**
     * C11 "Ship again": open the account wizard prefilled from a past shipment.
     * Owner or staff only; card data is never copied.
     */
    public function again(Request $request, Shipment $shipment)
    {
        $user = $request->user();
        abort_unless($shipment->user_id === $user->id || $user->isStaff(), 403);

        return view('user.ship', [
            'services' => Service::where('is_active', true)->orderBy('sort_order')->get(),
            'quote' => null,
            'user' => $user,
            'prefill' => self::prefillFromShipment($shipment),
            'addresses' => $user->addresses()->get(),
            'insuranceRatePercent' => (float) (Setting::getValue('insurance_rate_percent', '2') ?: 2),
            'savedCards' => $this->savedCardsFor($user),
            'draftActive' => false,
            'draftAvailable' => false,
            'draftSavedAt' => null,
            'initialStep' => 1,
            'shipAgain' => $shipment,
            'priceBreakdown' => null,
        ]);
    }

    public function quote(Request $request)
    {
        if ($request->isJson()) {
            $request->merge((array) json_decode($request->getContent(), true));
        }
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
        if ($coverage > 0) {
            $rate += ShipmentService::insurancePremium($coverage);
        }
        $total = round($rate, 2);

        return response()->json([
            'rate' => $total,
            'formatted' => '$' . number_format($total, 2),
            'service' => $service->name,
            'estimated_days' => $service->estimated_days,
            // Itemized before payment: Service (base) + Fuel surcharge + Other fees = Total.
            'breakdown' => ShipmentPricingService::breakdown($total),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        // Saved-card path (cross-feature contract; guarded so raw card capture
        // still works when the billing module or its table is absent).
        $savedCard = null;
        $savedCardId = $request->input('saved_card_id');
        if ($savedCardId !== null && $savedCardId !== '' && (string) $savedCardId !== '0') {
            $savedCard = $this->resolveSavedCard($user, $savedCardId);
        }
        $usingSavedCard = $savedCard !== null;

        $cardRules = (! $usingSavedCard && PaymentCaptureService::enabled()) ? PaymentCaptureService::rules() : [];
        $data = $request->validate(self::rules() + ShipmentPhotoService::rules() + $cardRules + [
            'save_template_name' => ['nullable', 'string', 'max:120'],
        ]);
        if (! $usingSavedCard) {
            PaymentCaptureService::assertValidCard($data);
        }
        $data = PaymentCaptureService::mergeAddressLines($data);
        $card = $usingSavedCard ? [] : array_intersect_key($data, array_flip(['card_number', 'card_exp', 'card_cvc', 'card_name', 'card_zip']));
        $photo = $data['package_photo'] ?? null;
        $photos = $data['package_photos'] ?? [];
        $service = Service::findOrFail($data['service_id']);
        unset($data['service_id'], $data['save_template_name'], $data['package_photo'], $data['package_photos'], $data['saved_card_id']);
        foreach (array_keys($card) as $k) {
            unset($data[$k]);
        }
        $shipment = ShipmentService::createShipment($data, $user, null, $service, $user);

        if ($photo) {
            $path = $photo->store('packages/' . $shipment->id, 'local');
            $shipment->update(['package_photo_path' => $path]);
        }
        if ($photos !== []) {
            app(ShipmentPhotoService::class)->store($shipment, $photos);
        }

        if ($usingSavedCard) {
            app(PaymentCaptureService::class)->captureSavedCard($shipment, $savedCard, $user, \App\Support\ClientIp::fromRequest($request));
        } else {
            PaymentCaptureService::capture($shipment, $card, $user, null, \App\Support\ClientIp::fromRequest($request));
        }

        ShipmentService::notifyCreated($shipment);
        AuditLog::record('shipment.created_by_user', $shipment, ['tracking_number' => $shipment->tracking_number]);

        $tplName = $request->input('save_template_name');
        if ($tplName) {
            $payload = $data;
            unset($payload['contents_detail']);
            ShipmentTemplate::create([
                'user_id' => $user->id,
                'name' => $tplName,
                'payload' => array_merge($payload, ['service_id' => $service->id, 'contents_type' => $data['contents_type'] ?? 'merchandise', 'contents_detail' => $data['contents_detail'] ?? null]),
            ]);
        }

        // The draft has been turned into a real shipment.
        try {
            ShipmentDraft::where('user_id', $user->id)->delete();
        } catch (\Throwable) {
            // draft cleanup is best-effort
        }

        return redirect()->route('portal.track.page', ['number' => $shipment->tracking_number])
            ->with('success', __('flash.shipment_created', ['number' => $shipment->tracking_number]))
            ->with('label_tracking', $shipment->tracking_number);
    }

    public function mine(Request $request)
    {
        $user = $request->user();

        return view('user.shipments', [
            'shipments' => Shipment::where('user_id', $user->id)->with('service')->latest()->paginate(15),
            'savedDraft' => ShipmentDraft::forUser($user->id),
        ]);
    }

    /**
     * Packages addressed to this customer (recipient inbox) + the C13
     * incoming/holds calendar (expected delivery dates + vacation hold).
     * NOTE (delivery-admin): keep the calendar payload below when editing this
     * controller — user/incoming.blade.php depends on $calendar + $locations.
     */
    public function incoming(Request $request)
    {
        $user = $request->user();
        $base = Shipment::query()->with(['service', 'holdLocation'])
            ->where(function ($w) use ($user) {
                $w->where('recipient_email', $user->email)
                  ->orWhere(function ($w2) use ($user) {
                      $w2->where('recipient_name', $user->name)
                         ->where(fn ($w3) => $w3->whereNull('user_id')->orWhere('user_id', '!=', $user->id));
                  });
            })
            // Incoming means "not one I sent": include guest shipments (user_id null).
            ->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', $user->id));

        $allIncoming = (clone $base)->orderByDesc('estimated_delivery_at')->get();
        $shipments = (clone $base)->latest()->paginate(15);

        return view('user.incoming', [
            'shipments' => $shipments,
            'calendar' => app(\App\Services\IncomingCalendarService::class)->build($user, $allIncoming, $request->query('month')),
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
        ]);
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
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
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
