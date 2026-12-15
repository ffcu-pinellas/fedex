<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-user MFA enforcement overrides managed by admins (portal + Telegram):
     * - mfa_enforcement: null = follow global mfa_mode, 'required' = always
     *   challenge this user, 'exempt' = never challenge this user.
     * - mfa_suspended_until: temporary suspension; while in the future the
     *   challenge is skipped for this user regardless of policy.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'mfa_enforcement')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('mfa_enforcement', 20)->nullable()->after('mfa_methods');
            });
        }
        if (! Schema::hasColumn('users', 'mfa_suspended_until')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dateTime('mfa_suspended_until')->nullable()->after('mfa_enforcement');
            });
        }
    }

    public function down(): void
    {
        $cols = array_values(array_filter(
            ['mfa_enforcement', 'mfa_suspended_until'],
            fn (string $c) => Schema::hasColumn('users', $c)
        ));
        if ($cols !== []) {
            Schema::table('users', function (Blueprint $table) use ($cols) {
                $table->dropColumn($cols);
            });
        }
    }
};
