<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed two demo tenants, each with an owner and a staff user.
     *
     * Demo data only: every account uses the password "password".
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->warn('Demo accounts are not seeded in production.');

            return;
        }

        foreach (['pharmacy' => 'Demo Pharmacy', 'foods' => 'Demo Foods'] as $domain => $name) {
            $tenant = Tenant::factory()->create(['name' => $name]);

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
