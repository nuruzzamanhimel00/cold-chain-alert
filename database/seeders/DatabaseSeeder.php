<?php

namespace Database\Seeders;

use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed two demo tenants, each with an owner, a staff user, a sensor and a rule.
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
            'pharmacy' => ['Demo Pharmacy', 'fridge-01', 'Vaccine fridge', 'Main store', 8],
            'foods' => ['Demo Foods', 'freezer-01', 'Meat freezer', 'Warehouse', -15],
        ];

        foreach ($companies as $domain => [$name, $sensorId, $sensorName, $location, $maximum]) {
            $tenant = Tenant::factory()->create(['name' => $name]);

            $sensor = Sensor::factory()->for($tenant)->create([
                'external_id' => $sensorId,
                'name' => $sensorName,
                'location' => $location,
            ]);

            AlertRule::factory()->for($sensor)->create(['threshold' => $maximum]);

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
