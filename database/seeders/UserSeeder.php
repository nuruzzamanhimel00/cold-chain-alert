<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    private const PASSWORD = '12345678';

    /**
     * Create an owner and a staff user for each demo tenant. An account that
     * already exists gets the demo password and its role back.
     *
     * Demo data only: every account uses the password "12345678".
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->warn('Demo accounts are not seeded in production.');

            return;
        }

        $companies = ['pharmacy' => 'Demo Pharmacy', 'foods' => 'Demo Foods'];

        foreach ($companies as $domain => $company) {
            foreach (UserRole::cases() as $role) {
                $user = User::firstOrNew(['email' => "{$role->value}@{$domain}.test"]);

                if (! $user->exists) {
                    $user->name = "{$company} {$role->name}";
                    $user->tenant()->associate(Tenant::firstOrCreate(['name' => $company]));
                }

                $user->password = self::PASSWORD;
                $user->role = $role;
                $user->save();
            }
        }
    }
}
