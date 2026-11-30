<?php

namespace Database\Factories;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEvent;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WebhookDelivery>
 */
class WebhookDeliveryFactory extends Factory
{
    /**
     * Define the model's default state: a delivery that is due now.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'webhook_endpoint_id' => WebhookEndpoint::factory(),
            // A delivery always belongs to the same tenant as its endpoint.
            'tenant_id' => fn (array $attributes) => WebhookEndpoint::withoutGlobalScopes()
                ->whereKey($attributes['webhook_endpoint_id'])
                ->firstOrFail()
                ->tenant_id,
            'event_id' => fn () => 'evt_'.Str::ulid(),
            'event_type' => WebhookEvent::AlertTriggered,
            'payload' => fn (array $attributes) => json_encode(['id' => $attributes['event_id']]),
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
            'max_attempts' => 6,
            'next_retry_at' => now()->startOfSecond(),
        ];
    }

    public function failed(): static
    {
        return $this->state([
            'status' => DeliveryStatus::Failed,
            'attempt_count' => 6,
            'next_retry_at' => null,
        ]);
    }

    public function delivered(): static
    {
        return $this->state([
            'status' => DeliveryStatus::Delivered,
            'attempt_count' => 1,
            'next_retry_at' => null,
            'delivered_at' => now()->startOfSecond(),
        ]);
    }
}
