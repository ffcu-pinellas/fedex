<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

class MfaService
{
    public const MODES = ['off', 'optional', 'staff', 'required_all', 'strict'];
    public const METHODS = ['email', 'pin', 'totp', 'passkey'];

    public function mode(): string
    {
        // Default: two-step verification for everyone (admins, staff and customers).
        // Enforcement still only applies when the user has an enrolled method
        // (see challengeEnforced), and admins can change this in Settings.
        $mode = (string) Setting::getValue('mfa_mode', 'required_all');
        return in_array($mode, self::MODES, true) ? $mode : 'required_all';
    }

    public function lockMinutes(): int
    {
        return max(1, (int) Setting::getValue('mfa_lock_minutes', '15'));
    }

    public function maxAttempts(): int
    {
        return 5;
    }

    /** @return \DateTimeInterface|null When global MFA suspension ends (setting mfa_suspended_until). */
    public function globalSuspensionUntil(): ?\DateTimeInterface
    {
        $until = trim((string) Setting::getValue('mfa_suspended_until', ''));
        if ($until === '') return null;
        try {
            $when = \Illuminate\Support\Carbon::parse($until);
        } catch (\Throwable) {
            return null;
        }
        return $when->isFuture() ? $when : null;
    }

    public function globallySuspended(): bool
    {
        return $this->globalSuspensionUntil() !== null;
    }

    /** Temporarily turn MFA off for everyone (admins, staff and customers). */
    public function suspendGlobally(int $hours): \DateTimeInterface
    {
        $until = now()->addHours(max(1, $hours));
        Setting::setValue('mfa_suspended_until', $until->toDateTimeString(), 'string', 'security');
        Setting::flushCache();
        return $until;
    }

    public function resumeGlobally(): void
    {
        Setting::setValue('mfa_suspended_until', '', 'string', 'security');
        Setting::flushCache();
    }

    /** Whether this user must pass a challenge after password login. */
    public function challengeRequired(User $user): bool
    {
        // Temporary suspensions win over every policy (global first, then per-user).
        if ($this->globallySuspended() || $user->isMfaSuspended()) return false;

        // Explicit per-user admin override wins over the global mode.
        $override = $user->mfaEnforcementOverride();
        if ($override === 'exempt') return false;
        if ($override === 'required') return true;

        return match ($this->mode()) {
            'off' => false,
            'required_all', 'strict' => true,
            'staff' => $user->isStaff(),
            'optional' => $user->mfaEnrolled(),
            default => false,
        };
    }

    /** Challenge is enforced only when the user has at least one enrolled method (or strict/forced mode). */
    public function challengeEnforced(User $user): bool
    {
        if (!$this->challengeRequired($user)) return false;
        return $user->mfaEnrolled()
            || $this->mode() === 'strict'
            || $user->mfaEnforcementOverride() === 'required';
    }

    public function isLocked(User $user): bool
    {
        return $user->isMfaLocked();
    }

    public function remainingLockMinutes(User $user): int
    {
        if (!$user->mfa_locked_until) return 0;
        return max(0, (int) now()->diffInMinutes($user->mfa_locked_until, false));
    }

    public function recordFailure(User $user): void
    {
        $user->mfa_failed_attempts = ((int) $user->mfa_failed_attempts) + 1;
        if ($user->mfa_failed_attempts >= $this->maxAttempts()) {
            $user->mfa_locked_until = now()->addMinutes($this->lockMinutes());
            $user->mfa_failed_attempts = 0;
        }
        $user->save();
    }

    public function recordSuccess(User $user): void
    {
        if ((int) $user->mfa_failed_attempts !== 0 || $user->mfa_locked_until) {
            $user->mfa_failed_attempts = 0;
            $user->mfa_locked_until = null;
            $user->save();
        }
    }

    // ---------- Email OTP ----------
    public function sendEmailOtp(User $user): void
    {
        $code = (string) random_int(100000, 999999);
        $user->otp_code = hash('sha256', $code);
        $user->otp_expires_at = now()->addMinutes(10);
        $user->save();

        app(MailerService::class)->sendTemplate('otp', $user->email, [
            'name' => $user->name,
            'code' => $code,
            'minutes' => '10',
            'app_name' => config('app.name'),
        ]);
        $this->addMethod($user, 'email');
    }

    public function verifyEmailOtp(User $user, string $code): bool
    {
        if ($this->isLocked($user) || !$user->otp_code || !$user->otp_expires_at || $user->otp_expires_at->isPast()) {
            return false;
        }
        if (hash_equals((string) $user->otp_code, hash('sha256', trim($code)))) {
            $user->otp_code = null;
            $user->otp_expires_at = null;
            $user->save();
            $this->recordSuccess($user);
            return true;
        }
        $this->recordFailure($user);
        return false;
    }

