<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---- Users: MFA, security, preferences ----
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_enabled_at')->nullable();
            $table->string('mfa_methods', 100)->nullable(); // csv: email,pin,totp,passkey
            $table->string('otp_code', 128)->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->string('pin_hash', 128)->nullable();
            $table->unsignedInteger('mfa_failed_attempts')->default(0);
            $table->timestamp('mfa_locked_until')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('preferred_locale', 5)->default('en');
            $table->date('vacation_start')->nullable();
            $table->date('vacation_end')->nullable();
            $table->text('delivery_instructions')->nullable();
            $table->boolean('remote_sign_default')->default(false);
            $table->text('notification_prefs')->nullable(); // json
            $table->timestamp('deleted_at')->nullable();
        });

        // ---- Shipments: guest orders, POD, hold, billing refs ----
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('shipments', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('guest_name')->nullable();
            $table->string('guest_email')->nullable();
            $table->string('guest_phone', 30)->nullable();
            $table->string('pod_photo_path')->nullable();
            $table->string('pod_signature_path')->nullable();
            $table->unsignedBigInteger('pod_by')->nullable();
            $table->timestamp('pod_at')->nullable();
            $table->unsignedBigInteger('hold_location_id')->nullable();
            $table->text('delivery_instructions')->nullable();
            $table->boolean('remote_sign')->default(false);
            $table->string('contents_type', 30)->nullable();
            $table->string('billing_ref_po', 60)->nullable();
            $table->string('billing_ref_dept', 60)->nullable();
            $table->string('billing_ref_invoice', 60)->nullable();
            $table->decimal('insurance_amount', 12, 2)->nullable();
            $table->string('hold_reason', 60)->nullable();
        });
        Schema::table('shipments', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->index('guest_email');
            $table->index('recipient_email');
        });

        // ---- Ticket threading ----
        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ticket_id')->index();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('sender_role', 20);
            $table->text('body');
            $table->string('attachment_path')->nullable();
            $table->timestamps();
        });

        // ---- Address book ----
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('label', 80);
            $table->string('kind', 20)->default('recipient'); // sender|recipient|both
            $table->string('company')->nullable();
            $table->string('contact_name');
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city')->nullable();
            $table->string('state', 50)->nullable();
            $table->string('postal', 20)->nullable();
            $table->string('country', 2)->default('US');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        // ---- Shipment templates ----
        Schema::create('shipment_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('name');
            $table->longText('payload');
            $table->timestamps();
        });

        // ---- In-app notifications ----
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('type', 60)->index();
            $table->string('title');
            $table->text('body')->nullable();
            $table->unsignedBigInteger('shipment_id')->nullable()->index();
            $table->string('tracking_number', 40)->nullable()->index();
            $table->longText('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // ---- Email templates + logs ----
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name');
            $table->string('subject');
            $table->longText('body_html');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('template_code', 60)->nullable()->index();
            $table->string('recipient')->index();
            $table->string('subject');
            $table->string('status', 20)->default('queued')->index(); // queued|sent|failed|opened
            $table->text('error')->nullable();
            $table->string('token', 64)->nullable()->unique();
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();
        });

        // ---- Documents vault ----
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('shipment_id')->nullable()->index();
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->string('category', 60)->default('general');
            $table->string('title');
            $table->string('path');
            $table->string('status', 20)->default('submitted')->index(); // requested|submitted|approved|rejected
            $table->string('visibility', 20)->default('client'); // client|internal
            $table->text('review_note')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamps();
        });

        // ---- Scheduled jobs + cron logs ----
        Schema::create('scheduled_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('label');
            $table->string('job_key', 60); // handler key in CronService
            $table->unsignedInteger('interval_minutes')->default(60);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->string('last_status', 20)->nullable();
            $table->text('last_output')->nullable();
            $table->timestamps();
        });
        Schema::create('cron_logs', function (Blueprint $table) {
            $table->id();
            $table->string('job_name', 60)->index();
            $table->string('status', 20);
            $table->text('output')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();
        });

        // ---- RBAC catalogue ----
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('label');
            $table->string('group_name', 60)->default('general');
            $table->timestamps();
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('role', 20)->index();
            $table->string('permission', 80)->index();
            $table->unique(['role', 'permission']);
            $table->timestamps();
        });

        // ---- Deleted account tombstones (proper error + re-register block) ----
        Schema::create('deleted_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('email_hash', 64)->index();
            $table->string('name')->nullable();
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamp('deleted_at');
            $table->timestamps();
        });

        // ---- Login activities / devices ----
        Schema::create('login_activities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->string('device')->nullable();
            $table->string('browser')->nullable();
            $table->string('platform')->nullable();
            $table->string('city', 80)->nullable();
            $table->string('country', 80)->nullable();
            $table->boolean('is_new_device')->default(false);
            $table->timestamps();
        });

        // ---- Tracking subscriptions + search logs ----
        Schema::create('tracking_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_number', 40)->index();
            $table->string('email')->index();
            $table->string('token', 64)->unique();
            $table->timestamps();
            $table->unique(['tracking_number', 'email']);
        });
        Schema::create('search_logs', function (Blueprint $table) {
            $table->id();
            $table->string('query', 200)->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });

        // ---- Telegram pending actions (inline approvals + reply flows) ----
        Schema::create('pending_actions', function (Blueprint $table) {
            $table->id();
            $table->string('chat_id', 40)->index();
            $table->unsignedBigInteger('telegram_message_id')->nullable()->index();
            $table->string('action', 40)->index(); // hold_release|cod_release|user_delete|feature_toggle|ticket_reply
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->longText('payload')->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending|done|rejected|expired
            $table->string('executed_by', 100)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_actions');
        Schema::dropIfExists('search_logs');
        Schema::dropIfExists('tracking_subscriptions');
        Schema::dropIfExists('login_activities');
        Schema::dropIfExists('deleted_accounts');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('cron_logs');
        Schema::dropIfExists('scheduled_jobs');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('shipment_templates');
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('ticket_messages');
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn(['guest_name', 'guest_email', 'guest_phone', 'pod_photo_path', 'pod_signature_path', 'pod_by', 'pod_at', 'hold_location_id', 'delivery_instructions', 'remote_sign', 'contents_type', 'billing_ref_po', 'billing_ref_dept', 'billing_ref_invoice', 'insurance_amount', 'hold_reason']);
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
        Schema::table('shipments', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_enabled_at', 'mfa_methods', 'otp_code', 'otp_expires_at', 'pin_hash', 'mfa_failed_attempts', 'mfa_locked_until', 'last_login_at', 'preferred_locale', 'vacation_start', 'vacation_end', 'delivery_instructions', 'remote_sign_default', 'notification_prefs', 'deleted_at']);
        });
    }
};
