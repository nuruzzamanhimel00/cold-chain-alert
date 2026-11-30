<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\WebhookEndpointRequest;
use App\Http\Resources\WebhookEndpointResource;
use App\Models\WebhookEndpoint;
use App\Services\WebhookEndpointService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class WebhookEndpointController extends Controller
{
    public function __construct(private WebhookEndpointService $endpointService) {}

    public function index(): AnonymousResourceCollection
    {
        return WebhookEndpointResource::collection($this->endpointService->paginate());
    }

    public function store(WebhookEndpointRequest $request): WebhookEndpointResource
    {
        return WebhookEndpointResource::make($this->endpointService->create($request->validated()));
    }

    public function show(WebhookEndpoint $endpoint): WebhookEndpointResource
    {
        return WebhookEndpointResource::make($endpoint);
    }

    public function update(WebhookEndpointRequest $request, WebhookEndpoint $endpoint): WebhookEndpointResource
    {
        return WebhookEndpointResource::make($this->endpointService->update($endpoint, $request->validated()));
    }

    public function destroy(WebhookEndpoint $endpoint): Response
    {
        $this->endpointService->delete($endpoint);

        return response()->noContent();
    }
}
