<?php

namespace Database\Factories;

use App\Enums\AlertState;
use App\Models\Alert;
use App\Models\AlertRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Alert>
 */
class AlertFactory extends Factory
{
    /**
     * Define the model's default state: an open alert that matches its rule.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $rule = fn (array $attributes) => AlertRule::withoutGlobalScopes()
            ->whereKey($attributes['alert_rule_id'])
            ->firstOrFail();

        return [
            'alert_rule_id' => AlertRule::factory(),
            'tenant_id' => fn (array $attributes) => $rule($attributes)->tenant_id,
            'sensor_id' => fn (array $attributes) => $rule($attributes)->sensor_id,
            'state' => AlertState::Alerting,
            'started_at' => now()->startOfSecond(),
            'triggered_at' => fn (array $attributes) => $attributes['started_at'],
            'ended_at' => null,
            'trigger_value' => 9.4,
            'operator' => fn (array $attributes) => $rule($attributes)->operator,
            'threshold' => fn (array $attributes) => $rule($attributes)->threshold,
            'duration_minutes' => fn (array $attributes) => $rule($attributes)->duration_minutes,
        ];
    }

    public function resolved(): static
    {
        return $this->state([
            'state' => AlertState::Resolved,
            'ended_at' => fn (array $attributes) => $attributes['started_at']->addMinutes(30),
        ]);
    }
}
