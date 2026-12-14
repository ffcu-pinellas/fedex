<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Expands the staff position catalogue and reconciles the default capability
 * matrix. Safe to run on a database that already ran
 * 2026_12_14_100004_seed_staff_positions_and_permissions:
 *
 *  - 12 additional positions are inserted only when their slug is missing
 *    (never duplicated, never renamed).
 *  - The five original positions only have their permissions upgraded when the
 *    stored permissions still exactly match the original migration defaults
 *    (admin-edited matrices are left untouched).
 */
return new class extends Migration
{
    /** @var array<string, array{0:string,1:string,2:string[]}> slug => [name, description, permissions] */
    private const EXTRA_POSITIONS = [
        'data-entry-clerk' => ['Data Entry Clerk', 'Enters shipment and billing data.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'payroll-assistant' => ['Payroll Assistant', 'Supports payroll processing and records.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'customer-service-representative' => ['Customer Service Representative', 'Handles customer inquiries and support tickets.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.timesheets.view', 'staff.payouts.request']],
        'warehouse-associate' => ['Warehouse Associate', 'Handles warehouse receiving and staging.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'sortation-associate' => ['Sortation Associate', 'Sorts packages on the hub floor.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'delivery-driver' => ['Delivery Driver', 'Delivers packages on assigned routes.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'shift-supervisor' => ['Shift Supervisor', 'Supervises a shift, assigns and reviews work.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.timesheets.view', 'staff.payouts.request']],
        'billing-specialist' => ['Billing Specialist', 'Reconciles billing and payment records.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'hr-coordinator' => ['HR Coordinator', 'Coordinates roster and people administration.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.timesheets.view', 'staff.roster.manage', 'staff.payouts.request']],
        'it-support' => ['IT Support', 'Supports portal, account and device issues.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'security-officer' => ['Security Officer', 'Facility security and access control.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
        'maintenance-technician' => ['Maintenance Technician', 'Facility and equipment maintenance.', ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request']],
    ];

    /** Defaults written by the original catalogue migration (before payouts.request was added). */
    private const LEGACY_DEFAULTS = [
        'courier' => ['staff.clock', 'staff.chat', 'staff.tasks'],
        'dispatcher' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.timesheets.view', 'staff.roster.manage'],
        'support-agent' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.timesheets.view'],
        'branch-manager' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.timesheets.view', 'staff.roster.manage'],
        'operations-admin' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.payouts.review', 'staff.ledger.manage', 'staff.timesheets.view', 'staff.roster.manage'],
    ];

    /** Sensible defaults for the five original positions. */
    private const NEW_DEFAULTS = [
        'courier' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request'],
        'dispatcher' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.timesheets.view', 'staff.roster.manage', 'staff.payouts.request'],
        'support-agent' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.timesheets.view', 'staff.payouts.request'],
        'branch-manager' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.timesheets.view', 'staff.roster.manage', 'staff.payouts.request', 'staff.payouts.review'],
        'operations-admin' => ['staff.clock', 'staff.chat', 'staff.tasks', 'staff.tasks.assign', 'staff.tasks.review', 'staff.payouts.review', 'staff.ledger.manage', 'staff.timesheets.view', 'staff.roster.manage', 'staff.payouts.request'],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::EXTRA_POSITIONS as $slug => [$name, $description, $permissions]) {
            if (DB::table('positions')->where('slug', $slug)->exists()) {
                continue;
            }
            DB::table('positions')->insert([
                'name' => $name,
                'slug' => $slug,
                'description' => $description,
                'permissions' => json_encode($permissions),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (self::LEGACY_DEFAULTS as $slug => $legacy) {
            $row = DB::table('positions')->where('slug', $slug)->first();
            if (! $row) {
                continue;
            }
            $current = is_array($row->permissions) ? $row->permissions : json_decode((string) $row->permissions, true);
            if (! is_array($current)) {
                continue;
            }
            $normalise = fn (array $values) => array_values(array_unique($values));
            $current = $normalise($current);
            sort($current);
            $legacy = $normalise($legacy);
            sort($legacy);
            if ($current !== $legacy) {
                continue; // admin-edited matrix — never overwrite
            }
            DB::table('positions')->where('id', $row->id)->update([
                'permissions' => json_encode(self::NEW_DEFAULTS[$slug]),
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('positions')->whereIn('slug', array_keys(self::EXTRA_POSITIONS))->delete();
    }
};
