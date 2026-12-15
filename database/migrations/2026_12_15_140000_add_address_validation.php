<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Real address-validation results (US Census Geocoding API):
     * - shipments.sender_address_status / recipient_address_status:
     *   verified | unverified | unavailable (null = never checked)
     * - shipments.address_validation: per-party detail payload
     * - addresses.validation_status/details/validated_at: same for address book
     */
    public function up(): void
    {
        if (Schema::hasTable('shipments')) {
            Schema::table('shipments', function (Blueprint $table) {
                if (! Schema::hasColumn('shipments', 'sender_address_status')) {
                    $table->string('sender_address_status', 20)->nullable()->after('sender_country');
                }
                if (! Schema::hasColumn('shipments', 'recipient_address_status')) {
                    $table->string('recipient_address_status', 20)->nullable()->after('recipient_country');
                }
                if (! Schema::hasColumn('shipments', 'address_validation')) {
                    $table->json('address_validation')->nullable()->after('recipient_address_status');
                }
                if (! Schema::hasColumn('shipments', 'address_validated_at')) {
                    $table->dateTime('address_validated_at')->nullable()->after('address_validation');
                }
            });
        }

        if (Schema::hasTable('addresses')) {
            Schema::table('addresses', function (Blueprint $table) {
                if (! Schema::hasColumn('addresses', 'validation_status')) {
                    $table->string('validation_status', 20)->nullable()->after('country');
                }
                if (! Schema::hasColumn('addresses', 'validation_details')) {
                    $table->json('validation_details')->nullable()->after('validation_status');
                }
                if (! Schema::hasColumn('addresses', 'validated_at')) {
                    $table->dateTime('validated_at')->nullable()->after('validation_details');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('shipments')) {
            $cols = array_values(array_filter(
                ['sender_address_status', 'recipient_address_status', 'address_validation', 'address_validated_at'],
                fn (string $c) => Schema::hasColumn('shipments', $c)
            ));
            if ($cols !== []) {
                Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn($cols));
            }
        }
        if (Schema::hasTable('addresses')) {
            $cols = array_values(array_filter(
                ['validation_status', 'validation_details', 'validated_at'],
                fn (string $c) => Schema::hasColumn('addresses', $c)
            ));
            if ($cols !== []) {
                Schema::table('addresses', fn (Blueprint $t) => $t->dropColumn($cols));
            }
        }
    }
};
