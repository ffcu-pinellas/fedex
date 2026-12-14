<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C12: support-ticket attachments (private storage) plus the response
 * tracking fields the customer and admin timelines are built from.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ticket_attachments')) {
            Schema::create('ticket_attachments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
                $table->foreignId('ticket_message_id')->nullable()->constrained('ticket_messages')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('path');
                $table->string('original_name');
                $table->string('mime', 120)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->timestamps();
                $table->index(['ticket_id', 'ticket_message_id']);
            });
        }

        $columns = [
            'tracking_number' => fn (Blueprint $t) => $t->string('tracking_number', 40)->nullable(),
            'claim_reference' => fn (Blueprint $t) => $t->string('claim_reference', 20)->nullable(),
            'first_response_at' => fn (Blueprint $t) => $t->timestamp('first_response_at')->nullable(),
            'resolved_at' => fn (Blueprint $t) => $t->timestamp('resolved_at')->nullable(),
        ];
        foreach ($columns as $column => $definition) {
            if (! Schema::hasColumn('support_tickets', $column)) {
                Schema::table('support_tickets', function (Blueprint $table) use ($definition) {
                    $definition($table);
                });
            }
        }

        // Defensive: the claims migration seeds this too, but keep the ticket
        // promise configurable even if only this migration is applied.
        if (! DB::table('settings')->where('key', 'support_response_hours')->exists()) {
            $now = now();
            DB::table('settings')->insert([
                'key' => 'support_response_hours',
                'value' => '24',
                'type' => 'integer',
                'section' => 'support',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_attachments');

        foreach (['tracking_number', 'claim_reference', 'first_response_at', 'resolved_at'] as $column) {
            if (Schema::hasColumn('support_tickets', $column)) {
                Schema::table('support_tickets', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
