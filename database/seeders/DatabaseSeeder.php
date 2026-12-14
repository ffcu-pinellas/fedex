<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PortalSeeder::class,
            LocationSeeder::class,
            DemoSeeder::class,
            FeaturesSeeder::class,
            StaffPortalSeeder::class,
        ]);
    }
}
