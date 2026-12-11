<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracking_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('format', 10)->index();
            $table->string('service_code', 30)->nullable();
            $table->string('status', 20)->default('available')->index();
            $table->unsignedBigInteger('shipment_id')->nullable()->unique();
            $table->unsignedBigInteger('generated_by')->nullable();
            $table->string('invalid_reason', 50)->nullable();
            $table->unsignedBigInteger('invalidated_by')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_number', 40)->unique();
            $table->unsignedBigInteger('tracking_number_id')->nullable();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('officer_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('status', 30)->default('label_created')->index();
            $table->string('sender_name');
            $table->string('sender_address')->nullable();
            $table->string('sender_city')->nullable();
            $table->string('sender_state', 50)->nullable();
            $table->string('sender_postal', 20)->nullable();
            $table->string('sender_country', 2)->default('US');
            $table->string('sender_phone', 30)->nullable();
            $table->string('sender_email')->nullable();
            $table->string('recipient_name');
            $table->string('recipient_address')->nullable();
            $table->string('recipient_city')->nullable();
            $table->string('recipient_state', 50)->nullable();
            $table->string('recipient_postal', 20)->nullable();
            $table->string('recipient_country', 2)->default('US');
            $table->string('recipient_phone', 30)->nullable();
            $table->string('recipient_email')->nullable();
            $table->decimal('weight_kg', 8, 2)->default(0);
            $table->decimal('length_cm', 8, 2)->nullable();
            $table->decimal('width_cm', 8, 2)->nullable();
            $table->decimal('height_cm', 8, 2)->nullable();
            $table->unsignedInteger('packages')->default(1);
            $table->decimal('declared_value', 12, 2)->nullable();
            $table->decimal('cod_amount', 12, 2)->nullable();
            $table->decimal('rate_amount', 12, 2)->nullable();
            $table->timestamp('estimated_delivery_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tracking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->string('tracking_number', 40)->index();
            $table->string('type', 30)->index();
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('city')->nullable();
            $table->string('state', 50)->nullable();
            $table->string('country', 2)->nullable();
            $table->string('facility_code', 20)->nullable();
            $table->text('remark_visible')->nullable();
            $table->text('remark_internal')->nullable();
            $table->timestamp('event_at')->index();
            $table->unsignedBigInteger('scanned_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_events');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('tracking_numbers');
    }
};
