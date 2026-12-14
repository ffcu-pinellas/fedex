<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ShipmentTemplate;
use App\Models\User;
use Illuminate\Http\Request;

class AdminUserControlsController extends Controller
{
    /** Delivery preferences, standing instructions, vacation dates, locale. */
    public function delivery(Request $request, User $user)
    {
        $data = $request->validate([
            'delivery_instructions' => ['nullable', 'string', 'max:2000'],
            'remote_sign_default' => ['nullable', 'boolean'],
            'vacation_start' => ['nullable', 'date'],
            'vacation_end' => ['nullable', 'date', 'after_or_equal:vacation_start'],
            'preferred_locale' => ['required', 'in:en,es'],
        ]);
        $user->update([
            'delivery_instructions' => $data['delivery_instructions'] ?? null,
            'remote_sign_default' => (bool) ($data['remote_sign_default'] ?? false),
            'vacation_start' => $data['vacation_start'] ?? null,
            'vacation_end' => $data['vacation_end'] ?? null,
            'preferred_locale' => $data['preferred_locale'],
        ]);
        AuditLog::record('user.admin_delivery_updated', $user, [
            'vacation_start' => $data['vacation_start'] ?? null,
            'vacation_end' => $data['vacation_end'] ?? null,
            'locale' => $data['preferred_locale'],
        ], $request->user());
        return back()->with('success', 'Delivery preferences updated for ' . $user->name . '.');
    }

    /** Staff position / department / hourly rate. */
    public function staff(Request $request, User $user)
    {
        $data = $request->validate([
            'position' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0'],
            'branch' => ['nullable', 'string', 'max:100'],
        ]);
        $user->update($data);
        AuditLog::record('user.admin_staff_updated', $user, ['position' => $data['position'] ?? null], $request->user());
        return back()->with('success', 'Staff details updated for ' . $user->name . '.');
    }

    /** Add a shipment template for the user by copying an existing shipment. */
    public function templateStore(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'tracking_number' => ['required', 'string', 'max:40'],
        ]);
        $number = \App\Services\TrackingNumberService::normalize($data['tracking_number']);
        $src = \App\Models\Shipment::where('tracking_number', $number)->first();
        abort_unless($src, 422, 'No shipment found with tracking number ' . $number . '.');
        $fields = ['service_id', 'sender_name', 'sender_address', 'sender_city', 'sender_state', 'sender_postal', 'sender_country', 'sender_phone', 'sender_email', 'recipient_name', 'recipient_address', 'recipient_city', 'recipient_state', 'recipient_postal', 'recipient_country', 'recipient_phone', 'recipient_email', 'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'packages', 'declared_value', 'cod_amount', 'insurance_amount', 'contents_type', 'contents_detail', 'billing_ref_po', 'billing_ref_dept', 'billing_ref_invoice', 'notes'];
        $payload = [];
        foreach ($fields as $f) {
            if ($src->{$f} !== null && $src->{$f} !== '') $payload[$f] = $src->{$f};
        }
        $tpl = ShipmentTemplate::create(['user_id' => $user->id, 'name' => $data['name'], 'payload' => $payload]);
        AuditLog::record('user.admin_template_created', $user, ['template_id' => $tpl->id, 'from' => $number], $request->user());
        return back()->with('success', 'Template "' . $tpl->name . '" added for ' . $user->name . '.');
    }

    public function templateDelete(Request $request, User $user, ShipmentTemplate $template)
    {
        abort_unless($template->user_id === $user->id, 403);
        $name = $template->name;
        $template->delete();
        AuditLog::record('user.admin_template_deleted', $user, ['template' => $name], $request->user());
        return back()->with('success', 'Template "' . $name . '" removed.');
    }

    /** Sign-in Security admin actions. */
    public function security(Request $request, User $user)
    {
        $data = $request->validate(['action' => ['required', 'in:clear_lock,remove_totp,remove_passkeys,remove_pin,remove_email_otp,enable_email_otp']]);
        $methods = array_values(array_filter(array_map('trim', explode(',', (string) $user->mfa_methods))));
        $saveMethods = function (array $keep) use ($user) {
            $user->forceFill(['mfa_methods' => implode(',', $keep)])->save();
        };
        switch ($data['action']) {
            case 'clear_lock':
                $user->forceFill(['mfa_failed_attempts' => 0, 'mfa_locked_until' => null])->save();
                $msg = 'MFA lockout cleared.';
                break;
            case 'remove_totp':
                $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_enabled_at' => null])->save();
                $saveMethods(array_diff($methods, ['totp', 'authenticator', 'recovery']));
                $msg = 'Authenticator app removed.';
                break;
            case 'remove_passkeys':
                $user->webAuthnCredentials()->delete();
                $saveMethods(array_diff($methods, ['passkey']));
                $msg = 'All passkeys removed.';
                break;
            case 'remove_pin':
                $user->forceFill(['pin_hash' => null])->save();
                $saveMethods(array_diff($methods, ['pin']));
                $msg = 'PIN removed.';
                break;
            case 'enable_email_otp':
                $saveMethods(array_values(array_unique(array_merge($methods, ['email']))));
                $msg = 'Email OTP method enabled for the user.';
                break;
            case 'remove_email_otp':
                $user->forceFill(['otp_code' => null, 'otp_expires_at' => null])->save();
                $saveMethods(array_diff($methods, ['email', 'otp']));
                $msg = 'Email OTP method disabled.';
                break;
        }
        AuditLog::record('user.admin_security_' . $data['action'], $user, [], $request->user());
        return back()->with('success', $msg ?? 'Done.');
    }
}
