<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent approval execution needs an explicit "executed once" marker plus a
 * rejection audit trail. Execution itself is guarded by
 * DB::transaction() + lockForUpdate() + status re-check (see TelegramApprovalService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pending_actions', function (Blueprint $table) {
            if (!Schema::hasColumn('pending_actions', 'executed_at')) {
                $table->timestamp('executed_at')->nullable()->after('executed_by')->index();
            }
            if (!Schema::hasColumn('pending_actions', 'rejected_by')) {
                $table->string('rejected_by', 100)->nullable()->after('executed_at');
            }
            if (!Schema::hasColumn('pending_actions', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('rejected_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pending_actions', function (Blueprint $table) {
            foreach (['executed_at', 'rejected_by', 'rejection_reason'] as $column) {
                if (Schema::hasColumn('pending_actions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
