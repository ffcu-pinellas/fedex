<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the staff capability catalogue and the default position → permission
 * matrix. Idempotent: existing positions are never overwritten (admins can tune
 * them in Admin → Staff → Positions), and permission/role rows are upserted.
 */
return new class extends Migration
{
    /** @var array<string, string[]> position slug => permissions */
    public const POSITIONS = [
        'courier' => ['staff.clock', 'staff.chat', 'staff.tasks'],
        'dispatcher' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.timesheets.view', 'staff.roster.manage'],
        'support-agent' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.timesheets.view'],
        'branch-manager' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.timesheets.view', 'staff.roster.manage'],
        'operations-admin' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.payouts.review', 'staff.ledger.manage', 'staff.timesheets.view', 'staff.roster.manage'],
    ];

    /** @var array<string, array{0:string,1:string}> name => [label, group] */
    public const PERMISSIONS = [
        'staff.clock' => ['Clock in and out', 'Staff'],
        'staff.chat' => ['Use team messages', 'Staff'],
        'staff.tasks' => ['View and update own tasks', 'Staff'],
        'staff.tasks.assign' => ['Assign tasks to other staff', 'Staff'],
        'staff.tasks.review' => ['Review task submissions', 'Staff'],
        'staff.payouts.request' => ['Request payouts', 'Staff'],
        'staff.payouts.review' => ['Review staff payouts', 'Staff'],
        'staff.ledger.manage' => ['Manage the staff ledger', 'Staff'],
        'staff.timesheets.view' => ['View staff timesheets', 'Staff'],
        'staff.roster.manage' => ['Manage the staff roster', 'Staff'],
    ];

    /** @var array<string, string[]> role => staff permissions granted by default */
    public const ROLE_GRANTS = [
        'admin' => [
            'staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review',
            'staff.payouts.request', 'staff.payouts.review', 'staff.ledger.manage',
            'staff.timesheets.view', 'staff.roster.manage',
        ],
        'officer' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request'],
    ];

    public function up(): void
    {
        $now = now();

        $descriptions = [
            'courier' => 'Pickup and delivery driver.',
            'dispatcher' => 'Assigns couriers, monitors the dispatch board and rosters.',
            'support-agent' => 'Customer support, tickets and claims.',
            'branch-manager' => 'Runs a branch, reviews tasks and timesheets.',
            'operations-admin' => 'Full staff operations: roster, ledger and payout review.',
        ];
        $names = [
            'courier' => 'Courier',
            'dispatcher' => 'Dispatcher',
            'support-agent' => 'Support Agent',
            'branch-manager' => 'Branch Manager',
            'operations-admin' => 'Operations Admin',
        ];

        foreach (self::POSITIONS as $slug => $perms) {
            $exists = DB::table('positions')->where('slug', $slug)->exists();
            if ($exists) {
                continue;
            }
            DB::table('positions')->insert([
                'name' => $names[$slug],
                'slug' => $slug,
                'description' => $descriptions[$slug],
                'permissions' => json_encode($perms),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (self::PERMISSIONS as $name => [$label, $group]) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['label' => $label, 'group_name' => $group, 'updated_at' => $now, 'created_at' => $now]
            );
        }

        foreach (self::ROLE_GRANTS as $role => $perms) {
            foreach ($perms as $perm) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role' => $role, 'permission' => $perm],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'like', 'staff.%')->delete();
        DB::table('permissions')->where('name', 'like', 'staff.%')->delete();
        DB::table('positions')->whereIn('slug', array_keys(self::POSITIONS))->delete();
    }
};
