<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PermissionService
{
    /** Default catalogue: name => [label, group] */
    public const CATALOGUE = [
        // shipments
        'shipments.view' => ['View shipments', 'Shipments'],
        'shipments.create' => ['Create shipments', 'Shipments'],
        'shipments.edit' => ['Edit shipments', 'Shipments'],
        'shipments.delete' => ['Delete shipments', 'Shipments'],
        'shipments.status' => ['Change shipment status', 'Shipments'],
        'shipments.pod' => ['Upload proof of delivery', 'Shipments'],
        // tracking
        'tracking.generate' => ['Generate tracking numbers', 'Tracking'],
        'tracking.manage' => ['Manage tracking pool', 'Tracking'],
        // users
        'users.view' => ['View users', 'Users'],
        'users.create' => ['Create users', 'Users'],
        'users.edit' => ['Edit users', 'Users'],
        'users.delete' => ['Delete users', 'Users'],
        'users.impersonate' => ['Impersonate users', 'Users'],
        // admin
        'settings.manage' => ['Manage settings', 'Admin'],
        'permissions.manage' => ['Manage permissions', 'Admin'],
        'email.manage' => ['Manage email templates', 'Admin'],
        'jobs.manage' => ['Manage scheduled jobs & cron', 'Admin'],
        'backup.manage' => ['Run & download backups', 'Admin'],
        'analytics.view' => ['View analytics', 'Admin'],
        'audit.view' => ['View audit log', 'Admin'],
        'locations.manage' => ['Manage locations', 'Admin'],
        'services.manage' => ['Manage services', 'Admin'],
        'approvals.manage' => ['Review approvals', 'Admin'],
        // support & documents
        'tickets.manage' => ['Manage support tickets', 'Support'],
        'documents.review' => ['Review documents / KYC', 'Support'],
        'documents.request' => ['Request documents', 'Support'],
    ];

    /** Defaults granted to non-super roles when seeding (super_admin always passes). */
    public const DEFAULTS = [
        'admin' => ['shipments.view', 'shipments.create', 'shipments.edit', 'shipments.status', 'shipments.pod', 'tracking.generate', 'tracking.manage', 'users.view', 'users.create', 'users.edit', 'locations.manage', 'services.manage', 'approvals.manage', 'tickets.manage', 'documents.review', 'documents.request', 'analytics.view', 'audit.view'],
        'officer' => ['shipments.view', 'shipments.status', 'shipments.pod', 'tickets.manage', 'documents.review'],
        'user' => ['shipments.view', 'shipments.create'],
    ];

    public function seedCatalogue(): void
    {
        foreach (self::CATALOGUE as $name => [$label, $group]) {
            Permission::updateOrCreate(['name' => $name], ['label' => $label, 'group_name' => $group]);
        }
        foreach (self::DEFAULTS as $role => $perms) {
            foreach ($perms as $perm) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role' => $role, 'permission' => $perm],
                    ['created_at' => now(), 'updated_at' => now()]
                );
            }
        }
        $this->flush();
    }

    public function flush(): void
    {
        foreach (array_keys(self::DEFAULTS + ['super_admin' => []]) as $role) {
            Cache::forget('perms.' . $role);
        }
    }

    /** @return string[] */
    public function forRole(string $role): array
    {
        if ($role === 'super_admin') return array_keys(self::CATALOGUE);
        return Cache::remember('perms.' . $role, 120, function () use ($role) {
            return DB::table('role_permissions')->where('role', $role)->pluck('permission')->all();
        });
    }

    public function can(User $user, string $permission): bool
    {
        if ($user->isSuperAdmin()) return true;
        return in_array($permission, $this->forRole((string) $user->role), true);
    }

    public function grant(string $role, string $permission): void
    {
        DB::table('role_permissions')->updateOrInsert(
            ['role' => $role, 'permission' => $permission],
            ['created_at' => now(), 'updated_at' => now()]
        );
        Cache::forget('perms.' . $role);
    }

    public function revoke(string $role, string $permission): void
    {
        DB::table('role_permissions')->where('role', $role)->where('permission', $permission)->delete();
        Cache::forget('perms.' . $role);
    }

    public function matrix(string $role): array
    {
        $granted = $this->forRole($role);
        $out = [];
        foreach (self::CATALOGUE as $name => [$label, $group]) {
            $out[$group][$name] = ['label' => $label, 'granted' => in_array($name, $granted, true)];
        }
        return $out;
    }
}
