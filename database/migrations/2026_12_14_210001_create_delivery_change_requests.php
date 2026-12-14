<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('delivery_change_requests')) {
            return;
        }

        Schema::create('delivery_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // reschedule | hold_location | hold_until | neighbour | safe_place | release_signature
            $table->string('type', 30)->index();
            $table->date('requested_for')->nullable();
            $table->unsignedBigInteger('location_id')->nullable()->index();
            $table->string('neighbour_name')->nullable();
            $table->string('neighbour_address')->nullable();
            $table->text('safe_place')->nullable();
            $table->text('note')->nullable();
            $table->decimal('fee', 10, 2)->default(0);
            $table->string('status', 20)->default('pending')->index(); // pending|approved|declined|cancelled
            $table->text('admin_note')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['shipment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_change_requests');
    }
};
