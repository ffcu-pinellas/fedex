<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Photos on individual tracking events.
 *
 * Adds `photo_path` to tracking_events so staff can attach a photo to any
 * scan/update (facility photo, "left at front door" shot, a delivered-event
 * POD image, ...) from the admin shipment page or the Telegram bot. The
 * file lives on the private `local` disk under tracking-events/{shipment_id}/
 * and is served publicly through PublicController::trackEventPhoto, exactly
 * like the shipment-level POD endpoint. Idempotent: safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tracking_events') && ! Schema::hasColumn('tracking_events', 'photo_path')) {
            Schema::table('tracking_events', function (Blueprint $table) {
                $table->string('photo_path', 255)->nullable()->after('remark_internal');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tracking_events') && Schema::hasColumn('tracking_events', 'photo_path')) {
            Schema::table('tracking_events', function (Blueprint $table) {
                $table->dropColumn('photo_path');
            });
        }
    }
};
