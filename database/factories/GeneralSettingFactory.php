<?php

namespace Database\Factories;

use App\Models\GeneralSetting;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GeneralSetting>
 */
class GeneralSettingFactory extends Factory
{
    /**
     * Define the model's default state: everything left at the default.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
        ];
    }
}
