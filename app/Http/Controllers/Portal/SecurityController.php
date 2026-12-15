<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LoginActivity;
use App\Services\MfaService;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class SecurityController extends Controller
{
    public function __construct(private MfaService $mfa) {}

    // ---------------- Challenge (post-password gate) ----------------

    public function challenge(Request $request)
    {
        $user = $request->user();
        if ((int) session('mfa_verified_for') === (int) $user->id && !$request->session()->has('mfa_stepup_only')) {
            return redirect(session('mfa_stepup_intended') ?: $user->dashboardPath());
        }
        // Step-up challenges (sensitive actions) always show the gate.
        return view('portal.security.challenge', [
            'user' => $user,
            'methods' => $this->mfa->methods($user),
            'locked' => $this->mfa->isLocked($user),
            'lockMinutes' => $this->mfa->remainingLockMinutes($user),
            'mode' => $this->mfa->mode(),
        ]);
    }

    public function sendOtp(Request $request)
    {
        $user = $request->user();
        $key = 'otp-send:' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => __('flash.otp_wait')], 429);
            }
            return back()->withErrors(['otp' => __('flash.otp_wait')]);
        }
        RateLimiter::hit($key, 60);
        $this->mfa->sendEmailOtp($user);
        AuditLog::record('mfa_otp_sent', $user);
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => __('flash.otp_sent')]);
        }
        return back()->with('success', __('flash.otp_sent'));
    }

    public function verifyOtp(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'digits:6']]);
        $user = $request->user();
        if (!$this->mfa->verifyEmailOtp($user, $data['code'])) {
            return back()->withErrors(['otp' => $this->failureMessage($user)])->withInput();
        }
        return $this->finishChallenge($request, $user, 'email');
    }

    public function verifyPin(Request $request)
    {
        $data = $request->validate(['pin' => ['required', 'string', 'digits_between:4,6']]);
        $user = $request->user();
        if (!$this->mfa->verifyPin($user, $data['pin'])) {
            return back()->withErrors(['pin' => $this->failureMessage($user)]);
        }
        return $this->finishChallenge($request, $user, 'pin');
    }

    public function verifyTotp(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $request->user();
        $code = trim($data['code']);
        $ok = $this->mfa->verifyTotp($user, $code);
        if (!$ok) {
            $ok = $this->mfa->useRecoveryCode($user, $code);
        }
        if (!$ok) {
            return back()->withErrors(['totp' => $this->failureMessage($user)])->withInput();
        }
        return $this->finishChallenge($request, $user, 'totp');
    }

    private function finishChallenge(Request $request, $user, string $via)
    {
        $request->session()->put('mfa_verified_for', $user->id);
        $this->mfa->markStepUp();
        AuditLog::record('mfa_verified', $user, ['via' => $via]);
        $intended = $request->session()->pull('mfa_stepup_intended')
            ?: $request->session()->pull('url.intended')
            ?: $user->dashboardPath();
        if (str_contains((string) $intended, 'security/challenge')) {
            $intended = $user->dashboardPath();
        }
        return redirect($intended)->with('success', __('flash.identity_verified'));
    }

    private function failureMessage($user): string
    {
        if ($this->mfa->isLocked($user)) {
            return 'Too many failed attempts. Sign-in verification is locked for ' . $this->mfa->remainingLockMinutes($user) . ' minute(s).';
        }
        return 'That code was not correct. Please try again.';
    }

    // ---------------- Security center ----------------

    public function index(Request $request)
    {
        $user = $request->user();
        $activities = LoginActivity::where('user_id', $user->id)->latest()->take(15)->get();
        $sessionCount = null;
        try {
            if (DB::getSchemaBuilder()->hasTable('sessions')) {
                $sessionCount = DB::table('sessions')->where('user_id', $user->id)->count();
            }
        } catch (\Throwable) {
        }
        return view('portal.security.index', [
            'user' => $user,
            'methods' => $this->mfa->methods($user),
            'passkeys' => $user->webAuthnCredentials()->get(),
            'activities' => $activities,
            'sessionCount' => $sessionCount,
            'mode' => $this->mfa->mode(),
            'recoveryCodes' => session('recovery_codes'),
        ]);
    }

    public function setPin(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'pin' => ['required', 'digits_between:4,6'],
            'pin_confirmation' => ['required', 'same:pin'],
            'current_password' => ['nullable', 'string'],
            'current_pin' => ['nullable', 'string'],
        ]);
        // Step-up: prove identity with current password (first setup) or current PIN.
        if ($this->mfa->hasPin($user)) {
            if (!$data['current_pin'] || !$this->mfa->verifyPin($user, $data['current_pin'])) {
                return back()->withErrors(['current_pin' => __('flash.current_pin_incorrect')]);
            }
        } else {
            if (!$data['current_password'] || !Hash::check($data['current_password'], $user->password)) {
                return back()->withErrors(['current_password' => __('flash.password_incorrect')]);
            }
        }
        $this->mfa->setPin($user, $data['pin']);
        AuditLog::record('mfa_pin_set', $user);
        return back()->with('success', __('flash.pin_updated'));
    }

    public function enableEmailOtp(Request $request)
    {
        $user = $request->user();
        $this->mfa->sendEmailOtp($user);
        AuditLog::record('mfa_email_enabled', $user);
        return back()->with('success', 'Email verification enabled — a test code was sent to ' . $user->email . '. Verify it on the sign-in challenge to complete setup.');
    }

    public function removeMethod(Request $request, string $method)
    {
        $user = $request->user();
        $data = $request->validate(['current_password' => ['required', 'string']]);
        if (!Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => __('flash.password_incorrect')]);
        }
        if (!in_array($method, ['email', 'pin', 'totp', 'passkey'], true)) {
            abort(404);
        }
        $remaining = array_values(array_diff($this->mfa->methods($user), [$method]));
        if ($this->mfa->mode() === 'strict' && !$remaining) {
            return back()->withErrors(['method' => __('flash.mfa_method_removed_strict')]);
        }
        match ($method) {
            'pin' => $user->forceFill(['pin_hash' => null])->save(),
            'totp' => $this->mfa->disableTotp($user),
            'passkey' => $user->webAuthnCredentials()->delete(),
            default => null,
        };
        $this->mfa->removeMethod($user, $method);
        $user->refresh();
        if ($method === 'passkey' && $user->hasMfaMethod('passkey')) {
            $this->mfa->removeMethod($user, 'passkey');
        }
        AuditLog::record('mfa_method_removed', $user, ['method' => $method]);
        return back()->with('success', __('flash.mfa_method_removed', ['method' => ucfirst($method)]));
    }

    public function totpSetup(Request $request)
    {
        $user = $request->user();
        // Reuse the pending secret for this setup session: generating a fresh
        // one on every page load meant a reload (or opening the page twice)
        // silently invalidated the key already entered into the authenticator
        // app (e.g. Duo), so its codes never matched.
        $secret = (string) $request->session()->get('totp_pending_secret', '');
        if ($secret === '') {
            $secret = $this->mfa->generateTotpSecret();
            $request->session()->put('totp_pending_secret', $secret);
        }
        $url = $this->mfa->totpOtpAuthUrl($user, $secret);
        $qr = null;
        try {
            // BaconQrCode v3: Writer takes a RendererInterface; the SVG
            // backend must be wrapped in an ImageRenderer.
            $renderer = new ImageRenderer(new RendererStyle(400), new SvgImageBackEnd());
            $qr = (new Writer($renderer))->writeString($url, 'UTF-8', ErrorCorrectionLevel::M());
        } catch (\Throwable $e) {
            // Never log the URL — it contains the secret.
            Log::warning('totp qr generation failed', ['exception' => $e::class]);
        }
        return view('portal.security.totp-setup', [
            'user' => $user,
            'secret' => $secret,
            'qr' => $qr,
        ]);
    }

    public function totpEnable(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['code' => ['required', 'string', 'digits:6']]);
        $secret = (string) $request->session()->get('totp_pending_secret');
        if (!$secret) {
            return redirect()->route('portal.security.totp.setup')->withErrors(['code' => __('flash.setup_expired')]);
        }
        if (!$this->mfa->verifyTotp($user, $data['code'], $secret)) {
            return back()->withErrors(['code' => __('flash.totp_code_wrong')]);
        }
        $codes = $this->mfa->enableTotp($user, $secret);
        $request->session()->forget('totp_pending_secret');
        AuditLog::record('mfa_totp_enabled', $user);
        return redirect()->route('portal.security')->with('success', 'Authenticator app connected. Save your recovery codes now — they are shown only once.')->with('recovery_codes', $codes);
    }

    public function totpDisable(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'code' => ['required', 'string', 'digits:6'],
        ]);
        if (!Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => __('flash.password_incorrect')]);
        }
        if (!$this->mfa->verifyTotp($user, $data['code'])) {
            return back()->withErrors(['code' => __('flash.totp_code_wrong_short')]);
        }
        $this->mfa->disableTotp($user);
        AuditLog::record('mfa_totp_disabled', $user);
        return redirect()->route('portal.security')->with('success', __('flash.totp_disabled'));
    }

    public function recoveryRegenerate(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['current_password' => ['required', 'string']]);
        if (!Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => __('flash.password_incorrect')]);
        }
        if (!$user->two_factor_secret) {
            return back()->withErrors(['recovery' => __('flash.recovery_setup_first')]);
        }
        $codes = [];
        for ($i = 0; $i < 8; $i++) $codes[] = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $user->two_factor_recovery_codes = $codes;
        $user->save();
        AuditLog::record('mfa_recovery_regenerated', $user);
        return back()->with('success', __('flash.recovery_generated'))->with('recovery_codes', $codes);
    }

    public function deletePasskey(Request $request, int $credential)
    {
        $user = $request->user();
        $key = $user->webAuthnCredentials()->where('id', $credential)->first();
        if (!$key) abort(404);
        $key->delete();
        AuditLog::record('passkey_deleted', $user, ['credential_id' => $credential]);
        if (!$user->webAuthnCredentials()->whereEnabled()->exists()) {
            $this->mfa->removeMethod($user, 'passkey');
        }
        return back()->with('success', __('flash.passkey_removed'));
    }

    public function revokeSessions(Request $request)
    {
        $user = $request->user();
        try {
            if (DB::getSchemaBuilder()->hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)
                    ->where('id', '!=', $request->session()->getId())->delete();
            }
        } catch (\Throwable) {
        }
        AuditLog::record('sessions_revoked', $user);
        return back()->with('success', __('flash.sessions_revoked'));
    }
}
