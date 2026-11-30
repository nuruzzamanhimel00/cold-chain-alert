<?php

namespace Database\Factories;

use App\Models\Sensor;
use App\Models\SensorReading;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SensorReading>
 */
class SensorReadingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sensor_id' => Sensor::factory(),
            // A reading always belongs to the same tenant as its sensor.
            'tenant_id' => fn (array $attributes) => Sensor::withoutGlobalScopes()
                ->whereKey($attributes['sensor_id'])
                ->firstOrFail()
                ->tenant_id,
            'value' => fake()->randomFloat(1, -20, 20),
            'recorded_at' => now()->startOfSecond(),
        ];
    }
}
