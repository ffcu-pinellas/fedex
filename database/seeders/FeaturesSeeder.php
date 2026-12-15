<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\CronService;
use App\Services\MailerService;
use App\Services\PermissionService;
use Illuminate\Database\Seeder;

class FeaturesSeeder extends Seeder
{
    /** key => [default, type, section] — only created when missing (never overwrites admin config/secrets). */
    private const DEFAULTS = [
        // features
        'guest_shipping' => ['1', 'bool', 'features'],
        'registration_enabled' => ['1', 'bool', 'features'],
        'pod_enabled' => ['1', 'bool', 'features'],
        'sms_enabled' => ['0', 'bool', 'features'],
        'telegram_enabled' => ['0', 'bool', 'features'],
        'mail_queue_enabled' => ['0', 'bool', 'features'],
        'maintenance_mode' => ['0', 'bool', 'features'],
        'tracking_subscriptions_enabled' => ['1', 'bool', 'features'],
        'address_validation_enabled' => ['1', 'bool', 'features'],
        // security
        'mfa_mode' => ['required_all', 'string', 'security'],
        'mfa_lock_minutes' => ['15', 'number', 'security'],
        'password_min_length' => ['12', 'number', 'security'],
        'password_require_symbols' => ['0', 'bool', 'security'],
        'inactivity_minutes' => ['60', 'number', 'security'],
        // mail
        'mail_from_address' => ['', 'string', 'mail'],
        'mail_from_name' => ['', 'string', 'mail'],
        'mail_chain' => ['resend,brevo,smtp', 'string', 'mail'],
        'resend_api_key' => ['', 'secret', 'mail'],
        'brevo_api_key' => ['', 'secret', 'mail'],
        // sms (Twilio REST hook, gated by sms_enabled)
        'twilio_sid' => ['', 'secret', 'sms'],
        'twilio_token' => ['', 'secret', 'sms'],
        'twilio_from' => ['', 'string', 'sms'],
        // telegram (never put secrets in messages; token here is server-side only)
        'telegram_bot_token' => ['', 'secret', 'telegram'],
        'telegram_chat_id' => ['', 'string', 'telegram'],
        'telegram_admin_chat_ids' => ['', 'string', 'telegram'],
        'telegram_webhook_secret' => ['', 'secret', 'telegram'],
        'telegram_events' => ['shipment_created,status_changed,delivered,exception,pool_low,guest_created,ticket_new,backup,digest', 'string', 'telegram'],
        'telegram_notify_tracking' => ['1', 'bool', 'telegram'],
        // operations
        'pool_low_threshold' => ['10', 'number', 'general'],
        'backup_keep' => ['4', 'number', 'general'],
        'digest_hour' => ['8', 'number', 'general'],
        'insurance_rate_percent' => ['2', 'number', 'general'],
    ];

    public function run(): void
    {
        foreach (self::DEFAULTS as $key => [$value, $type, $section]) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value, 'type' => $type, 'section' => $section]);
        }
        Setting::flushCache();

        app(PermissionService::class)->seedCatalogue();
        app(MailerService::class)->seedTemplates();
        app(CronService::class)->seedJobs();
    }
}
