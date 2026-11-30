<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WebhookDeliveryResource;
use App\Models\WebhookDelivery;
use App\Services\WebhookDeliveryService;
use Illuminate\Http\JsonResponse;

class WebhookResendController extends Controller
{
    public function __construct(private WebhookDeliveryService $deliveryService) {}

    /**
     * The delivery is queued; the request does not wait for the endpoint.
     */
    public function store(WebhookDelivery $delivery): JsonResponse
    {
        return WebhookDeliveryResource::make($this->deliveryService->resend($delivery))
            ->response()
            ->setStatusCode(202);
    }
}
