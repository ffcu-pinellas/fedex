<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shipment / tracking invalidation (ship-ops).
 *
 * Adds `invalidated_at` + `invalidated_reason` to shipments so an admin (or the
 * Telegram control surface through ShipmentInvalidationService) can nullify a
 * tracking number and its shipment without deleting the row or its history.
 *
 * tracking_numbers already has invalid_reason / invalidated_by / invalidated_at
 * from 2026_12_11_000003_create_tracking_tables, so only the shipment columns
 * are added here. Idempotent: safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipments') && ! Schema::hasColumn('shipments', 'invalidated_at')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->timestamp('invalidated_at')->nullable()->index();
            });
        }

        if (Schema::hasTable('shipments') && ! Schema::hasColumn('shipments', 'invalidated_reason')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->string('invalidated_reason', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('shipments') && Schema::hasColumn('shipments', 'invalidated_reason')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->dropColumn('invalidated_reason');
            });
        }

        if (Schema::hasTable('shipments') && Schema::hasColumn('shipments', 'invalidated_at')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->dropIndex(['invalidated_at']);
                $table->dropColumn('invalidated_at');
            });
        }
    }
};