    // ---------- PIN ----------
    public function setPin(User $user, string $pin): void
    {
        $user->pin_hash = Hash::make($pin);
        $user->save();
        $this->addMethod($user, 'pin');
        $this->recordSuccess($user);
    }

    public function hasPin(User $user): bool
    {
        return !empty($user->pin_hash);
    }

    public function verifyPin(User $user, string $pin): bool
    {
        if ($this->isLocked($user) || !$user->pin_hash) return false;
        if (Hash::check($pin, $user->pin_hash)) {
            $this->recordSuccess($user);
            return true;
        }
        $this->recordFailure($user);
        return false;
    }

    // ---------- TOTP (Google Authenticator) ----------
    public function google2fa(): Google2FA
    {
        return app(Google2FA::class);
    }

    public function generateTotpSecret(): string
    {
        // 32 base32 chars (160 bits): accepted by Duo, Google/Microsoft
        // Authenticator and every other RFC 4226/6238 app, with margin.
        return $this->google2fa()->generateSecretKey(32);
    }

    public function totpOtpAuthUrl(User $user, string $secret): string
    {
        $issuer = urlencode(config('app.name', 'FedEx Portal'));
        $label = urlencode($issuer . ':' . $user->email);
        return 'otpauth://totp/' . $label . '?secret=' . $secret . '&issuer=' . $issuer . '&algorithm=SHA1&digits=6&period=30';
    }

    public function verifyTotp(User $user, string $code, ?string $secret = null): bool
    {
        if ($this->isLocked($user)) return false;
        $secret = $secret ?: $user->two_factor_secret;
        if (!$secret) return false;
        $valid = $this->google2fa()->verifyKey($secret, trim($code), 1);
        if ($valid) {
            $this->recordSuccess($user);
            return true;
        }
        $this->recordFailure($user);
        return false;
    }

    public function enableTotp(User $user, string $secret): array
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        }
        $user->two_factor_secret = $secret;
        $user->two_factor_enabled_at = now();
        $user->two_factor_recovery_codes = $codes;
        $user->save();
        $this->addMethod($user, 'totp');
        return $codes;
    }

    public function useRecoveryCode(User $user, string $code): bool
    {
        if ($this->isLocked($user)) return false;
        $codes = $user->two_factor_recovery_codes;
        if (!is_array($codes)) return false;
        $needle = strtoupper(trim($code));
        foreach ($codes as $i => $c) {
            if (hash_equals(strtoupper((string) $c), $needle)) {
                unset($codes[$i]);
                $user->two_factor_recovery_codes = array_values($codes);
                $user->save();
                $this->recordSuccess($user);
                return true;
            }
        }
        $this->recordFailure($user);
        return false;
    }

    public function disableTotp(User $user): void
    {
        $user->two_factor_secret = null;
        $user->two_factor_enabled_at = null;
        $user->two_factor_recovery_codes = null;
        $user->save();
        $this->removeMethod($user, 'totp');
    }

    // ---------- Method bookkeeping ----------
    /** @return string[] */
    public function methods(User $user): array
    {
        return $user->mfaMethods();
    }

    public function addMethod(User $user, string $method): void
    {
        $methods = array_filter(array_map('trim', explode(',', (string) $user->mfa_methods)));
        if (!in_array($method, $methods, true)) $methods[] = $method;
        $user->mfa_methods = implode(',', $methods);
        $user->save();
    }

    public function removeMethod(User $user, string $method): void
    {
        $methods = array_filter(array_map('trim', explode(',', (string) $user->mfa_methods)));
        $methods = array_values(array_diff($methods, [$method]));
        $user->mfa_methods = $methods ? implode(',', $methods) : null;
        $user->save();
    }

    /** Mark a passkey as enrolled (called after successful registration). */
    public function markPasskeyEnrolled(User $user): void
    {
        $this->addMethod($user, 'passkey');
    }

    // ---------- Admin-managed per-user overrides ----------
    /** @param string|null $enforcement 'required'|'exempt'|null (null = follow global policy) */
    public function setEnforcement(User $user, ?string $enforcement, ?int $suspendHours = null): void
    {
        $user->mfa_enforcement = in_array($enforcement, ['required', 'exempt'], true) ? $enforcement : null;
        if ($suspendHours !== null) {
            $user->mfa_suspended_until = $suspendHours > 0 ? now()->addHours($suspendHours) : null;
        }
        $user->save();
    }

    public function suspendUser(User $user, int $hours): void
    {
        $user->mfa_suspended_until = now()->addHours(max(1, $hours));
        $user->save();
    }

    public function resumeUser(User $user): void
    {
        $user->mfa_suspended_until = null;
        $user->save();
    }

    // ---------- Step-up (sensitive actions) ----------
    public function stepUpFresh(): bool
    {
        $at = session('mfa_stepup_at');
        return $at && $at > now()->subMinutes(10)->timestamp;
    }

    public function markStepUp(): void
    {
        session(['mfa_stepup_at' => now()->timestamp]);
    }
}
