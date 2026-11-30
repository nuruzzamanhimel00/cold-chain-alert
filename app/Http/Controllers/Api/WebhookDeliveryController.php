<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeliveryLogRequest;
use App\Http\Resources\WebhookDeliveryResource;
use App\Services\WebhookDeliveryService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WebhookDeliveryController extends Controller
{
    public function __construct(private WebhookDeliveryService $deliveryService) {}

    public function index(DeliveryLogRequest $request): AnonymousResourceCollection
    {
        return WebhookDeliveryResource::collection(
            $this->deliveryService->paginate($request->validated())->withQueryString(),
        );
    }
}
