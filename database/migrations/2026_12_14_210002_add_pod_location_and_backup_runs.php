<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---- POD admin editing: "Left with / location" + human-readable "Signed by" ----
        if (! Schema::hasColumn('shipments', 'pod_location')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->string('pod_location', 255)->nullable()->after('pod_signature_path');
            });
        }

        // pod_by used to be a bigint staff-user id. POD capture now stores the
        // signer's name ("Signed by") so the public tracking page can show it.
        // The relation Shipment::podBy() still resolves legacy numeric ids.
        if (Schema::hasColumn('shipments', 'pod_by')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->string('pod_by', 255)->nullable()->change();
            });
        }

        // ---- Backup confidence: one row per archive produced ----
        if (! Schema::hasTable('backup_runs')) {
            Schema::create('backup_runs', function (Blueprint $table) {
                $table->id();
                $table->string('filename')->index();
                $table->unsignedBigInteger('size')->default(0);
                $table->boolean('encrypted')->default(true);
                $table->unsignedInteger('customers_count')->default(0);
                $table->unsignedInteger('shipments_count')->default(0);
                $table->unsignedInteger('tables_count')->default(0);
                $table->string('source', 20)->default('manual'); // manual|scheduled|legacy
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_runs');

        if (Schema::hasColumn('shipments', 'pod_location')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->dropColumn('pod_location');
            });
        }
        // pod_by is intentionally left as a string: reverting would lose signer names.
    }
};
