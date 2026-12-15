<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laragear\WebAuthn\Contracts\WebAuthnAuthenticatable;
use Laragear\WebAuthn\WebAuthnAuthentication;

#[Fillable(['name', 'email', 'password', 'phone', 'role', 'is_active', 'branch', 'supervisor_id', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_enabled_at', 'mfa_methods', 'mfa_enforcement', 'mfa_suspended_until', 'otp_code', 'otp_expires_at', 'pin_hash', 'mfa_failed_attempts', 'mfa_locked_until', 'last_login_at', 'preferred_locale', 'vacation_start', 'vacation_end', 'delivery_instructions', 'remote_sign_default', 'notification_prefs', 'deleted_at', 'position', 'department', 'hourly_rate'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'otp_code', 'pin_hash'])]
class User extends Authenticatable implements WebAuthnAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, WebAuthnAuthentication;

    public const ROLES = ['super_admin', 'admin', 'officer', 'user'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_enabled_at' => 'datetime',
            'otp_expires_at' => 'datetime',
            'mfa_locked_until' => 'datetime',
            'mfa_suspended_until' => 'datetime',
            'last_login_at' => 'datetime',
            'vacation_start' => 'date',
            'vacation_end' => 'date',
            'remote_sign_default' => 'boolean',
            'notification_prefs' => 'array',
            'deleted_at' => 'datetime',
        ];
    }

    public function isSuperAdmin(): bool { return $this->role === 'super_admin'; }
    public function isAdmin(): bool { return in_array($this->role, ['super_admin', 'admin'], true); }
    public function isOfficer(): bool { return $this->role === 'officer'; }
    public function isCustomer(): bool { return in_array($this->role, ['user', 'customer'], true); }
    public function isStaff(): bool { return $this->isAdmin() || $this->isOfficer(); }

    /** @return string[] enrolled MFA methods: email|pin|totp|passkey */
    public function mfaMethods(): array
    {
        $methods = array_filter(array_map('trim', explode(',', (string) $this->mfa_methods)));
        if ($this->webAuthnCredentials()->whereEnabled()->exists() && !in_array('passkey', $methods, true)) {
            $methods[] = 'passkey';
        }
        return array_values($methods);
    }

    public function hasMfaMethod(string $method): bool
    {
        return in_array($method, $this->mfaMethods(), true);
    }

    public function mfaEnrolled(): bool
    {
        return !empty($this->mfaMethods());
    }

    public function isMfaLocked(): bool
    {
        return $this->mfa_locked_until && $this->mfa_locked_until->isFuture();
    }

    /** Admin override: 'required' | 'exempt' | null (follow global policy). */
    public function mfaEnforcementOverride(): ?string
    {
        $value = $this->mfa_enforcement ?? null;
        return in_array($value, ['required', 'exempt'], true) ? $value : null;
    }

    /** Temporarily suspended by an admin (per-user) — challenge is skipped. */
    public function isMfaSuspended(): bool
    {
        return $this->mfa_suspended_until && $this->mfa_suspended_until->isFuture();
    }

    /** @return array<string,bool> notification preference defaults merged with stored prefs */
    public function notificationPrefs(): array
    {
        $defaults = [
            'in_app' => true, 'email' => true, 'telegram' => false, 'sms' => false,
            'shipment_created' => true, 'status_change' => true, 'out_for_delivery' => true,
            'delivered' => true, 'exception' => true, 'ticket_reply' => true, 'pod_uploaded' => true,
            'email_digest_frequency' => 'immediate',
        ];
        return array_merge($defaults, is_array($this->notification_prefs) ? $this->notification_prefs : []);
    }

    public function addresses()
    {
        return $this->hasMany(Address::class)->orderByDesc('is_default')->orderBy('label');
    }

    public function templates()
    {
        return $this->hasMany(ShipmentTemplate::class)->orderBy('name');
    }

    public function notifications()
    {
        return $this->hasMany(UserNotification::class)->latest();
    }

    public function documents()
    {
        return $this->hasMany(Document::class)->latest();
    }

    public function loginActivities()
    {
        return $this->hasMany(LoginActivity::class)->latest();
    }

    public function tickets()
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class, 'user_id');
    }

    public function assignedShipments()
    {
        return $this->hasMany(Shipment::class, 'officer_id');
    }

    public function supervisor()
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class);
    }

    public function dashboardPath(): string
    {
        return match ($this->role) {
            'super_admin', 'admin' => '/portal/admin/dashboard',
            'officer' => '/portal/officer/dashboard',
            default => '/portal/user/dashboard',
        };
    }
}
