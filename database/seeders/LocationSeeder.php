<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['MEM', 'Memphis World Hub', 'hub', '3690 Democrat Rd', 'Memphis', 'TN', '38118', '1-800-463-3339', 'Mon-Fri 8:00 AM - 8:00 PM, Sat 9:00 AM - 5:00 PM'],
            ['IND', 'Indianapolis Hub', 'hub', '1575 Marine Ave', 'Indianapolis', 'IN', '46241', '1-800-463-3339', 'Mon-Fri 8:00 AM - 8:00 PM'],
            ['OAK', 'Oakland Hub', 'hub', '2100 Doolittle Dr', 'Oakland', 'CA', '94607', '1-800-463-3339', 'Mon-Fri 8:00 AM - 8:00 PM'],
            ['ANC', 'Anchorage Hub', 'hub', '6500 Arctic Blvd', 'Anchorage', 'AK', '99518', '1-800-463-3339', 'Mon-Fri 8:00 AM - 8:00 PM'],
            ['DAL', 'Dallas Station', 'station', '1200 Regal Row', 'Dallas', 'TX', '75247', '1-800-463-3339', 'Mon-Fri 9:00 AM - 7:00 PM, Sat 9:00 AM - 3:00 PM'],
            ['CHI', 'Chicago Station', 'station', '7800 W Fulton St', 'Chicago', 'IL', '60644', '1-800-463-3339', 'Mon-Fri 9:00 AM - 7:00 PM'],
            ['NYC', 'New York Station', 'station', '31-10 Northern Blvd', 'Queens', 'NY', '11101', '1-800-463-3339', 'Mon-Fri 9:00 AM - 7:00 PM'],
            ['LAX', 'Los Angeles Station', 'station', '5800 W Century Blvd', 'Los Angeles', 'CA', '90045', '1-800-463-3339', 'Mon-Fri 9:00 AM - 7:00 PM, Sat 9:00 AM - 3:00 PM'],
            ['MIA', 'Miami Station', 'station', '1395 NW 34th Ave', 'Miami', 'FL', '33142', '1-800-463-3339', 'Mon-Fri 9:00 AM - 7:00 PM'],
            ['SEA', 'Seattle Station', 'station', '17500 International Blvd', 'Seattle', 'WA', '98188', '1-800-463-3339', 'Mon-Fri 9:00 AM - 7:00 PM'],
            ['DEN', 'Denver Station', 'station', '8401 Peña Blvd', 'Denver', 'CO', '80249', '1-800-463-3339', 'Mon-Fri 9:00 AM - 7:00 PM'],
            ['ATL', 'Atlanta Station', 'station', '1300 Oakley Industrial Blvd', 'Atlanta', 'GA', '30344', '1-800-463-3339', 'Mon-Fri 9:00 AM - 7:00 PM, Sat 9:00 AM - 3:00 PM'],
        ];
        foreach ($rows as [$code, $name, $type, $address, $city, $state, $postal, $phone, $hours]) {
            Location::updateOrCreate(['code' => $code], [
                'name' => $name, 'type' => $type, 'address' => $address, 'city' => $city,
                'state' => $state, 'postal_code' => $postal, 'country' => 'US',
                'phone' => $phone, 'hours' => $hours, 'is_active' => true,
            ]);
        }
    }
}
