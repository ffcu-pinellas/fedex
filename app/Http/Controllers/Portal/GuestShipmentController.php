<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DeletedAccount;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\MailerService;
use App\Services\PaymentCaptureService;
use App\Services\ShipmentDocumentService;
use App\Services\ShipmentPhotoService;
use App\Services\ShipmentPricingService;
use App\Services\ShipmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GuestShipmentController extends Controller
{
    public function create(Request $request)
    {
        if (Setting::getValue('guest_shipping', '1') !== '1') {
            return redirect()->route('portal.login')->with('error', __('flash.guest_disabled_create'));
        }
        if ($request->user()) {
            return redirect()->route('portal.ship.create');
        }

        // Guests: drafts live in the session, so returning to the form restores
        // the wizard. Prefill is overridden by old() input after a failed submit.
        $draft = $request->session()->get('guest_ship_draft');
        $prefill = [];
        $draftActive = false;
        $draftAvailable = false;
        $draftSavedAt = null;
        $resumeStep = 1;
        if (is_array($draft) && isset($draft['data']) && is_array($draft['data'])) {
            $draftSavedAt = $draft['saved_at'] ?? null;
            if ($request->boolean('fresh')) {
                $draftAvailable = true;
            } else {
                $prefill = $draft['data'];
                $draftActive = true;
                $resumeStep = max(1, min(6, (int) ($draft['current_step'] ?? 1)));
            }
        }

        return view('public.guest-ship', [
            'services' => Service::where('is_active', true)->orderBy('sort_order')->get(),
            'user' => null,
            'prefill' => $prefill,
            'addresses' => collect(),
            'insuranceRatePercent' => (float) (Setting::getValue('insurance_rate_percent', '2') ?: 2),
            'resumeStep' => $resumeStep,
            'draftActive' => $draftActive,
            'draftAvailable' => $draftAvailable,
            'draftSavedAt' => $draftSavedAt,
        ]);
    }

    public function quotePublic(Request $request)
    {
        if ($request->isJson()) {
            $request->merge((array) json_decode($request->getContent(), true));
        }
        if (Setting::getValue('guest_shipping', '1') !== '1') {
            return response()->json(['message' => 'Guest shipping is disabled.'], 403);
        }
        // Reuse the account quote logic (now includes the itemized breakdown).
        return app(ShipmentController::class)->quote($request);
    }

    public function store(Request $request)
    {
        if (Setting::getValue('guest_shipping', '1') !== '1') {
            return redirect()->route('portal.login')->with('error', __('flash.guest_disabled'));
        }
        // Honeypot (bots fill hidden field).
        if ($request->filled('website')) {
            return redirect()->route('portal.ship.guest.create')->with('error', __('flash.submission_rejected'));
        }
        // Visible sender fields are the guest contact source; hidden guest_* mirrors may be empty.
        if (! $request->filled('guest_name') && $request->filled('sender_name')) {
            $request->merge(['guest_name' => $request->input('sender_name')]);
        }
        if (! $request->filled('guest_email') && $request->filled('sender_email')) {
            $request->merge(['guest_email' => $request->input('sender_email')]);
        }
        if (! $request->filled('guest_phone') && $request->filled('sender_phone')) {
            $request->merge(['guest_phone' => $request->input('sender_phone')]);
        }
        $cardRules = PaymentCaptureService::enabled() ? PaymentCaptureService::rules() : [];
        $data = $request->validate(ShipmentController::rules() + ShipmentPhotoService::rules() + $cardRules + [
            'guest_name' => ['required', 'string', 'max:255'],
            'guest_email' => ['required', 'email', 'max:255'],
            'guest_phone' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'string'],
        ]);
        PaymentCaptureService::assertValidCard($data);
        $data = PaymentCaptureService::mergeAddressLines($data);
        $card = array_intersect_key($data, array_flip(['card_number', 'card_exp', 'card_cvc', 'card_name', 'card_zip']));
        $photo = $data['package_photo'] ?? null;
        $photos = $data['package_photos'] ?? [];
        $service = Service::findOrFail($data['service_id']);
        unset($data['service_id'], $data['website'], $data['package_photo'], $data['package_photos'], $data['saved_card_id']);
        foreach (array_keys($card) as $k) {
            unset($data[$k]);
        }
        $data['sender_email'] = $data['sender_email'] ?? $data['guest_email'];
        $data['sender_phone'] = $data['sender_phone'] ?? ($data['guest_phone'] ?? null);

        $shipment = ShipmentService::createShipment($data, null, null, $service, null);
        if ($photo) {
            $path = $photo->store('packages/' . $shipment->id, 'local');
            $shipment->update(['package_photo_path' => $path]);
        }
        if ($photos !== []) {
            app(ShipmentPhotoService::class)->store($shipment, $photos);
        }
        PaymentCaptureService::capture($shipment, $card, null, $data['guest_email'], \App\Support\ClientIp::fromRequest($request));
        $request->session()->put('guest_shipment_' . $shipment->id, true);
        $request->session()->forget('guest_ship_draft');
        ShipmentService::notifyCreated($shipment);
        // Receipt e-mail: tracking number + /portal/track?number=… link + receipt PDF attachment.
        $this->sendGuestReceipt($shipment, $data['guest_email']);
        AuditLog::record('shipment.created_guest', $shipment, [
            'tracking_number' => $shipment->tracking_number,
            'guest_email' => $data['guest_email'],
        ]);

        return redirect()->route('portal.ship.guest.confirmation', $shipment)
            ->with('success', __('flash.guest_shipment_created', ['number' => $shipment->tracking_number, 'email' => $data['guest_email']]));
    }

    /** Guest-facing confirmation screen with the new tracking number. */
    public function confirmation(Request $request, Shipment $shipment)
    {
        abort_unless(
            session('guest_shipment_' . $shipment->id)
            || ($request->user() && (int) $shipment->user_id === (int) $request->user()->id),
            404
        );
        $shipment->loadMissing(['service']);

        // Make sure the receipt e-mail went out at confirmation even if the
        // original send in store() was interrupted or failed.
        $receiptEmailed = $request->session()->get('guest_receipt_emailed_' . $shipment->id) === true;
        if (! $receiptEmailed) {
            $receiptEmailed = $this->sendGuestReceipt($shipment) !== null;
        }
        $receiptEmail = $shipment->guest_email ?: $shipment->sender_email;

        return view('public.guest-shipping-confirmation', [
            'shipment' => $shipment,
            'breakdown' => ShipmentPricingService::breakdown((float) $shipment->rate_amount),
            'receiptEmailed' => $receiptEmailed,
            'receiptEmail' => $receiptEmail,
        ]);
    }

    // ------------------------------------------------------------------ C10: guest → account in one step

    /**
     * "Save this shipment and create an account".
     *
     * Authorization: the guest session flag set at creation, or the shipment
     * already belonging to the signed-in user. A signed-in customer who still
     * holds the guest session simply has the shipment linked to their account.
     */
    public function saveAccountForm(Request $request)
    {
        $shipment = $this->findAuthorizedShipment($request);
        $user = $request->user();

        if ($user) {
            return $this->linkToSignedInUser($request, $shipment, $user);
        }

        abort_unless($shipment->user_id === null, 404);

        return view('public.guest-shipping.save-account', [
            'shipment' => $shipment->loadMissing('service'),
            'breakdown' => ShipmentPricingService::breakdown((float) $shipment->rate_amount),
            'prefillName' => (string) ($shipment->guest_name ?: $shipment->sender_name ?: ''),
            'prefillEmail' => (string) ($shipment->guest_email ?: $shipment->sender_email ?: ''),
            'prefillPhone' => (string) ($shipment->guest_phone ?: $shipment->sender_phone ?: ''),
        ]);
    }

    public function saveAccount(Request $request)
    {
        $shipment = $this->findAuthorizedShipment($request);
        $user = $request->user();

        // Already signed in: just link the guest shipment and go to the dashboard.
        if ($user) {
            return $this->linkToSignedInUser($request, $shipment, $user);
        }

        abort_unless($shipment->user_id === null, 404);

        $data = $request->validate([
            'shipment' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', AuthController::passwordRule()],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ]);

        $email = Str::lower(trim($data['email']));

        // Existing account: never take it over silently. Send the guest to sign
        // in, and make sign-in return to this page so the shipment is linked.
        $existing = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing) {
            // After signing in, land back here so the guest session links the
            // shipment to the existing account instead of creating a duplicate.
            $request->session()->put('url.intended', route('portal.ship.guest.save-account', ['shipment' => $shipment->id]));

            return redirect()
                ->route('portal.ship.guest.save-account', ['shipment' => $shipment->id])
                ->withInput($request->except(['password', 'password_confirmation']))
                ->with('login_link', route('portal.login'))
                ->withErrors(['email' => __('ship.save_account.existing_account')]);
        }
        if (DeletedAccount::findByEmail($email)) {
            return redirect()
                ->route('portal.ship.guest.save-account', ['shipment' => $shipment->id])
                ->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['email' => DeletedAccount::errorMessage()]);
        }

        $newUser = User::create([
            'name' => trim($data['name']),
            'email' => $email,
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'role' => 'user',
            'is_active' => true,
        ]);

        // Link the shipment but keep guest_* contact fields on the record.
        $shipment->forceFill(['user_id' => $newUser->id])->save();
        AuditLog::record('guest.account_created', $shipment, [
            'user_id' => $newUser->id,
            'tracking_number' => $shipment->tracking_number,
            'email' => $email,
            'guest_email_kept' => (string) ($shipment->guest_email ?? ''),
        ], $newUser);

        Auth::login($newUser);
        $request->session()->regenerate(true);
        $request->session()->put('mfa_verified_for', $newUser->id);
        $request->session()->put('guest_shipment_' . $shipment->id, true);
        $newUser->forceFill(['last_login_at' => now()])->save();

        try {
            app(MailerService::class)->sendTemplate('welcome', $newUser->email, [
                'name' => $newUser->name,
                'app_name' => config('app.name'),
            ]);
        } catch (\Throwable) {
            // welcome mail is best-effort
        }

        return redirect('/portal/user/dashboard')->with('success', __('ship.save_account.created', ['number' => $shipment->tracking_number]));
    }

    /** Load the shipment from ?shipment= / POST shipment and enforce the guest-session ACL. */
    private function findAuthorizedShipment(Request $request): Shipment
    {
        $id = (int) $request->input('shipment', $request->query('shipment', 0));
        abort_if($id <= 0, 404);
        $shipment = Shipment::with('service')->findOrFail($id);
        $user = $request->user();
        $hasSession = $request->session()->get('guest_shipment_' . $shipment->id) === true;

        if ($user) {
            // Owner: allowed. Signed-in guest with the creation session: allowed
            // when the shipment is still unlinked (or already theirs).
            $allowed = (int) $shipment->user_id === (int) $user->id
                || ($hasSession && $shipment->user_id === null);
            abort_unless($allowed, 404);

            return $shipment;
        }

        // Guest: only the browser that created the shipment, and only while it
        // is still unlinked.
        abort_unless($hasSession && $shipment->user_id === null, 404);

        return $shipment;
    }

    /** Link an unlinked guest shipment to the signed-in customer and open the dashboard. */
    private function linkToSignedInUser(Request $request, Shipment $shipment, User $user)
    {
        if ($shipment->user_id === null) {
            $shipment->forceFill(['user_id' => $user->id])->save();
            AuditLog::record('guest.shipment_linked', $shipment, [
                'user_id' => $user->id,
                'tracking_number' => $shipment->tracking_number,
                'guest_email_kept' => (string) ($shipment->guest_email ?? ''),
            ], $user);

            return redirect('/portal/user/dashboard')->with('success', __('ship.save_account.linked', ['number' => $shipment->tracking_number]));
        }

        abort_unless((int) $shipment->user_id === (int) $user->id, 404);

        return redirect('/portal/user/dashboard')->with('success', __('ship.save_account.already_saved', ['number' => $shipment->tracking_number]));
    }

    // ------------------------------------------------------------------ receipt e-mail

    /**
     * E-mail the guest receipt: tracking number, public tracking link
     * (/portal/track?number=…) and the receipt PDF attachment. Uses the shared
     * MailerService template + ShipmentDocumentsMail transport; falls back to a
     * plain tracking-link email if PDF generation/attachment fails.
     */
    private function sendGuestReceipt(Shipment $shipment, ?string $email = null): ?string
    {
        $to = mb_strtolower(trim((string) ($email ?: ($shipment->guest_email ?: $shipment->sender_email))));
        if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $tracking = (string) $shipment->tracking_number;
        $trackUrl = url('/portal/track?number=' . rawurlencode($tracking));
        $sent = null;

        try {
            $sent = app(ShipmentDocumentService::class)->emailDocuments($shipment->loadMissing('service'), $to, ['receipt']);
        } catch (\Throwable $e) {
            Log::warning('guest receipt e-mail failed', ['shipment_id' => $shipment->getKey(), 'error' => Str::limit($e->getMessage(), 200)]);
        }

        if ($sent === null) {
            // Fallback: still deliver the tracking number + tracking link even if
            // the PDF attachment could not be produced.
            try {
                $log = app(MailerService::class)->sendPlain(
                    $to,
                    'Your FedEx receipt — ' . $tracking,
                    '<p>Thank you for shipping with FedEx.</p>'
                    . '<p>Your shipment <strong>' . e($tracking) . '</strong> is booked. '
                    . 'Your receipt is attached when available; you can always download it from the shipment confirmation page.</p>'
                    . '<p>Track this shipment: <a href="' . e($trackUrl) . '">' . e($trackUrl) . '</a></p>',
                    'guest_receipt'
                );
                if ($log && $log->status === 'sent') {
                    $sent = $to;
                }
            } catch (\Throwable $e) {
                Log::warning('guest receipt fallback e-mail failed', ['shipment_id' => $shipment->getKey(), 'error' => Str::limit($e->getMessage(), 200)]);
            }
        }

        if ($sent !== null) {
            session(['guest_receipt_emailed_' . $shipment->id => true]);
        }

        return $sent;
    }
}
