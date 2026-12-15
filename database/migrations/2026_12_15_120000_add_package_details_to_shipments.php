<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('shipments', 'package_details')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->json('package_details')->nullable()->after('height_cm');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('shipments', 'package_details')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->dropColumn('package_details');
            });
        }
    }
};
