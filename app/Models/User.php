<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'phone', 'role', 'is_active', 'branch', 'supervisor_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLES = ['super_admin', 'admin', 'officer', 'user'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isSuperAdmin(): bool { return $this->role === 'super_admin'; }
    public function isAdmin(): bool { return in_array($this->role, ['super_admin', 'admin'], true); }
    public function isOfficer(): bool { return $this->role === 'officer'; }
    public function isCustomer(): bool { return $this->role === 'user'; }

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
