<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ledger entries are the single source of truth for staff money movements.
 * All amounts are integer cents (no float math anywhere).
 *
 * Types: debt | reimbursement | bonus | payout | payout_hold | adjustment
 * Statuses: pending | approved | paid | partially_paid | rejected
 * A payout request creates a `payout_hold` (pending) that subtracts from the
 * available balance; rejection marks it `rejected` (releases the hold).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_ledger_entries')) {
            Schema::create('staff_ledger_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('type', 30);
                $table->integer('amount_cents')->default(0);
                $table->integer('paid_cents')->default(0);
                $table->string('status', 20)->default('pending');
                $table->text('description')->nullable();
                $table->string('attachment_path')->nullable();
                $table->date('entry_date')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'status', 'type'], 'staff_ledger_user_status_type');
            });
        }

        if (! Schema::hasTable('staff_login_logs')) {
            Schema::create('staff_login_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamp('logged_in_at')->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('location')->nullable();
                $table->string('user_agent', 512)->nullable();
                $table->timestamps();
                $table->index(['user_id', 'logged_in_at'], 'staff_login_user_time');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_login_logs');
        Schema::dropIfExists('staff_ledger_entries');
    }
};
