<?php

namespace Database\Seeders;

use App\Models\StaffDetail;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the staff module reference data without touching existing rows:
 *  - positions + position→permission matrix (existing positions are preserved —
 *    insert-only by slug, so admin renames/permission edits are never clobbered)
 *  - staff.* permission catalogue rows
 *  - default role grants (admin + officer minimum)
 *  - a staff_details row for the seeded officer/admin so the portal is usable
 *
 * Safe to run repeatedly in any environment (insert-only / updateOrInsert).
 */
class StaffPortalSeeder extends Seeder
{
    /**
     * Canonical position catalogue.
     *
     * @var array<string, array{name:string, description:string, permissions:string[]}>
     */
    public const POSITIONS = [
        // Original Phase F set
        'courier' => ['name' => 'Courier', 'description' => 'Pickup and delivery driver.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'dispatcher' => ['name' => 'Dispatcher', 'description' => 'Assigns couriers, monitors the dispatch board and rosters.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.timesheets.view', 'staff.roster.manage', 'staff.payouts.request']],
        'support-agent' => ['name' => 'Support Agent', 'description' => 'Customer support, tickets and claims.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.timesheets.view', 'staff.payouts.request']],
        'branch-manager' => ['name' => 'Branch Manager', 'description' => 'Runs a branch, reviews tasks/timesheets and payouts.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.timesheets.view', 'staff.roster.manage', 'staff.payouts.request', 'staff.payouts.review']],
        'operations-admin' => ['name' => 'Operations Admin', 'description' => 'Full staff operations: roster, ledger and payout review.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.payouts.review', 'staff.ledger.manage', 'staff.timesheets.view', 'staff.roster.manage', 'staff.payouts.request']],
        // Extended catalogue (2026-12-14 addition)
        'data-entry-clerk' => ['name' => 'Data Entry Clerk', 'description' => 'Enters shipment and billing data.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'payroll-assistant' => ['name' => 'Payroll Assistant', 'description' => 'Supports payroll processing and records.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'customer-service-representative' => ['name' => 'Customer Service Representative', 'description' => 'Handles customer inquiries and support tickets.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.timesheets.view', 'staff.payouts.request']],
        'warehouse-associate' => ['name' => 'Warehouse Associate', 'description' => 'Handles warehouse receiving and staging.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'sortation-associate' => ['name' => 'Sortation Associate', 'description' => 'Sorts packages on the hub floor.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'delivery-driver' => ['name' => 'Delivery Driver', 'description' => 'Delivers packages on assigned routes.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'shift-supervisor' => ['name' => 'Shift Supervisor', 'description' => 'Supervises a shift, assigns and reviews work.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.timesheets.view', 'staff.payouts.request']],
        'billing-specialist' => ['name' => 'Billing Specialist', 'description' => 'Reconciles billing and payment records.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'hr-coordinator' => ['name' => 'HR Coordinator', 'description' => 'Coordinates roster and people administration.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.timesheets.view', 'staff.roster.manage', 'staff.payouts.request']],
        'it-support' => ['name' => 'IT Support', 'description' => 'Supports portal, account and device issues.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'security-officer' => ['name' => 'Security Officer', 'description' => 'Facility security and access control.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'maintenance-technician' => ['name' => 'Maintenance Technician', 'description' => 'Facility and equipment maintenance.', 'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
    ];

    /** @var array<string, array{0:string,1:string}> */
    public const CATALOGUE = [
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

    /** @var array<string, string[]> */
    public const ROLE_GRANTS = [
        'admin' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.payouts.request', 'staff.payouts.review', 'staff.ledger.manage', 'staff.timesheets.view', 'staff.roster.manage'],
        'officer' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request'],
    ];

    public function run(): void
    {
        $now = now();

        // Insert-only by slug: re-seeding must never duplicate or rename a
        // position an administrator has customised.
        foreach (self::POSITIONS as $slug => $position) {
            if (DB::table('positions')->where('slug', $slug)->exists()) {
                continue;
            }
            DB::table('positions')->insert([
                'name' => $position['name'],
                'slug' => $slug,
                'description' => $position['description'],
                'permissions' => json_encode($position['permissions']),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (self::CATALOGUE as $name => [$label, $group]) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['label' => $label, 'group_name' => $group, 'updated_at' => $now, 'created_at' => $now]
            );
        }

        foreach (self::ROLE_GRANTS as $role => $permissions) {
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role' => $role, 'permission' => $permission],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }

        // Give the seeded demo staff a profile row + position (guarded).
        $officer = User::where('email', env('SEED_OFFICER_EMAIL') ?: 'officer@fedex.local')->first();
        if ($officer) {
            $positionId = DB::table('positions')->where('slug', 'courier')->value('id');
            StaffDetail::firstOrCreate(
                ['user_id' => $officer->id],
                [
                    'staff_id' => 'FX-' . str_pad((string) $officer->id, 4, '0', STR_PAD_LEFT),
                    'position_id' => $positionId,
                    'department' => 'Operations',
                    'hired_at' => now()->subYear()->toDateString(),
                    'is_active' => true,
                    'hourly_rate' => '24.00',
                    'pay_schedule' => 'biweekly',
                    'next_pay_date' => now()->addWeek()->toDateString(),
                    'payment_method' => 'direct_deposit',
                ]
            );
        }

        $admin = User::where('email', env('SEED_ADMIN_EMAIL') ?: 'admin@fedex.local')->first();
        if ($admin) {
            $positionId = DB::table('positions')->where('slug', 'operations-admin')->value('id');
            StaffDetail::firstOrCreate(
                ['user_id' => $admin->id],
                [
                    'staff_id' => 'FX-' . str_pad((string) $admin->id, 4, '0', STR_PAD_LEFT),
                    'position_id' => $positionId,
                    'department' => 'Management',
                    'hired_at' => now()->subYears(3)->toDateString(),
                    'is_active' => true,
                    'hourly_rate' => '45.00',
                    'pay_schedule' => 'monthly',
                    'next_pay_date' => now()->addWeeks(2)->toDateString(),
                    'payment_method' => 'direct_deposit',
                ]
            );
        }
    }
}
