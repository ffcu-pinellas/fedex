<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C7: claim evidence (photos / invoices / receipts stored privately) and the
 * extra timeline fields the customer-facing claim tracker needs:
 * review start, payment sent date + reference, appeal received / resolved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('claim_attachments')) {
            Schema::create('claim_attachments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('path');
                $table->string('original_name');
                $table->string('mime', 120)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->string('kind', 20)->default('photo'); // photo|invoice|receipt
                $table->timestamps();
                $table->index(['claim_id', 'kind']);
            });
        }

        $columns = [
            'paid_at' => fn (Blueprint $t) => $t->timestamp('paid_at')->nullable(),
            'payment_reference' => fn (Blueprint $t) => $t->string('payment_reference', 120)->nullable(),
            'review_started_at' => fn (Blueprint $t) => $t->timestamp('review_started_at')->nullable(),
            'appealed_at' => fn (Blueprint $t) => $t->timestamp('appealed_at')->nullable(),
            'appealed_from_status' => fn (Blueprint $t) => $t->string('appealed_from_status', 20)->nullable(),
            'appeal_resolved_at' => fn (Blueprint $t) => $t->timestamp('appeal_resolved_at')->nullable(),
        ];
        foreach ($columns as $column => $definition) {
            if (! Schema::hasColumn('claims', $column)) {
                Schema::table('claims', function (Blueprint $table) use ($definition) {
                    $definition($table);
                });
            }
        }

        // Customer-facing copy the admin can edit from the claims page. Only seed
        // when missing so re-running never overwrites an admin's own wording.
        $now = now();
        $defaults = [
            ['claims_response_hours', '48', 'integer', 'claims', 'Hours we promise to reply to claim questions'],
            ['claims_payment_note', 'If your claim is approved, we send your payment by check or bank transfer within 5 to 7 business days. We will email you when it is sent.', 'string', 'claims', 'How and when claim payments arrive'],
            ['claims_status_message', 'We review every claim carefully. If we need more information, we will message you here. You can also reply on this page at any time.', 'string', 'claims', 'Plain status note shown on the claim page'],
            ['support_response_hours', '24', 'integer', 'support', 'Hours we promise to reply to support tickets'],
        ];
        foreach ($defaults as [$key, $value, $type, $section]) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => $value,
                    'type' => $type,
                    'section' => $section,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_attachments');

        foreach (['paid_at', 'payment_reference', 'review_started_at', 'appealed_at', 'appealed_from_status', 'appeal_resolved_at'] as $column) {
            if (Schema::hasColumn('claims', $column)) {
                Schema::table('claims', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }

        DB::table('settings')->whereIn('key', ['claims_response_hours', 'claims_payment_note', 'claims_status_message'])->delete();
    }
};
