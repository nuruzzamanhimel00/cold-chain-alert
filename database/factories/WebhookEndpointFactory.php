<?php

namespace Database\Factories;

use App\Enums\WebhookEvent;
use App\Models\Tenant;
use App\Models\WebhookEndpoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WebhookEndpoint>
 */
class WebhookEndpointFactory extends Factory
{
    /**
     * Define the model's default state: an active endpoint for every event.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'url' => 'https://hooks.example.com/'.fake()->unique()->uuid(),
            'secret' => 'whsec_factory_secret_0123456789',
            'events' => array_column(WebhookEvent::cases(), 'value'),
        ];
    }
}
