<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saved cards for the customer portal / shipping wizard.
 *
 * The full PAN is stored ONLY as `pan_encrypted` (Laravel Crypt, APP_KEY) and
 * is hidden from serialization. Lists/emails/audit rows only ever see brand,
 * last4 and expiry. CVC is never stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('saved_cards')) {
            Schema::create('saved_cards', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('brand', 20)->default('other'); // visa, mastercard, amex, discover, other
                $table->string('last4', 4);
                $table->string('exp_month', 2);
                $table->string('exp_year', 4);
                $table->string('holder_name');
                $table->string('billing_zip', 20)->nullable();
                $table->text('pan_encrypted');
                $table->boolean('is_default')->default(false);
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'is_default']);
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_cards');
    }
};
