<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase F — staff portal foundation.
 *
 * Positions are the source of staff capability groups (position→permission map).
 * staff_details is the 1:1 payroll/profile record for a staff user. Bank and
 * check fields are stored in text columns and encrypted at rest via the model
 * casts — never plaintext and never rendered in full.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('positions')) {
            Schema::create('positions', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120)->unique();
                $table->string('slug', 120)->unique();
                $table->text('description')->nullable();
                $table->json('permissions')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('staff_details')) {
            Schema::create('staff_details', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
                $table->string('staff_id', 40)->nullable()->unique();
                $table->foreignId('position_id')->nullable()->constrained('positions')->nullOnDelete();
                $table->string('department', 120)->nullable();
                $table->date('hired_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->decimal('hourly_rate', 10, 2)->nullable();
                $table->string('pay_schedule', 20)->default('biweekly');
                $table->date('next_pay_date')->nullable();
                $table->string('payment_method', 20)->default('paycheck');
                $table->boolean('payment_verified')->default(false);
                // bank_name / last4 are display-safe. Full account + routing and
                // the check mailing address are encrypted via casts.
                $table->string('bank_name', 120)->nullable();
                $table->string('bank_account_last4', 4)->nullable();
                $table->text('bank_account_number')->nullable();
                $table->text('bank_routing_number')->nullable();
                $table->string('check_payable_to', 160)->nullable();
                $table->text('check_address')->nullable();
                $table->foreignId('assigned_officer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['is_active', 'position_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_details');
        Schema::dropIfExists('positions');
    }
};
