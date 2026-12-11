<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class PortalSeeder extends Seeder
{
    public function run(): void
    {
        $services = [
            ['code' => 'FO', 'name' => 'FedEx First Overnight', 'description' => 'Next business morning delivery by 8:30 AM.', 'base_rate' => 68.50, 'per_kg_rate' => 5.20, 'estimated_days' => 1, 'tracking_format' => '12', 'sort_order' => 1],
            ['code' => 'PO', 'name' => 'FedEx Priority Overnight', 'description' => 'Next business day delivery by 10:30 AM.', 'base_rate' => 54.00, 'per_kg_rate' => 4.10, 'estimated_days' => 1, 'tracking_format' => '12', 'sort_order' => 2],
            ['code' => 'SO', 'name' => 'FedEx Standard Overnight', 'description' => 'Next business day delivery by 3:00 PM.', 'base_rate' => 42.75, 'per_kg_rate' => 3.40, 'estimated_days' => 1, 'tracking_format' => '12', 'sort_order' => 3],
            ['code' => '2D', 'name' => 'FedEx 2Day', 'description' => 'Delivery in 2 business days.', 'base_rate' => 28.40, 'per_kg_rate' => 2.15, 'estimated_days' => 2, 'tracking_format' => '12', 'sort_order' => 4],
            ['code' => 'ES', 'name' => 'FedEx Express Saver', 'description' => 'Delivery in 3 business days.', 'base_rate' => 21.90, 'per_kg_rate' => 1.70, 'estimated_days' => 3, 'tracking_format' => '12', 'sort_order' => 5],
            ['code' => 'GD', 'name' => 'FedEx Ground', 'description' => 'Business delivery in 1-5 business days.', 'base_rate' => 14.25, 'per_kg_rate' => 1.15, 'estimated_days' => 3, 'tracking_format' => '22', 'sort_order' => 6],
            ['code' => 'HD', 'name' => 'FedEx Home Delivery', 'description' => 'Delivery to residences, including weekends.', 'base_rate' => 16.80, 'per_kg_rate' => 1.30, 'estimated_days' => 3, 'tracking_format' => '22', 'sort_order' => 7],
            ['code' => 'GE', 'name' => 'FedEx Ground Economy', 'description' => 'Economical multi-day delivery for lightweight residential packages.', 'base_rate' => 9.60, 'per_kg_rate' => 0.85, 'estimated_days' => 4, 'tracking_format' => '34', 'sort_order' => 8],
            ['code' => 'IP', 'name' => 'FedEx International Priority', 'description' => 'International delivery in 1-3 business days.', 'base_rate' => 96.00, 'per_kg_rate' => 6.80, 'estimated_days' => 2, 'tracking_format' => '15', 'sort_order' => 9],
            ['code' => 'IE', 'name' => 'FedEx International Economy', 'description' => 'International delivery in 2-5 business days.', 'base_rate' => 74.50, 'per_kg_rate' => 5.10, 'estimated_days' => 4, 'tracking_format' => '15', 'sort_order' => 10],
        ];
        foreach ($services as $s) {
            Service::updateOrCreate(['code' => $s['code']], $s + ['is_active' => true]);
        }

        $settings = [
            ['site_name', 'FedEx', 'string', 'general'],
            ['tagline', 'Track & Ship Online or Find Nearby Locations', 'string', 'general'],
            ['support_email', 'support@fedex.local', 'string', 'support'],
            ['support_phone', '1-800-463-3339', 'string', 'support'],
            ['registration_enabled', '1', 'bool', 'system'],
            ['public_tracking_enabled', '1', 'bool', 'system'],
            ['announcement', '', 'text', 'general'],
            ['footer_note', 'FedEx customer portal. Shipments, tracking and support managed by our team.', 'text', 'general'],
        ];
        foreach ($settings as [$k, $v, $t, $sec]) {
            Setting::updateOrCreate(['key' => $k], ['value' => $v, 'type' => $t, 'section' => $sec]);
        }
        Setting::flushCache();
    }
}
