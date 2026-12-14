<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\TrackingSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Public "Notify me" endpoint + token unsubscribe for tracking updates.
 *
 * Contract used by the tracking page form (routes/features/tracking_notify.php):
 *   POST /portal/track/notify  (web + CSRF)
 *     number (or tracking), email, phone, channels[] (email|sms),
 *     events[] (picked_up|in_transit|out_for_delivery|delivered)
 *   GET  /portal/track/unsubscribe/{token}
 *
 * The legacy e-mail-only route (portal.track.subscribe) keeps working; both
 * write the same tracking_subscriptions rows.
 */
class TrackingNotifyController extends Controller
{
    public function __construct(
        private TrackingSubscriptionService $subscriptions,
    ) {}

    public function notify(Request $request): RedirectResponse|JsonResponse
    {
        // Feature switch shared with the legacy subscribe form.
        if (Setting::getValue('tracking_subscriptions_enabled', '1') !== '1') {
            $message = (string) __('tracking_notify.flash.disabled');

            return $this->failure($request, ['channels' => [$message]], $message);
        }

        $input = $request->all();
        $rawNumber = $input['number'] ?? $input['tracking'] ?? '';
        $rawNumber = is_scalar($rawNumber) ? trim((string) $rawNumber) : '';

        $channels = $this->cleanList($input['channels'] ?? []);
        $events = $this->cleanList($input['events'] ?? []);
        $email = mb_strtolower(trim(is_scalar($input['email'] ?? null) ? (string) $input['email'] : ''));
        $phone = $this->subscriptions->normalizePhone(is_scalar($input['phone'] ?? null) ? (string) $input['phone'] : null);

        $normalized = [
            'number' => $this->subscriptions->normalizeNumber($rawNumber),
            'email' => $email,
            'phone' => $phone,
            'channels' => $channels,
            'events' => $events,
        ];

        $emailNeeded = in_array('email', $channels, true);
        $smsNeeded = in_array('sms', $channels, true);

        $validator = Validator::make($normalized, [
            'number' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9]{4,40}$/'],
            'email' => [Rule::requiredIf($emailNeeded), 'nullable', 'email', 'max:255'],
            'phone' => [
                Rule::requiredIf($smsNeeded),
                'nullable',
                'string',
                'max:40',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && $value !== '' && ! $this->subscriptions->isValidPhone($value)) {
                        $fail((string) __('tracking_notify.validation.phone_invalid'));
                    }
                },
            ],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['in:email,sms'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['in:picked_up,in_transit,out_for_delivery,delivered'],
        ], [
            'number.required' => __('tracking_notify.validation.number_required'),
            'number.regex' => __('tracking_notify.validation.number_invalid'),
            'email.required' => __('tracking_notify.validation.email_required'),
            'email.email' => __('tracking_notify.validation.email_invalid'),
            'phone.required' => __('tracking_notify.validation.phone_required'),
            'phone.string' => __('tracking_notify.validation.phone_invalid'),
            'channels.required' => __('tracking_notify.validation.channels_required'),
            'channels.min' => __('tracking_notify.validation.channels_required'),
            'channels.*.in' => __('tracking_notify.validation.channel_invalid'),
            'events.required' => __('tracking_notify.validation.events_required'),
            'events.min' => __('tracking_notify.validation.events_required'),
            'events.*.in' => __('tracking_notify.validation.event_invalid'),
        ]);

        if ($validator->fails()) {
            return $this->failure($request, $validator->errors()->toArray(), $validator->errors()->first());
        }

        $data = $validator->validated();
        $shipment = $this->subscriptions->findShipment((string) $data['number']);

        $subscription = $this->subscriptions->subscribe((string) $data['number'], [
            'email' => $data['email'] ?? '',
            'phone' => $data['phone'] ?? '',
            'channels' => $data['channels'],
            'events' => $data['events'],
            'locale' => app()->getLocale(),
        ]);

        $message = (string) __('tracking_notify.flash.subscribed');
        // Unknown numbers are accepted (the package may be pre-registered): note it
        // politely instead of blocking the sign-up.
        $note = $shipment ? null : (string) __('tracking_notify.flash.not_found_note', ['number' => $subscription->tracking_number]);

        if ($request->expectsJson() || $request->wantsJson()) {
            $payload = [
                'ok' => true,
                'message' => $message,
                'tracking_number' => $subscription->tracking_number,
                'email' => $subscription->email,
                'phone' => $subscription->phone,
                'channels' => $subscription->channels,
                'events' => $subscription->events,
                'active' => (bool) $subscription->active,
            ];
            if ($note !== null) {
                $payload['note'] = $note;
            }

            return response()->json($payload);
        }

        $redirect = back()
            ->with('success', $message)
            ->withInput($request->only('number', 'tracking', 'email', 'phone', 'channels', 'events'));
        if ($note !== null) {
            $redirect->with('tracking_notify_note', $note);
        }

        return $redirect;
    }

    /**
     * Token unsubscribe. The shared routes/web.php already registers
     * GET /portal/track/unsubscribe/{token} → PublicController::unsubscribeTrack;
     * this method backs the feature-route fallback and the admin service path.
     * Both disable the row (active=false + unsubscribed_at) rather than delete it.
     */
    public function unsubscribe(string $token): RedirectResponse
    {
        $this->subscriptions->unsubscribeByToken($token);

        return redirect('/portal/track')->with('success', (string) __('tracking_notify.flash.unsubscribed'));
    }

    /** @param  array<string, mixed>  $errors */
    private function failure(Request $request, array $errors, ?string $message = null): RedirectResponse|JsonResponse
    {
        $message = $message ?: 'Please check the highlighted fields and try again.';

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['ok' => false, 'message' => $message, 'errors' => $errors], 422);
        }

        return back()->withErrors($errors)->withInput($request->only('number', 'tracking', 'email', 'phone', 'channels', 'events'));
    }

    /** @return array<int, string> */
    private function cleanList(mixed $value): array
    {
        $items = is_array($value) ? $value : ($value === null || $value === '' ? [] : [$value]);
        $out = [];
        foreach ($items as $item) {
            if (! is_scalar($item)) {
                continue;
            }
            $clean = strtolower(trim((string) $item));
            if ($clean !== '') {
                $out[] = $clean;
            }
        }

        return array_values(array_unique($out));
    }
}
