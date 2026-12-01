<?php

namespace Database\Seeders;

use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed two demo tenants, each with a sensor, a rule and the users from
     * UserSeeder. A tenant that already exists keeps its sensors and rules.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->warn('Demo data is not seeded in production.');

            return;
        }

        $companies = [
            ['Demo Pharmacy', 'fridge-01', 'Vaccine fridge', 'Main store', 8],
            ['Demo Foods', 'freezer-01', 'Meat freezer', 'Warehouse', -15],
        ];

        foreach ($companies as [$name, $sensorId, $sensorName, $location, $maximum]) {
            if (Tenant::where('name', $name)->exists()) {
                continue;
            }

            $tenant = Tenant::factory()->create(['name' => $name]);

            $sensor = Sensor::factory()->for($tenant)->create([
                'external_id' => $sensorId,
                'name' => $sensorName,
                'location' => $location,
            ]);

            AlertRule::factory()->for($sensor)->create(['threshold' => $maximum]);
        }

        $this->call(UserSeeder::class);
    }
}
