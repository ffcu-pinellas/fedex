<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The activity-notification toggle ships with the Telegram control surface, but
 * FeaturesSeeder (out of this change's scope) does not seed it. Insert the
 * default without ever overwriting an admin's existing value.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('settings')->insertOrIgnore([
            [
                'key' => 'telegram_activity_notifications',
                'value' => '1',
                'type' => 'bool',
                'section' => 'telegram',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'telegram_max_broadcast_chats',
                'value' => '25',
                'type' => 'number',
                'section' => 'telegram',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        // Settings are cached with Cache::rememberForever('settings.all'); a
        // deploy that adds rows must drop the cache or the new keys stay invisible.
        Cache::forget('settings.all');
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', [
            'telegram_activity_notifications',
            'telegram_max_broadcast_chats',
        ])->delete();
    }
};
