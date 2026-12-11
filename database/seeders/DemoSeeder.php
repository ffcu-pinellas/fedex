<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Service;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Services\ShipmentService;
use App\Services\TrackingNumberService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $demoPassword = env('SEED_DEMO_PASSWORD') ?: 'Demo1234!';
        $adminEmail = env('SEED_ADMIN_EMAIL') ?: 'admin@fedex.local';
        $adminPassword = env('SEED_ADMIN_PASSWORD') ?: 'ChangeMe123!';
        $officerEmail = env('SEED_OFFICER_EMAIL') ?: 'officer@fedex.local';
        $userEmail = env('SEED_USER_EMAIL') ?: 'user@fedex.local';

        $admin = User::updateOrCreate(['email' => $adminEmail], [
            'name' => env('SEED_ADMIN_NAME') ?: 'FedEx Super Admin',
            'password' => Hash::make($adminPassword),
            'role' => 'super_admin',
            'is_active' => true,
            'branch' => 'Memphis World Hub',
        ]);
        $officer = User::updateOrCreate(['email' => $officerEmail], [
            'name' => 'Olivia Officer',
            'password' => Hash::make($demoPassword),
            'role' => 'officer',
            'is_active' => true,
            'branch' => 'Memphis World Hub',
            'supervisor_id' => $admin->id,
            'phone' => '1-800-463-3339',
        ]);
        $customer = User::updateOrCreate(['email' => $userEmail], [
            'name' => 'Demo Customer',
            'password' => Hash::make($demoPassword),
            'role' => 'user',
            'is_active' => true,
            'phone' => '555-010-1000',
        ]);

        TrackingNumberService::generatePool('12', 10, 'PO', $admin);
        TrackingNumberService::generatePool('22', 10, 'GD', $admin);

        $service = Service::where('code', 'PO')->first();
        if ($service && ! Shipment::where('user_id', $customer->id)->exists()) {
            $shipment = ShipmentService::createShipment([
                'sender_name' => 'Demo Customer',
                'sender_address' => '1000 Demo Street',
                'sender_city' => 'Memphis',
                'sender_state' => 'TN',
                'sender_postal' => '38118',
                'sender_country' => 'US',
                'sender_phone' => '555-010-1000',
                'sender_email' => $userEmail,
                'recipient_name' => 'Jane Receiver',
                'recipient_address' => '2200 Commerce Ave',
                'recipient_city' => 'Indianapolis',
                'recipient_state' => 'IN',
                'recipient_postal' => '46241',
                'recipient_country' => 'US',
                'recipient_phone' => '555-010-2000',
                'recipient_email' => 'jane@example.com',
                'weight_kg' => 2.50,
                'length_cm' => 40, 'width_cm' => 30, 'height_cm' => 20,
                'packages' => 1,
                'declared_value' => 150.00,
            ], $customer, $officer, $service, $admin);

            $mem = Location::where('code', 'MEM')->first();
            $ind = Location::where('code', 'IND')->first();
            ShipmentService::addEvent($shipment, [
                'type' => 'picked_up',
                'location_id' => $mem?->id,
                'city' => 'Memphis', 'state' => 'TN', 'country' => 'US', 'facility_code' => 'MEM',
                'remark_visible' => 'Picked up.',
                'event_at' => now()->subHours(26),
            ], $officer);
            ShipmentService::addEvent($shipment, [
                'type' => 'arrived_facility',
                'location_id' => $ind?->id,
                'city' => 'Indianapolis', 'state' => 'IN', 'country' => 'US', 'facility_code' => 'IND',
                'remark_visible' => 'Arrived at FedEx facility.',
                'event_at' => now()->subHours(10),
            ], $officer);
            ShipmentService::addEvent($shipment, [
                'type' => 'out_for_delivery',
                'location_id' => $ind?->id,
                'city' => 'Indianapolis', 'state' => 'IN', 'country' => 'US', 'facility_code' => 'IND',
                'remark_visible' => 'Out for delivery.',
                'event_at' => now()->subHour(),
            ], $officer);
        }
    }
}
