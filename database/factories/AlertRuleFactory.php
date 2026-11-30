<?php

namespace Database\Factories;

use App\Enums\AlertOperator;
use App\Models\AlertRule;
use App\Models\Sensor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertRule>
 */
class AlertRuleFactory extends Factory
{
    /**
     * Define the model's default state: above 8 for 10 minutes.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sensor_id' => Sensor::factory(),
            // A rule always belongs to the same tenant as its sensor.
            'tenant_id' => fn (array $attributes) => Sensor::withoutGlobalScopes()
                ->whereKey($attributes['sensor_id'])
                ->firstOrFail()
                ->tenant_id,
            'operator' => AlertOperator::Above,
            'threshold' => 8,
            'duration_minutes' => 10,
        ];
    }
}
