<?php

namespace App\Jobs;

use App\Services\WebhookDeliveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;

/**
 * Makes one attempt for one delivery. Retries are scheduled on the delivery
 * itself, not by the queue, so each is logged and survives a lost job.
 */
#[Queue('webhooks')]
#[Tries(1)]
class SendWebhook implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $deliveryId,
        public string $lockToken,
    ) {}

    public function handle(WebhookDeliveryService $deliveries): void
    {
        $deliveries->attempt($this->deliveryId, $this->lockToken);
    }
}
