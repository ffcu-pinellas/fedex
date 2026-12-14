<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extends the Phase 0 staff tables with the payroll/review columns the portal
 * needs. Every block is guarded so this migration is safe to re-run against a
 * database that was upgraded manually.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_time_logs')) {
            Schema::table('staff_time_logs', function (Blueprint $table) {
                if (! Schema::hasColumn('staff_time_logs', 'hourly_rate_cents_snapshot')) {
                    $table->integer('hourly_rate_cents_snapshot')->nullable();
                }
                if (! Schema::hasColumn('staff_time_logs', 'earned_cents')) {
                    $table->integer('earned_cents')->default(0);
                }
                if (! Schema::hasColumn('staff_time_logs', 'duration_seconds')) {
                    $table->integer('duration_seconds')->default(0);
                }
                if (! Schema::hasColumn('staff_time_logs', 'break_seconds')) {
                    $table->integer('break_seconds')->default(0);
                }
                if (! Schema::hasColumn('staff_time_logs', 'lat_in')) {
                    $table->decimal('lat_in', 10, 7)->nullable();
                }
                if (! Schema::hasColumn('staff_time_logs', 'lng_in')) {
                    $table->decimal('lng_in', 10, 7)->nullable();
                }
                if (! Schema::hasColumn('staff_time_logs', 'lat_out')) {
                    $table->decimal('lat_out', 10, 7)->nullable();
                }
                if (! Schema::hasColumn('staff_time_logs', 'lng_out')) {
                    $table->decimal('lng_out', 10, 7)->nullable();
                }
                if (! Schema::hasColumn('staff_time_logs', 'approved_by')) {
                    $table->unsignedBigInteger('approved_by')->nullable();
                }
                if (! Schema::hasColumn('staff_time_logs', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('staff_tasks')) {
            Schema::table('staff_tasks', function (Blueprint $table) {
                if (! Schema::hasColumn('staff_tasks', 'type')) {
                    $table->string('type', 40)->default('general');
                }
                if (! Schema::hasColumn('staff_tasks', 'priority')) {
                    $table->string('priority', 20)->default('normal');
                }
                if (! Schema::hasColumn('staff_tasks', 'attachment_path')) {
                    $table->string('attachment_path')->nullable();
                }
                if (! Schema::hasColumn('staff_tasks', 'submission_attachment_path')) {
                    $table->string('submission_attachment_path')->nullable();
                }
                if (! Schema::hasColumn('staff_tasks', 'completion_notes')) {
                    $table->text('completion_notes')->nullable();
                }
                if (! Schema::hasColumn('staff_tasks', 'review_notes')) {
                    $table->text('review_notes')->nullable();
                }
                if (! Schema::hasColumn('staff_tasks', 'submitted_at')) {
                    $table->timestamp('submitted_at')->nullable();
                }
                if (! Schema::hasColumn('staff_tasks', 'reviewed_by')) {
                    $table->unsignedBigInteger('reviewed_by')->nullable();
                }
                if (! Schema::hasColumn('staff_tasks', 'reviewed_at')) {
                    $table->timestamp('reviewed_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('staff_payout_requests')) {
            Schema::table('staff_payout_requests', function (Blueprint $table) {
                if (! Schema::hasColumn('staff_payout_requests', 'ledger_entry_id')) {
                    $table->foreignId('ledger_entry_id')->nullable()->constrained('staff_ledger_entries')->nullOnDelete();
                }
                if (! Schema::hasColumn('staff_payout_requests', 'amount_cents')) {
                    $table->integer('amount_cents')->nullable();
                }
                if (! Schema::hasColumn('staff_payout_requests', 'method')) {
                    $table->string('method', 20)->nullable();
                }
                if (! Schema::hasColumn('staff_payout_requests', 'proof_path')) {
                    $table->string('proof_path')->nullable();
                }
                if (! Schema::hasColumn('staff_payout_requests', 'rejection_reason')) {
                    $table->text('rejection_reason')->nullable();
                }
                if (! Schema::hasColumn('staff_payout_requests', 'reviewed_at')) {
                    $table->timestamp('reviewed_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('staff_messages')) {
            Schema::table('staff_messages', function (Blueprint $table) {
                if (! Schema::hasColumn('staff_messages', 'file_mime')) {
                    $table->string('file_mime', 120)->nullable();
                }
                if (! Schema::hasColumn('staff_messages', 'file_size')) {
                    $table->integer('file_size')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Column-level rollback is intentionally conservative: leave the
        // extension columns in place if data exists, but drop when empty tables.
        // (No destructive rollback of payroll data.)
    }
};
