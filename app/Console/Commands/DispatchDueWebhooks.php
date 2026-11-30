<?php

namespace App\Console\Commands;

use App\Services\WebhookDeliveryService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('webhooks:dispatch')]
#[Description('Queue the webhook deliveries that are due, such as retries')]
class DispatchDueWebhooks extends Command
{
    public function handle(WebhookDeliveryService $deliveries): int
    {
        $deliveries->dispatchDue();

        return self::SUCCESS;
    }
}
