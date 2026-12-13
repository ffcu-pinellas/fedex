<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'position')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('position')->nullable()->after('branch');
                $table->string('department')->nullable()->after('position');
                $table->decimal('hourly_rate', 10, 2)->nullable()->after('department');
            });
        }
        if (!Schema::hasColumn('shipments', 'package_photo_path')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->string('package_photo_path')->nullable();
                $table->string('contents_detail')->nullable();
            });
        }

        if (!Schema::hasTable('claims')) {
            Schema::create('claims', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
                $table->string('tracking_number')->nullable();
                $table->string('type')->default('other'); // delay, damage, loss, missing, other
                $table->string('subject');
                $table->text('description');
                $table->decimal('amount', 12, 2)->nullable();
                $table->string('status')->default('open'); // open, in_review, approved, rejected, paid, closed
                $table->text('admin_notes')->nullable();
                $table->text('resolution')->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'created_at']);
            });
        }
        if (!Schema::hasTable('claim_messages')) {
            Schema::create('claim_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('sender_id')->nullable();
                $table->string('sender_role')->nullable();
                $table->text('body');
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('payment_captures')) {
            Schema::create('payment_captures', function (Blueprint $table) {
                $table->id();
                $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('guest_email')->nullable();
                $table->decimal('amount', 12, 2);
                $table->string('currency', 3)->default('USD');
                $table->string('brand')->nullable();
                $table->string('last4', 4)->nullable();
                $table->string('exp_month', 2)->nullable();
                $table->string('exp_year', 4)->nullable();
                $table->string('cardholder_name')->nullable();
                $table->text('encrypted_number')->nullable();
                $table->string('billing_zip')->nullable();
                $table->string('status')->default('pending_manual'); // pending_manual, charged, failed, rejected
                $table->unsignedBigInteger('processed_by')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamps();
                $table->index(['status', 'created_at']);
            });
        }
        if (!Schema::hasTable('staff_time_logs')) {
            Schema::create('staff_time_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamp('clock_in');
                $table->timestamp('clock_out')->nullable();
                $table->timestamp('break_start')->nullable();
                $table->timestamp('break_end')->nullable();
                $table->integer('break_minutes')->default(0);
                $table->string('status')->default('clocked_in'); // clocked_in, on_break, clocked_out
                $table->text('notes')->nullable();
                $table->string('ip_in', 45)->nullable();
                $table->string('ip_out', 45)->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('staff_messages')) {
            Schema::create('staff_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('body')->nullable();
                $table->string('file_path')->nullable();
                $table->string('file_name')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['recipient_id', 'created_at']);
            });
        }
        if (!Schema::hasTable('staff_tasks')) {
            Schema::create('staff_tasks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('status')->default('open'); // open, in_progress, done
                $table->timestamp('due_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('staff_payout_requests')) {
            Schema::create('staff_payout_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->decimal('amount', 12, 2);
                $table->date('period_start')->nullable();
                $table->date('period_end')->nullable();
                $table->string('status')->default('pending'); // pending, approved, rejected, paid
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('ip_geolocations')) {
            Schema::create('ip_geolocations', function (Blueprint $table) {
                $table->string('ip', 45)->primary();
                $table->string('location')->nullable();
                $table->timestamps();
            });
        }

        foreach ([
            ['telegram_activity_notifications', '1', 'bool', 'features', 'Telegram alert for every portal activity (with IP + location)'],
            ['card_capture_enabled', '1', 'bool', 'features', 'Show card capture checkout on create-shipment'],
            ['pdf_labels_enabled', '1', 'bool', 'features', 'Allow downloadable PDF shipping labels and receipts'],
            ['claims_enabled', '1', 'bool', 'features', 'Enable customer claims in the user portal'],
        ] as [$k, $v, $t, $g, $d]) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'type' => $t, 'section' => $g, 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_geolocations');
        Schema::dropIfExists('staff_payout_requests');
        Schema::dropIfExists('staff_tasks');
        Schema::dropIfExists('staff_messages');
        Schema::dropIfExists('staff_time_logs');
        Schema::dropIfExists('payment_captures');
        Schema::dropIfExists('claim_messages');
        Schema::dropIfExists('claims');
    }
};
