<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C11 — interrupted shipping form drafts.
 *
 * Signed-in customers persist one draft per account (user_id unique), so a
 * form started on a phone can be finished on a laptop. Guests are stored in
 * the session (guest_token stays available for future device hand-off) and
 * never create rows here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_token', 64)->nullable();
            $table->json('data')->nullable();
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->timestamps();

            $table->unique('user_id');
            $table->unique('guest_token');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_drafts');
    }
};
