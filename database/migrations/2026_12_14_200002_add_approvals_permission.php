<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Adds the `approvals.manage` permission used by the admin Approvals inbox
 * (recommendation 1.7) and grants it to the admin role. Idempotent: safe to
 * run on databases where FeaturesSeeder has already seeded the catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('permissions')->updateOrInsert(
            ['name' => 'approvals.manage'],
            ['label' => 'Review approvals', 'group_name' => 'Admin', 'created_at' => $now, 'updated_at' => $now]
        );
        DB::table('role_permissions')->updateOrInsert(
            ['role' => 'admin', 'permission' => 'approvals.manage'],
            ['created_at' => $now, 'updated_at' => $now]
        );
        Cache::forget('perms.admin');
        Cache::forget('perms.super_admin');
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'approvals.manage')->delete();
        DB::table('permissions')->where('name', 'approvals.manage')->delete();
        Cache::forget('perms.admin');
        Cache::forget('perms.super_admin');
    }
};
