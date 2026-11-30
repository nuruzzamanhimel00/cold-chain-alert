<?php

namespace Database\Seeders;

use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed two demo tenants, each with an owner, a staff user and a sensor.
     *
     * Demo data only: every account uses the password "password".
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->warn('Demo accounts are not seeded in production.');

            return;
        }

        $companies = [
            'pharmacy' => ['Demo Pharmacy', 'fridge-01', 'Vaccine fridge', 'Main store'],
            'foods' => ['Demo Foods', 'freezer-01', 'Meat freezer', 'Warehouse'],
        ];

        foreach ($companies as $domain => [$name, $sensorId, $sensorName, $location]) {
            $tenant = Tenant::factory()->create(['name' => $name]);

            Sensor::factory()->for($tenant)->create([
                'external_id' => $sensorId,
                'name' => $sensorName,
                'location' => $location,
            ]);

            User::factory()->for($tenant)->owner()->create([
                'name' => "{$name} Owner",
                'email' => "owner@{$domain}.test",
            ]);

            User::factory()->for($tenant)->create([
                'name' => "{$name} Staff",
                'email' => "staff@{$domain}.test",
            ]);
        }
    }
}
