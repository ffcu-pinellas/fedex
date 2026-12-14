<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tracking notifications: richer subscriptions (phone / channels / events /
 * token state) plus the per-shipment-per-event-per-channel dedupe log used by
 * TrackingNotificationService and the observers.
 *
 * Idempotent guards keep a retried migration safe (MySQL DDL auto-commits).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Extend tracking_subscriptions ---------------------------------
        $has = fn (string $column): bool => Schema::hasColumn('tracking_subscriptions', $column);

        Schema::table('tracking_subscriptions', function (Blueprint $table) use ($has) {
            if (! $has('phone')) {
                $table->string('phone', 40)->nullable()->after('email');
            }
            if (! $has('channels')) {
                $table->json('channels')->nullable()->after('phone');
            }
            if (! $has('events')) {
                $table->json('events')->nullable()->after('channels');
            }
            if (! $has('locale')) {
                $table->string('locale', 5)->default('en')->after('events');
            }
            if (! $has('active')) {
                $table->boolean('active')->default(true)->after('locale');
            }
            if (! $has('unsubscribed_at')) {
                $table->timestamp('unsubscribed_at')->nullable()->after('active');
            }
        });

        // SMS-only subscribers have no e-mail address, so e-mail must be nullable.
        // (MySQL/SQLite unique indexes allow multiple NULLs.)
        $email = collect(Schema::getColumns('tracking_subscriptions'))->firstWhere('name', 'email');
        if ($email && ! ($email['nullable'] ?? false)) {
            Schema::table('tracking_subscriptions', function (Blueprint $table) {
                $table->string('email')->nullable()->change();
            });
        }

        // ---- Dedupe log: one row per shipment + event + channel + recipient -
        if (! Schema::hasTable('tracking_notification_log')) {
            Schema::create('tracking_notification_log', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('shipment_id')->nullable()->index();
                $table->string('tracking_number', 40)->index();
                $table->unsignedBigInteger('subscription_id')->nullable()->index();
                $table->string('audience', 20)->default('subscriber'); // subscriber | owner | test
                $table->string('event', 30);
                $table->string('channel', 10); // email | sms
                $table->string('recipient', 255);
                $table->string('status', 20)->default('pending'); // pending | sent | failed
                $table->string('error')->nullable();
                $table->json('meta')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->unique(['shipment_id', 'event', 'channel', 'recipient'], 'tracking_notify_dedupe');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_notification_log');

        $columns = array_values(array_filter(
            ['phone', 'channels', 'events', 'locale', 'active', 'unsubscribed_at'],
            fn (string $column): bool => Schema::hasColumn('tracking_subscriptions', $column)
        ));
        if ($columns !== []) {
            Schema::table('tracking_subscriptions', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
        // e-mail nullability is intentionally left nullable: reverting could drop
        // SMS-only subscribers created while the feature was live.
    }
};
