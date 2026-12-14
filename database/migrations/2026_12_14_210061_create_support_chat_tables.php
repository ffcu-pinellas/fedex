<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two-way customer support chat: persistent conversations + messages.
 *
 * A conversation is identified publicly by an unguessable uuid token (cookie /
 * session / localStorage for guests, user_id for signed-in customers). Admin
 * replies are stored as support_messages rows and delivered to the customer by
 * polling. Idempotent guards keep a retried migration safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('support_conversations')) {
            Schema::create('support_conversations', function (Blueprint $table) {
                $table->id();
                $table->uuid('token')->unique();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('guest_name', 255)->nullable();
                $table->string('guest_email', 255)->nullable();
                $table->string('tracking_number', 40)->nullable()->index();
                $table->string('subject', 255)->nullable();
                $table->string('status', 16)->default('open')->index(); // open | closed
                $table->timestamp('last_message_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('support_messages')) {
            Schema::create('support_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('support_conversations')->cascadeOnDelete();
                $table->string('sender_type', 16)->default('customer'); // customer | admin | system
                $table->unsignedBigInteger('sender_id')->nullable()->index();
                $table->text('body');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['conversation_id', 'id']);
                $table->index(['conversation_id', 'sender_type', 'read_at'], 'support_messages_unread_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_conversations');
    }
};
