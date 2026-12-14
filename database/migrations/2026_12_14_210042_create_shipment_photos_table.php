<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C11 — optional package photos (up to 3 per shipment, guest or account).
 *
 * Files live on the private `local` disk under shipment-photos/{shipment_id}/;
 * only metadata is kept here. `shipments.package_photo_path` still receives the
 * first photo for backwards compatibility with the legacy single-photo flow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_photos');
    }
};
