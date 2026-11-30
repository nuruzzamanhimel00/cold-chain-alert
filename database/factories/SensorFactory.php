<?php

namespace Database\Factories;

use App\Models\Sensor;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sensor>
 */
class SensorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'external_id' => 'sensor-'.fake()->unique()->numberBetween(1, 999999),
            'name' => fake()->words(2, true),
            'location' => fake()->streetName(),
            'offline_after_minutes' => 15,
        ];
    }
}
