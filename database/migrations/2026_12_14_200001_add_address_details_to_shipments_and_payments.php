<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keep the full, structured version of the addresses and cardholder billing
 * details while the payment flow is still in "full PAN + full address" mode.
 * A later switch to last-4-only will simply stop populating the card columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipments')) {
            Schema::table('shipments', function (Blueprint $table) {
                if (! Schema::hasColumn('shipments', 'sender_company')) {
                    $table->string('sender_company')->nullable()->after('sender_name');
                }
                if (! Schema::hasColumn('shipments', 'sender_address2')) {
                    $table->string('sender_address2')->nullable()->after('sender_address');
                }
                if (! Schema::hasColumn('shipments', 'sender_address3')) {
                    $table->string('sender_address3')->nullable()->after('sender_address2');
                }
                if (! Schema::hasColumn('shipments', 'sender_tax_id')) {
                    $table->string('sender_tax_id', 60)->nullable()->after('sender_company');
                }
                if (! Schema::hasColumn('shipments', 'sender_phone_ext')) {
                    $table->string('sender_phone_ext', 12)->nullable()->after('sender_phone');
                }
                if (! Schema::hasColumn('shipments', 'sender_residential')) {
                    $table->boolean('sender_residential')->default(false)->after('sender_country');
                }
                if (! Schema::hasColumn('shipments', 'recipient_company')) {
                    $table->string('recipient_company')->nullable()->after('recipient_name');
                }
                if (! Schema::hasColumn('shipments', 'recipient_address2')) {
                    $table->string('recipient_address2')->nullable()->after('recipient_address');
                }
                if (! Schema::hasColumn('shipments', 'recipient_address3')) {
                    $table->string('recipient_address3')->nullable()->after('recipient_address2');
                }
                if (! Schema::hasColumn('shipments', 'recipient_tax_id')) {
                    $table->string('recipient_tax_id', 60)->nullable()->after('recipient_company');
                }
                if (! Schema::hasColumn('shipments', 'recipient_phone_ext')) {
                    $table->string('recipient_phone_ext', 12)->nullable()->after('recipient_phone');
                }
                if (! Schema::hasColumn('shipments', 'recipient_residential')) {
                    $table->boolean('recipient_residential')->default(false)->after('recipient_country');
                }
            });
        }

        if (Schema::hasTable('payment_captures')) {
            Schema::table('payment_captures', function (Blueprint $table) {
                if (! Schema::hasColumn('payment_captures', 'billing_address')) {
                    $table->string('billing_address')->nullable()->after('billing_zip');
                }
                if (! Schema::hasColumn('payment_captures', 'billing_address2')) {
                    $table->string('billing_address2')->nullable()->after('billing_address');
                }
                if (! Schema::hasColumn('payment_captures', 'billing_city')) {
                    $table->string('billing_city', 100)->nullable()->after('billing_address2');
                }
                if (! Schema::hasColumn('payment_captures', 'billing_state')) {
                    $table->string('billing_state', 50)->nullable()->after('billing_city');
                }
                if (! Schema::hasColumn('payment_captures', 'billing_country')) {
                    $table->string('billing_country', 2)->nullable()->after('billing_state');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('shipments')) {
            Schema::table('shipments', function (Blueprint $table) {
                foreach (['sender_company', 'sender_address2', 'sender_address3', 'sender_tax_id', 'sender_phone_ext', 'sender_residential',
                          'recipient_company', 'recipient_address2', 'recipient_address3', 'recipient_tax_id', 'recipient_phone_ext', 'recipient_residential'] as $column) {
                    if (Schema::hasColumn('shipments', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        if (Schema::hasTable('payment_captures')) {
            Schema::table('payment_captures', function (Blueprint $table) {
                foreach (['billing_address', 'billing_address2', 'billing_city', 'billing_state', 'billing_country'] as $column) {
                    if (Schema::hasColumn('payment_captures', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
