<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * `telegram_notify_tracking` — direct ops Telegram alert for every public
 * tracking lookup (guest or signed in). Defaults to on; an admin can turn it
 * off from Admin → Settings (the generic settings page lists every row) or via
 * the Telegram `/toggle` command.
 *
 * Insert-only so an existing value is never overwritten, and forget the
 * settings cache because Setting::getValue() caches the whole table forever.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('settings')) {
            return;
        }

        $now = now();

        DB::table('settings')->insertOrIgnore([
            'key' => 'telegram_notify_tracking',
            'value' => '1',
            'type' => 'bool',
            'section' => 'telegram',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Cache::forget('settings.all');
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'telegram_notify_tracking')->delete();
        Cache::forget('settings.all');
    }
};
