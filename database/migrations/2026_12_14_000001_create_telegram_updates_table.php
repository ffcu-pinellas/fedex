<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dedupe ledger for Telegram webhook deliveries.
 *
 * Telegram retries an update until it receives a 2xx response (or gives up after
 * ~24 hours). The unique `update_id` plus `processed_at` lets the webhook
 * acknowledge duplicates without executing the same command/approval twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_updates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('update_id')->unique();
            $table->string('update_type', 40)->nullable()->index();
            $table->string('chat_id', 40)->nullable()->index();
            $table->string('handler', 80)->nullable();
            $table->timestamp('processed_at')->nullable()->index();
            $table->timestamp('failed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_updates');
    }
};
