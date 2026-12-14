<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Database-backed file storage for the "local" disk.
 *
 * Render containers have an ephemeral filesystem: anything written to
 * storage/app/local (POD photos/signatures, tracking-event photos,
 * claim evidence, staff chat files, documents) vanished on every
 * redeploy, which silently broke proof-of-delivery rendering. The
 * "local" disk is therefore backed by this table (see
 * App\Support\DatabaseFilesystemAdapter, registered in
 * AppServiceProvider), so uploads survive redeploys.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stored_files')) {
            Schema::create('stored_files', function (Blueprint $table) {
                $table->id();
                $table->string('path', 512)->unique();
                // Blueprint binary() maps to plain BLOB on MySQL/TiDB
                // (64 KB max) — upgraded to LONGBLOB below so photos up
                // to the 20 MB upload cap fit. SQLite blobs are unbounded.
                $table->binary('contents')->nullable();
                $table->string('mime_type')->nullable();
                $table->timestamps();
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE stored_files MODIFY contents LONGBLOB NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
    }
};
