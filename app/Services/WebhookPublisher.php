<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEvent;
use App\Models\Tenant;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WebhookPublisher
{
    public function __construct(private WebhookDeliveryService $deliveries) {}

    /**
     * Record an event for every active endpoint of the current tenant that
     * subscribed to it.
     *
     * Call this in the transaction that changes the state, so that neither can
     * be saved without the other. Sending starts after the commit, from the queue.
     *
     * @param  array<string, mixed>  $data
     */
    public function publish(WebhookEvent $event, array $data): void
    {
        $endpoints = WebhookEndpoint::query()
            ->where('is_active', true)
            ->whereJsonContains('events', $event->value)
            ->get(['id']);

        if ($endpoints->isEmpty()) {
            return;
        }

        $eventId = 'evt_'.Str::ulid();
        $payload = json_encode([
            'id' => $eventId,
            'type' => $event->value,
            'created_at' => now()->toIso8601ZuluString(),
            'tenant_id' => Tenant::currentId(),
            'data' => $data,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        foreach ($endpoints as $endpoint) {
            $endpoint->deliveries()->create([
                'event_id' => $eventId,
                'event_type' => $event,
                'payload' => $payload,
                'status' => DeliveryStatus::Pending,
                'max_attempts' => $this->deliveries->maxAttempts(),
                'next_retry_at' => now(),
            ]);

            // If queueing fails, the scheduled dispatcher picks the delivery up.
            DB::afterCommit(fn () => rescue(fn () => $this->deliveries->dispatchNext($endpoint->id)));
        }
    }
}
