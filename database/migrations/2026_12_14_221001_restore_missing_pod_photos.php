<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Restores proof-of-delivery / tracking-event photos whose files were
 * lost when Render redeploys wiped the container filesystem (before
 * the local disk became database-backed). Any shipment POD photo or
 * tracking-event photo path recorded in the database but missing
 * from stored_files is re-created from the committed demo asset.
 * Idempotent: only missing paths are inserted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stored_files')) {
            return;
        }

        $asset = database_path('seed-assets/demo-pod-photo.jpg');
        if (! is_file($asset)) {
            return;
        }
        $bytes = file_get_contents($asset);
        if ($bytes === false || $bytes === '') {
            return;
        }

        $paths = [];
        if (Schema::hasColumn('shipments', 'pod_photo_path')) {
            $paths = array_merge($paths, DB::table('shipments')
                ->whereNotNull('pod_photo_path')
                ->where('pod_photo_path', '!=', '')
                ->pluck('pod_photo_path')
                ->all());
        }
        if (Schema::hasColumn('tracking_events', 'photo_path')) {
            $paths = array_merge($paths, DB::table('tracking_events')
                ->whereNotNull('photo_path')
                ->where('photo_path', '!=', '')
                ->pluck('photo_path')
                ->all());
        }

        foreach (array_unique($paths) as $path) {
            $exists = DB::table('stored_files')->where('path', $path)->exists();
            if (! $exists) {
                DB::table('stored_files')->insert([
                    'path' => $path,
                    'contents' => $bytes,
                    'mime_type' => 'image/jpeg',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Data restoration only; the create_stored_files migration owns rollback.
    }
};
